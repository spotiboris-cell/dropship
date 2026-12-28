<?php

namespace App\Services;

use App\Enums\OlxAdStatus;
use App\Enums\ProductStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\OlxAd;
use App\Models\OlxProposal;
use App\Models\Product;
use App\Support\CategoryGuess;
use App\Support\ProductName;
use App\Support\Text;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Pronalazi nove oglase u OLX trgovini i od njih pravi proizvode.
 * Postojeće proizvode ne mijenja i ništa ne briše, ni kad oglas nestane s OLX-a.
 */
class OlxSync
{
    /** Novi i obnovljeni oglasi su na početku, pa se cijela trgovina čita samo jednom dnevno. */
    private const FIRST_PAGES = 3;

    private const MAX_PAGES = 100;

    /** Koliko se artikala najviše doda odjednom, da provjera ne traje predugo. */
    public const BATCH = 10;

    /** Više novih oglasa od ovoga liči na promjenu OLX-a, a ne na novu robu. */
    private const SUSPICIOUS = 100;

    private const MAX_ATTEMPTS = 5;

    private const MAX_IMAGES = 6;

    private const STATE = 'olx.json';

    private ?CategoryGuess $guess = null;

    public function __construct(private OlxReader $reader) {}

    /** @return array{auto: bool, checked_at: ?string, full_at: ?string, error: ?string, import: ?array{unbranded: bool, before: ?int, total: int, added: int, linked: int, failed: int, skipped: int, is_done: bool}} */
    public static function state(): array
    {
        return (json_decode((string) Storage::disk('local')->get(self::STATE), true) ?: [])
            + ['auto' => true, 'checked_at' => null, 'full_at' => null, 'error' => null, 'import' => null];
    }

    public static function remember(array $changes): void
    {
        Storage::disk('local')->put(self::STATE, json_encode($changes + self::state()));
    }

    /**
     * Pronalazi nove oglase i dodaje ih u webshop.
     *
     * @param  bool  $isQuick  čita samo početak trgovine, jer hosting prekida preduge zahtjeve iz preglednika
     * @return array{found: int, added: int, linked: int, failed: int}|null null kad druga provjera već radi
     */
    public function run(bool $isQuick = false): ?array
    {
        return $this->alone(function () use ($isQuick) {
            try {
                $found = $this->find($isQuick);
                $error = null;
            } catch (Throwable $e) {
                report($e);
                self::remember(['error' => 'OLX se ne može pročitati: '.Str::limit($e->getMessage(), 200)]);

                throw $e;
            }

            $count = ['found' => $found, 'added' => 0, 'linked' => 0, 'failed' => 0];
            $waiting = OlxAd::where('status', OlxAdStatus::New)->where('attempts', '<', self::MAX_ATTEMPTS)->orderBy('attempts')->orderBy('olx_id');

            if ($waiting->count() > self::SUSPICIOUS) {
                $error = 'Odjednom čeka više od '.self::SUSPICIOUS.' novih oglasa, pa ništa nije dodano samo. Pregledaj listu i dodaj ih ručno.';
            } else {
                foreach ($waiting->limit(self::BATCH)->get() as $ad) {
                    $count[$this->tryAdd($ad)]++;
                }
            }

            $this->proposeForEarlier(self::BATCH - $count['added'] - $count['linked'] - $count['failed']);
            self::remember(['checked_at' => now()->toIso8601String(), 'error' => $error]);

            return $count;
        });
    }

    /**
     * Dodaje izabrane oglase, i one koji su na OLX-u bili prije ovog modula.
     *
     * @param  iterable<OlxAd>  $ads
     * @return array{added: int, linked: int, failed: int}|null
     */
    public function addMany(iterable $ads): ?array
    {
        return $this->alone(function () use ($ads) {
            $count = ['added' => 0, 'linked' => 0, 'failed' => 0];
            foreach ($ads as $ad) {
                if ($ad->refresh()->canBeAdded()) {
                    $count[$this->tryAdd($ad)]++;
                }
            }

            return $count;
        });
    }

