<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Text;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Uvoz Excela iz ProductExport. Prvo se pravi plan, koji se pokaže prije snimanja.
 * Artikli kojih nema u fajlu ostaju kakvi jesu i ništa se ne briše.
 */
class ProductImport
{
    private const MAX_ROWS = 20000;

    /** Prazna ćelija ovdje znači „ostavi kako jeste“, a kod ostalih „obriši vrijednost“. */
    private const KEEP_WHEN_EMPTY = ['name', 'category', 'price', 'stock', 'warranty_months', 'status'];

    private const LENGTHS = ['sku' => 50, 'name' => 250, 'seo_title' => 190, 'seo_description' => 190, 'description' => 10000, 'review_note' => 10000];

    /** @var array<int, array{line: int, product: ?Product, data: array<string, mixed>, changes: array<string, array{0: mixed, 1: mixed}>, warnings: string[]}> */
    public array $items = [];

    /** @var string[] */
    public array $errors = [];

    public int $unchanged = 0;

    /** @var array<string, int> */
    private array $categories;

    /** @var array<string, int> */
    private array $brands;

    public static function read(string $path): self
    {
        $import = new self;

        try {
            $rows = $import->rows($path);
        } catch (InvalidArgumentException $e) {
            $import->errors[] = $e->getMessage();

            return $import;
        } catch (Throwable $e) {
            report($e);
            $import->errors[] = 'Datoteka se ne može pročitati. Spremi je u Excelu kao .xlsx i pokušaj ponovno.';

            return $import;
        }

        $import->plan($rows);

        return $import;
    }

    /** @return array{created: int, updated: int} */
    public function save(?int $userId = null): array
    {
        if ($this->errors !== []) {
            throw new InvalidArgumentException('Datoteka s greškama se ne može uvesti.');
        }

        return DB::transaction(function () use ($userId) {
            $count = ['created' => 0, 'updated' => 0];

            // Upisane šifre idu prve, da ih automatska šifra ne zauzme.
            foreach (collect($this->items)->sortBy(fn ($item) => $item['product'] || isset($item['data']['sku']) ? 0 : 1) as $item) {
                $item['product'] ? $this->update($item['product'], $item['data'], $userId) : $this->create($item['data']);
                $count[$item['product'] ? 'updated' : 'created']++;
            }

            return $count;
        });
    }

    private function update(Product $product, array $data, ?int $userId): void
    {
        $fields = collect($data)->except(['category_id', 'codes', 'stock'])->all();

        if ($fields !== []) {
            $product->update($fields);
        }

        if (isset($data['category_id'])) {
            $product->categories()->sync([$data['category_id'] => ['is_primary' => true]]);
        }

        if (array_key_exists('codes', $data)) {
            $this->codes($product, $data['codes']);
        }

        if (isset($data['stock'])) {
            $product->setStock($data['stock'], $userId);
        }
    }

    private function create(array $data): void
    {
        $product = Product::create(collect($data)->except(['category_id', 'codes'])->all() + [
            'sku' => Product::nextSku(),
            'slug' => Product::freeSlug($data['name']),
        ]);
        $product->categories()->attach($data['category_id'], ['is_primary' => true]);
        $this->codes($product, $data['codes'] ?? []);
    }

    /** Postojeće oznake se ne prave ponovo, da potvrđene ostanu potvrđene. */
    private function codes(Product $product, array $codes): void
    {
        $wanted = collect($codes)->keyBy(fn (string $code) => Text::normalize($code));
        $existing = $product->codes()->get()->keyBy('normalized');

        $existing->diffKeys($wanted)->each->delete();
        foreach ($wanted as $normalized => $code) {
            $existing->has($normalized) ? $existing[$normalized]->update(['code' => $code]) : $product->codes()->create(['code' => $code]);
        }
    }

