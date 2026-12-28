<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/** Excel s artiklima. Isti fajl se poslije izmjena vraća kroz ProductImport. */
class ProductExport
{
    /** Ključ => naslov kolone i širina. */
    public const COLUMNS = [
        'sku' => ['Šifra', 12],
        'name' => ['Naziv', 55],
        'brand' => ['Marka', 16],
        'category' => ['Kategorija', 40],
        'price' => ['Cijena (KM)', 12],
        'sale_price' => ['Akcijska cijena (KM)', 19],
        'stock' => ['Zaliha', 9],
        'stock_before' => ['Zaliha pri izvozu (ne mijenjaj)', 28],
        'warranty_months' => ['Garancija (mjeseci)', 18],
        'status' => ['Status', 10],
        'description' => ['Opis', 60],
        'codes' => ['Oznake i modeli', 40],
        'seo_title' => ['Naslov za Google', 30],
        'seo_description' => ['Opis za Google', 30],
        'review_note' => ['Za provjeru (kupci ne vide)', 30],
    ];

    /** Naslov kolone u valuti trgovine. */
    public static function title(string $key): string
    {
        return str_replace('(KM)', '('.Text::currency().')', self::COLUMNS[$key][0]);
    }

    /** @param Builder<Product>|null $query */
    public function write(string $path, ?Builder $query = null): void
    {
        $options = new Options;
        foreach (array_values(self::COLUMNS) as $i => [, $width]) {
            $options->setColumnWidth($width, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Artikli');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2)->setFreezeColumn('C'));
        $writer->addRow($this->row(array_map(self::title(...), array_keys(self::COLUMNS)), $bold));

        ($query ?? Product::query())->clone()->reorder()->with(['brand', 'categories.parent', 'codes'])->lazyById(300)
            ->each(fn (Product $product) => $writer->addRow($this->row(self::values($product))));

        // Dozvoljene vrijednosti, za kopiranje u prvi list.
        $writer->addNewSheetAndMakeItCurrent()->setName('Kategorije i marke');
        $writer->addRow($this->row(['Kategorije', 'Marke'], $bold));
        $categories = Category::with('parent')->get()->map(self::categoryPath(...))->sort()->values();
        $brands = Brand::orderBy('name')->pluck('name');
        for ($i = 0; $i < max($categories->count(), $brands->count()); $i++) {
            $writer->addRow($this->row([$categories[$i] ?? null, $brands[$i] ?? null]));
        }

        $writer->setCurrentSheet($sheet);
        $writer->close();
    }

    public static function categoryPath(Category $category): string
    {
        return $category->parent ? "{$category->parent->name} > $category->name" : $category->name;
    }

    /** @return array<string, string|int|float|null> */
    public static function values(Product $product): array
    {
        $category = $product->primaryCategory();

        return [
            'sku' => $product->sku,
            'name' => $product->name,
            'brand' => $product->brand?->name,
            'category' => $category ? self::categoryPath($category) : null,
            'price' => (float) $product->price,
            'sale_price' => $product->sale_price === null ? null : (float) $product->sale_price,
            'stock' => $product->stock,
            'stock_before' => $product->stock,
            'warranty_months' => $product->warranty_months,
            'status' => $product->status->getLabel(),
            'description' => $product->description,
            'codes' => $product->codes->sortBy('id')->pluck('code')->implode(', ') ?: null,
            'seo_title' => $product->seo_title,
            'seo_description' => $product->seo_description,
            'review_note' => $product->review_note,
        ];
    }

    /** Tekst uvijek ide kao tekst, da naziv koji počinje znakom = ne postane formula. */
    private function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn ($value) => match (true) {
            $value === null || $value === '' => new EmptyCell(null, $style),
            is_string($value) => new StringCell($value, $style),
            default => new NumericCell($value, $style),
        }, array_values($values)), $style);
    }
}