    /** Pokreće uvoz svih oglasa čiju kategoriju i marku webshop već ima. Posao rade koraci iz importStep(). */
    public static function startImport(bool $withUnbranded): void
    {
        self::remember(['import' => [
            'unbranded' => $withUnbranded, 'before' => null, 'total' => OlxAd::importable()->count(),
            'added' => 0, 'linked' => 0, 'failed' => 0, 'skipped' => 0, 'is_done' => false,
        ]]);
    }

    public static function isImporting(): bool
    {
        return (self::state()['import']['is_done'] ?? true) === false;
    }

    /** Nastavlja uvoz gdje je stao, dok ne istekne zadano vrijeme. Ne radi ništa kad druga provjera već traje. */
    public function importStep(int $seconds): void
    {
        $this->alone(function () use ($seconds) {
            $until = microtime(true) + $seconds;

            // Stanje se čita prije svakog oglasa, da dugme „Zaustavi uvoz“ odmah djeluje.
            while (self::isImporting() && microtime(true) < $until) {
                $before = self::state()['import']['before'];
                $ad = OlxAd::importable()->when($before, fn ($query) => $query->where('olx_id', '<', $before))->orderByDesc('olx_id')->first();
                $result = $ad ? $this->tryAdd($ad, onlyKnown: true, withUnbranded: self::state()['import']['unbranded']) : null;

                $import = self::state()['import'];
                if ($result === null) {
                    $import['is_done'] = true;
                } else {
                    $import[$result]++;
                    $import['before'] = $ad->olx_id;
                }
                if (self::isImporting()) {
                    self::remember(['import' => $import]);
                }
            }
        });
    }