    /** @param array<int, array<string, mixed>> $rows broj reda u Excelu => vrijednosti */
    private function plan(array $rows): void
    {
        $this->categories = Category::with('parent')->get()->mapWithKeys(fn ($c) => [$this->key(ProductExport::categoryPath($c)) => $c->id])->all();
        $this->brands = Brand::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [$this->key($name) => $id])->all();
        $products = Product::with(['brand', 'categories.parent', 'codes'])->get()->keyBy(fn (Product $p) => $this->key($p->sku));
        $names = $products->groupBy(fn (Product $p) => $this->key($p->name))->map(fn ($same) => $same->first()->sku);
        $seen = $newNames = [];

        foreach ($rows as $line => $row) {
            $sku = $this->key((string) ($this->text($row['sku'] ?? null)));

            if ($sku !== '' && isset($seen[$sku])) {
                $this->errors[] = "Red $line: šifra {$this->text($row['sku'])} je već u redu {$seen[$sku]}.";

                continue;
            }
            $seen[$sku] = $line;

            $product = $sku === '' ? null : $products->get($sku);
            $warnings = [];
            $before = count($this->errors);
            $data = $this->parse($line, $row, $product, $warnings);

            if (count($this->errors) > $before) {
                continue;
            }

            if (! $product) {
                $name = $this->key($data['name']);
                if ($sku === '' && ($names->has($name) || isset($newNames[$name]))) {
                    $this->errors[] = "Red $line: „{$data['name']}“ već postoji".($names->has($name) ? " pod šifrom {$names[$name]}" : " u redu {$newNames[$name]}").'. Upiši tu šifru, ili novu ako je to drugi artikl.';

                    continue;
                }
                if ($names->has($name)) {
                    $warnings[] = "isti naziv već ima {$names[$name]}";
                }
                $newNames[$name] = $line;
                $this->items[] = ['line' => $line, 'product' => null, 'data' => $data, 'changes' => [], 'warnings' => $warnings];

                continue;
            }

            $changes = $this->changes($product, $data);
            if ($changes === []) {
                $this->unchanged++;

                continue;
            }
            $keys = array_map(fn ($key) => ['brand' => 'brand_id', 'category' => 'category_id'][$key] ?? $key, array_keys($changes));
            $this->items[] = ['line' => $line, 'product' => $product, 'data' => array_intersect_key($data, array_flip($keys)), 'changes' => $changes, 'warnings' => $warnings];
        }

        if ($rows === []) {
            $this->errors[] = 'U datoteci nema nijednog artikla.';
        }
    }

    /** @return array<string, mixed> vrijednosti spremne za bazu */
    private function parse(int $line, array $row, ?Product $product, array &$warnings): array
    {
        $data = [];
        $fail = function (string $message) use ($line) {
            $this->errors[] = "Red $line: $message";
        };

        foreach ($row as $key => $raw) {
            if ($key === 'stock_before' || ($key === 'sku' && ($product || $this->text($raw) === null))) {
                continue;
            }

            $label = ProductExport::title($key);

            if ($raw instanceof DateTimeInterface) {
                $fail("Excel je u stupcu „{$label}“ broj pretvorio u datum. Upiši ga ponovno.");

                continue;
            }

            $text = $this->text($raw);
            if ($text === null && in_array($key, self::KEEP_WHEN_EMPTY, true)) {
                continue;
            }

            if ($text !== null && mb_strlen($text) > (self::LENGTHS[$key] ?? 10000)) {
                $fail("„{$label}“ može imati najviše ".self::LENGTHS[$key].' znakova.');

                continue;
            }

            switch ($key) {
                case 'brand':
                    $data['brand_id'] = $text === null ? null : ($this->brands[$this->key($text)] ?? $fail("marka „{$text}“ ne postoji. Prvo je dodaj pod Marke."));
                    break;
                case 'category':
                    $data['category_id'] = $this->categories[$this->key($text)] ?? $fail("kategorija „{$text}“ ne postoji. Kopiraj naziv s lista „Kategorije i marke“.");
                    break;
                case 'price':
                case 'sale_price':
                    $number = $text === null ? null : $this->number($raw);
                    if ($number === false || ($number !== null && ($number > 99999 || $number < ($key === 'price' ? 0 : 0.01)))) {
                        $fail("„{$text}“ nije ispravan iznos u stupcu „{$label}“.");
                    } else {
                        $data[$key] = $number === null ? null : number_format($number, 2, '.', '');
                    }
                    break;
                case 'stock':
                case 'warranty_months':
                    $number = $this->number($raw);
                    if ($number === false || floor($number) != $number || $number < 0 || $number > ($key === 'stock' ? 100000 : 120)) {
                        $fail("„{$text}“ nije ispravan broj u stupcu „{$label}“.");
                    } else {
                        $data[$key] = (int) $number;
                    }
                    break;
                case 'status':
                    $status = collect(ProductStatus::cases())->first(fn ($s) => in_array($this->key($text), [$this->key($s->value), $this->key($s->getLabel())], true));
                    $status ? $data['status'] = $status : $fail('status može biti Aktivan ili Skriven.');
                    break;
                case 'codes':
                    $codes = collect(preg_split('/[,;\n]+/', (string) $text))->map(fn ($code) => trim($code))->filter()->unique(fn ($code) => Text::normalize($code));
                    if ($bad = $codes->first(fn ($code) => mb_strlen($code) > 100 || Text::normalize($code) === '')) {
                        $fail('oznaka „'.Str::limit($bad, 40).'“ nije ispravna.');
                    }
                    $data['codes'] = $codes->values()->all();
                    break;
                default:
                    $data[$key] = $text;
            }
        }

        $price = $data['price'] ?? $product?->price;
        $sale = array_key_exists('sale_price', $data) ? $data['sale_price'] : $product?->sale_price;
        if ($sale !== null && $price !== null && (float) $sale >= (float) $price) {
            $fail('akcijska cijena mora biti manja od redovne.');
        }

        if ($product) {
            // Ko nije dirao zalihu u Excelu, ne smije vratiti ono što je u međuvremenu prodano.
            $exported = $this->number($row['stock_before'] ?? null);
            if (isset($data['stock']) && $exported !== false && (int) $exported === $data['stock']) {
                unset($data['stock']);
            } elseif (isset($data['stock']) && $exported !== false && (int) $exported !== $product->stock && $data['stock'] !== $product->stock) {
                $warnings[] = "zaliha se od izvoza promijenila sa $exported na $product->stock";
            }
            if ((float) $product->price <= 0 && (float) $price > 0 && ($data['status'] ?? $product->status) === ProductStatus::Hidden) {
                $warnings[] = 'dobiva cijenu, ali ostaje skriven. Da se vidi u trgovini, u stupac Status upiši Aktivan';
            }
        } else {
            foreach (['name', 'price', 'category_id'] as $key) {
                if (! isset($data[$key]) && ! ($key === 'category_id' && ($row['category'] ?? null) !== null)) {
                    $fail('novi artikl mora imati naziv, cijenu i kategoriju. Ako artikl već postoji, provjeri šifru.');
                    break;
                }
            }
            $data += ['stock' => config('shop.default_stock'), 'warranty_months' => config('shop.default_warranty_months'), 'status' => ProductStatus::Active];
        }

        // Artikal bez cijene ostaje skriven, isto kao u administraciji.
        if (isset($data['status']) && (float) $price <= 0) {
            $data['status'] = ProductStatus::Hidden;
        }

        return $data;
    }

    /** @return array<string, array{0: mixed, 1: mixed}> šta je bilo i šta će biti */
    private function changes(Product $product, array $data): array
    {
        $old = ProductExport::values($product);
        $changes = [];

        foreach ($data as $key => $value) {
            [$name, $from, $to] = match ($key) {
                'brand_id' => ['brand', $product->brand_id, $value],
                'category_id' => ['category', $product->primaryCategory()?->id, $value],
                'price', 'sale_price' => [$key, $product->$key, $value],
                'status' => ['status', $product->status, $value],
                'codes' => ['codes', $product->codes->pluck('code')->sort()->values()->all(), collect($value)->sort()->values()->all()],
                'description', 'review_note', 'seo_title', 'seo_description', 'name' => [$key, $this->text($product->$key), $value],
                default => [$key, $product->$key, $value],
            };

            if ($from !== $to) {
                $changes[$name] = [$old[$name], match ($key) {
                    'brand_id' => $value === null ? null : array_search($value, $this->brandNames(), true),
                    'category_id' => array_search($value, $this->categoryNames(), true),
                    'status' => $value->getLabel(),
                    'codes' => implode(', ', $value),
                    'price', 'sale_price' => $value === null ? null : (float) $value,
                    default => $value,
                }];
            }
        }

        return $changes;
    }

    /** @return array<string, int> */
    private function brandNames(): array
    {
        return once(fn () => Brand::pluck('id', 'name')->all());
    }

    /** @return array<string, int> */
    private function categoryNames(): array
    {
        return once(fn () => Category::with('parent')->get()->mapWithKeys(fn ($c) => [ProductExport::categoryPath($c) => $c->id])->all());
    }

    private function key(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private function text(mixed $value): ?string
    {
        if ($value === null || $value instanceof DateTimeInterface || is_bool($value)) {
            return null;
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));

        return $text === '' ? null : $text;
    }

    /** Prima 12.5, „12,50“, „1.234,50“ i „12,50 KM“. */
    private function number(mixed $value): float|false
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = preg_replace('/\s|\x{00A0}|(?:KM|€|EUR)$/iu', '', (string) $this->text($value));

        return match (true) {
            (bool) preg_match('/^\d+([.,]\d{1,2})?$/', $text) => (float) str_replace(',', '.', $text),
            (bool) preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $text) => (float) str_replace(['.', ','], ['', '.'], $text),
            default => false,
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = null;
                $rows = [];

                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $this->cells($row);

                    if ($columns === null) {
                        $columns = $this->columns($values);

                        continue;
                    }

                    $data = [];
                    foreach ($columns as $i => $key) {
                        $data[$key] = $values[$i] ?? null;
                    }

                    if (array_filter($data, fn ($value) => $value !== null && $value !== '') === []) {
                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw new InvalidArgumentException('Datoteka može imati najviše '.self::MAX_ROWS.' artikala.');
                    }
                    $rows[$line] = $data;
                }

                return $rows;
            }
        } finally {
            $reader->close();
        }

        return [];
    }

    private function cells(Row $row): array
    {
        // Čitač i običan tekst koji počinje znakom = vraća kao formulu, samo bez rezultata.
        return array_map(fn ($cell) => $cell instanceof FormulaCell ? ($cell->getComputedValue() ?? $cell->getValue()) : $cell->getValue(), $row->getCells());
    }

    /** @return array<int, string> redni broj kolone => ključ */
    private function columns(array $header): array
    {
        $known = [];
        foreach (ProductExport::COLUMNS as $key => [$label]) {
            $known[$this->key($label)] = $known[$this->key(ProductExport::title($key))] = $key;
        }

        $columns = [];
        foreach ($header as $i => $label) {
            $key = $known[$this->key((string) $this->text($label))] ?? null;
            if ($key !== null && ! in_array($key, $columns, true)) {
                $columns[$i] = $key;
            }
        }

        if (! in_array('sku', $columns, true)) {
            throw new InvalidArgumentException('Prvi red datoteke mora imati iste naslove stupaca kao izvoz, a stupac „Šifra“ je obavezan. Artikli moraju biti na prvom listu.');
        }

        return $columns;
    }
}