    private function alone(callable $work): mixed
    {
        set_time_limit(600);
        $lock = Cache::lock('olx-provjera', 900);
        if (! $lock->get()) {
            return null;
        }

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** Upisuje oglase kojih još nema u evidenciji. */
    private function find(bool $isQuick): int
    {
        $fullAt = self::state()['full_at'];
        $isFull = ! $isQuick && ($fullAt === null || now()->diffInHours($fullAt, true) >= 24);
        $known = OlxAd::all(['id', 'olx_id', 'price', 'old_price'])->keyBy('olx_id');
        $seen = [];

        for ($number = 1; $number <= ($isFull ? self::MAX_PAGES : self::FIRST_PAGES); $number++) {
            $page = array_diff_key($this->reader->page($number), $seen);
            if ($page === []) {
                break;
            }
            $seen += $page;
            if ($isFull && ! app()->runningUnitTests()) {
                usleep(300_000);
            }
        }

        if ($seen === []) {
            throw new RuntimeException('na stranici trgovine nije pronađen nijedan oglas.');
        }

        $new = array_diff_key($seen, $known->all());
        foreach ($new as $ad) {
            OlxAd::create($ad + ['status' => str_starts_with($ad['url'], '/artikal/') ? OlxAdStatus::New : OlxAdStatus::Ignored]);
        }

        // Cijena u evidenciji prati OLX. Cijena proizvoda se ovdje ne mijenja.
        foreach (array_intersect_key($seen, $known->all()) as $id => $ad) {
            $known[$id]->fill(['price' => $ad['price'], 'old_price' => $ad['old_price']])->save();
        }

        if ($isFull) {
            self::remember(['full_at' => now()->toIso8601String()]);
        }

        return count($new);
    }

    /** @return 'added'|'linked'|'failed'|'skipped' */
    private function tryAdd(OlxAd $ad, bool $onlyKnown = false, bool $withUnbranded = true): string
    {
        try {
            return $this->add($ad, $onlyKnown, $withUnbranded);
        } catch (Throwable $e) {
            report($e);
            $ad->update(['attempts' => min(255, $ad->attempts + 1), 'note' => Str::limit('Nije dodan: '.$e->getMessage(), 300)]);

            return 'failed';
        }
    }

    private function add(OlxAd $ad, bool $onlyKnown, bool $withUnbranded): string
    {
        // Oglas koji je već jednom preskočen čita se ponovo tek kad više nema razloga za preskakanje.
        if ($onlyKnown && $ad->olx_category !== null && $this->skip($ad, $withUnbranded)) {
            return 'skipped';
        }

        $data = $this->reader->ad($ad->url);
        $ad->fill(['olx_category' => $data['category'], 'olx_brand' => $data['brand']]);

        if ($same = $this->sameProduct($data['name'])) {
            $ad->update(['product_id' => $same->id, 'status' => OlxAdStatus::Linked, 'note' => "Isti naziv već ima $same->sku, pa nije dodan ponovno."]);

            return 'linked';
        }

        if ($onlyKnown && $this->skip($ad, $withUnbranded)) {
            return 'skipped';
        }

        $name = ProductName::clean($data['name']);
        $price = $data['price'];
        $regular = $price !== null && $ad->old_price !== null && (float) $ad->old_price > $price ? (float) $ad->old_price : $price;
        [$category, $isSure, $categoryProposal] = $this->category($data);
        [$brand, $brandProposal] = $this->brand($name, $data['brand']);

        $sku = Product::nextSku();
        $photos = $this->photos($data['images'], $sku);
        $notes = array_values(array_filter([
            $price === null ? 'Upisati cijenu.' : null,
            $photos === [] ? 'Nema fotografije.' : null,
            match (true) {
                $isSure => null,
                $categoryProposal?->status === OlxProposal::WAITING => $categoryProposal->note(),
                default => 'Provjeriti kategoriju.',
            },
            preg_match('/garancij/iu', $name) ? 'Provjeriti jamstvo u nazivu.' : null,
            $data['is_new'] ? null : 'Na OLX-u nije označen kao nov.',
        ]));

        try {
            DB::transaction(function () use ($ad, $data, $name, $price, $regular, $category, $brand, $categoryProposal, $brandProposal, $sku, $photos, $notes) {
                $product = Product::create([
                    'brand_id' => $brand,
                    'name' => $name,
                    'slug' => Product::freeSlug($name),
                    'sku' => $sku,
                    'description' => $this->describe($name, $data['description']),
                    'price' => $regular ?? 0,
                    'sale_price' => $regular > $price ? $price : null,
                    'stock' => config('shop.default_stock'),
                    'warranty_months' => config('shop.default_warranty_months'),
                    'status' => $notes === [] ? ProductStatus::Active : ProductStatus::Hidden,
                    'review_note' => $notes === [] ? null : 'S OLX-a. '.implode(' ', $notes),
                ]);
                $product->categories()->attach($category, ['is_primary' => true]);
                $product->source()->create([
                    'name' => $data['name'], 'price' => $price ?? 0, 'description' => $data['description'] ?: null,
                    'url' => $ad->link(), 'image_url' => $data['images'][0] ?? null, 'imported_at' => now(),
                ]);
                foreach ($photos as $position => $path) {
                    $product->images()->create(['path' => $path, 'position' => $position]);
                }
                foreach (ProductName::codes($name) as $code) {
                    $product->codes()->create(['code' => $code]);
                }
                $this->specs($product);
                $ad->update([
                    'product_id' => $product->id, 'status' => OlxAdStatus::Added,
                    'brand_proposal_id' => $brandProposal?->id, 'category_proposal_id' => $categoryProposal?->id,
                    'note' => $notes === [] ? null : 'Skriven u webshopu. '.implode(' ', $notes),
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($photos);

            throw $e;
        }

        return 'added';
    }

    /** Preskače oglas čija kategorija ili marka nije poznata i na njemu zapisuje razlog. */
    private function skip(OlxAd $ad, bool $withUnbranded): bool
    {
        [, $isSure, $category] = $this->category(['name' => $ad->title, 'category' => (string) $ad->olx_category]);
        [$brandId, $brand] = $this->brand(ProductName::clean($ad->title), (string) $ad->olx_brand);

        $reason = match (true) {
            $category?->status === OlxProposal::WAITING => "nova kategorija „{$category->label()}“ čeka potvrdu.",
            ! $isSure => 'kategorija nije sigurna.',
            $brand?->status === OlxProposal::WAITING => "nova marka „{$brand->name}“ čeka potvrdu.",
            // Kategoriju koju je administrator sam potvrdio marka ne zaustavlja, jer umjetno cvijeće, na primjer, nema marku.
            $brandId === null && ! $withUnbranded && $category?->status !== OlxProposal::ACCEPTED => 'nema marke u nazivu.',
            default => null,
        };
        $ad->fill(['category_proposal_id' => $category?->id, 'brand_proposal_id' => $brand?->id, 'note' => $reason ? "Preskočen: $reason" : null])->save();

        return $reason !== null;
    }

    /** Isti naziv, bez obzira na velika slova, kvačice, razmake i crtice. */
    private function sameProduct(string $name): ?Product
    {
        $keys = array_unique([Text::normalize($name), Text::normalize(ProductName::clean($name))]);

        return Product::query()->select(['id', 'sku', 'name'])->lazyById(500)->first(fn (Product $product) => in_array(Text::normalize($product->name), $keys, true));
    }

    /**
     * Nepoznata OLX kategorija ide na potvrdu, a artikal dotle čeka među nerazvrstanima.
     *
     * @return array{0: int, 1: bool, 2: ?OlxProposal} kategorija, da li je sigurna i prijedlog
     */
    private function category(array $data): array
    {
        if (CategoryGuess::isUnknown($data['category'])) {
            $proposal = OlxProposal::propose(OlxProposal::CATEGORY, $data['category']);

            return $proposal->status === OlxProposal::ACCEPTED
                ? [$proposal->category_id, true, $proposal]
                : [$this->unsorted(), false, $proposal];
        }

        [$category, $isSure] = ($this->guess ??= new CategoryGuess)->for($data['name'], $data['category']);

        return [$category ?? $this->unsorted(), $isSure, null];
    }

    private function unsorted(): int
    {
        return Category::firstOrCreate(['parent_id' => null, 'slug' => 'rucno-razvrstati'], ['name' => 'Ručno razvrstati', 'position' => 99, 'is_visible' => false])->id;
    }

    /**
     * Najduža postojeća marka koja stoji u nazivu. Ako je nema, predlaže se nova, ali samo kad je i ona u nazivu,
     * jer OLX ponekad upiše pogrešnu marku.
     *
     * @return array{0: ?int, 1: ?OlxProposal}
     */
    private function brand(string $name, string $olxBrand): array
    {
        $words = ' '.self::plain($name).' ';
        $isInName = fn (string $brand) => str_contains($words, ' '.self::plain($brand).' ');

        $existing = Brand::all(['id', 'name'])->sortByDesc(fn (Brand $brand) => mb_strlen($brand->name))->first(fn (Brand $brand) => $isInName($brand->name));
        if ($existing) {
            return [$existing->id, null];
        }

        // „GP Batteries“ je u nazivu samo „GP“.
        $new = $olxBrand !== '' && $isInName(Str::before($olxBrand, ' ')) ? $olxBrand : collect(config('olx.brands'))->first($isInName);
        if ($new === null) {
            return [null, null];
        }

        $proposal = OlxProposal::propose(OlxProposal::BRAND, $new);

        return [$proposal->status === OlxProposal::ACCEPTED ? $proposal->brand_id : null, $proposal];
    }

    /** „BLACK & DECKER“ i „Black+Decker“ postaju „black and decker“. */
    private static function plain(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii(preg_replace('/\s*[&+]\s*/u', ' and ', $text)))));
    }

    /** Prijedlozi za artikle koje je ranija verzija modula već dodala. */
    private function proposeForEarlier(int $limit): void
    {
        foreach (OlxAd::with('product')->where('status', OlxAdStatus::Added)->whereNull('olx_category')->whereNotNull('product_id')->limit($limit)->get() as $ad) {
            try {
                $data = $this->reader->ad($ad->url);
            } catch (Throwable $e) {
                report($e);
                $ad->update(['olx_category' => '']);

                continue;
            }

            DB::transaction(function () use ($ad, $data) {
                $product = $ad->product;
                $ad->olx_category = $data['category'];

                if ($product->brand_id === null) {
                    [$brand, $proposal] = $this->brand($product->name, $data['brand']);
                    $ad->brand_proposal_id = $proposal?->id;
                    $brand === null ?: $product->update(['brand_id' => $brand]);
                }

                $question = 'Provjeriti kategoriju.';
                if (str_contains((string) $product->review_note, $question) && CategoryGuess::isUnknown($data['category'])) {
                    $proposal = OlxProposal::propose(OlxProposal::CATEGORY, $data['category']);
                    if ($proposal->status !== OlxProposal::REJECTED) {
                        $ad->category_proposal_id = $proposal->id;
                        $ad->note = str_replace($question, $proposal->note(), (string) $ad->note);
                        $product->update(['review_note' => str_replace($question, $proposal->note(), $product->review_note)]);
                    }
                }
                $ad->save();

                if ($ad->category_proposal_id && $proposal->status === OlxProposal::ACCEPTED) {
                    $proposal->accept($proposal->category_id);
                }
            });
        }
    }

    private function describe(string $name, string $text): string
    {
        return implode("\n", array_filter([
            $text,
            ($months = config('shop.default_warranty_months')) ? "Jamstvo $months mjeseci." : null,
            collect(config('olx.advice'))->first(fn (string $advice, string $words) => preg_match("~$words~iu", $name)),
        ]));
    }

    /** Mjere iz config/olx.php, samo kad naziv navodi jednu vrijednost. */
    private function specs(Product $product): void
    {
        foreach (config('olx.specs') as $slug => ['name' => $label, 'units' => $list]) {
            $units = implode('|', array_map(fn (string $unit) => preg_quote($unit, '/'), $list));
            preg_match_all("/(?<![\\p{L}\\d.,\\-])(\\d+(?:[.,]\\d+)?)\\s?($units)(?![\\p{L}\\d\\-\\/])/iu", $product->name, $matches, PREG_SET_ORDER);
            if (count($matches) !== 1) {
                continue;
            }
            $attribute = Attribute::firstOrCreate(['slug' => $slug], ['name' => $label, 'position' => (int) Attribute::max('position') + 1]);
            $product->specs()->create([
                'attribute_id' => $attribute->id,
                'number' => str_replace(',', '.', $matches[0][1]),
                'unit' => collect($list)->first(fn (string $unit) => Str::lower($unit) === Str::lower($matches[0][2])),
            ]);
        }
    }

    /**
     * Fotografija koja se ne može preuzeti ne zaustavlja ostale.
     *
     * @param  string[]  $urls
     * @return string[] putanje na disku trgovine
     */
    private function photos(array $urls, string $sku): array
    {
        $paths = [];

        foreach (array_slice($urls, 0, self::MAX_IMAGES) as $url) {
            try {
                [$content, $extension] = $this->shrink($this->reader->image($url));
                $path = 'proizvodi/'.$sku.'-'.Str::lower(Str::random(6)).".$extension";
                Storage::disk('public')->put($path, $content) ? $paths[] = $path : throw new RuntimeException('Fotografija se ne može spremiti.');
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $paths;
    }

    /** @return array{0: string, 1: string} sadržaj i nastavak fajla */
    private function shrink(string $content): array
    {
        $info = @getimagesizefromstring($content);
        $extension = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if ($extension === null || $info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('Datoteka nije ispravna fotografija.');
        }

        if (! function_exists('imagewebp') || ! $image = @imagecreatefromstring($content)) {
            return [$content, $extension];
        }

        imagepalettetotruecolor($image);
        $scale = min(1, 1200 / max($info[0], $info[1]));
        if ($scale < 1) {
            $image = imagescale($image, (int) round($info[0] * $scale), (int) round($info[1] * $scale));
        }
        ob_start();
        imagewebp($image, null, 82);

        return [(string) ob_get_clean(), 'webp'];
    }
}
