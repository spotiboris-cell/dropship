<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductExport;
use App\Services\ProductImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSheetTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $main = Category::create(['name' => 'Baterije', 'slug' => 'baterije']);
        $sub = Category::create(['name' => 'Za laptop', 'slug' => 'za-laptop', 'parent_id' => $main->id]);
        $this->product = $this->sheetProduct('ART-00001', '=Baterija A1', $sub);
        $this->product->update(['brand_id' => Brand::create(['name' => 'HP', 'slug' => 'hp'])->id, 'description' => "Prvi red\nDrugi <b>red</b> & š"]);
        $this->product->codes()->create(['code' => 'HS-04', 'is_confirmed' => true]);
        $this->product->codes()->create(['code' => 'HS03']);
        $this->sheetProduct('ART-00002', 'Baterija B2', $main);
    }

    public function test_unchanged_export_changes_nothing(): void
    {
        $import = ProductImport::read($this->export());

        $this->assertSame([[], [], 2], [$import->errors, $import->items, $import->unchanged]);
    }

    public function test_edited_file_changes_only_what_was_edited(): void
    {
        $import = $this->import(fn (array $rows) => [[...$rows[0], 'price' => '1.049,50 KM', 'sale_price' => 45, 'stock' => 9, 'category' => 'baterije', 'codes' => 'HS04, HS05', 'status' => 'skriven', 'description' => '']]);
        $this->assertSame([], $import->errors);
        $this->assertSame(['created' => 0, 'updated' => 1], $import->save());

        $product = $this->product->fresh();
        $this->assertSame(['1049.50', '45.00', 9, null, '=Baterija A1', ProductStatus::Hidden], [$product->price, $product->sale_price, $product->stock, $product->description, $product->name, $product->status]);
        $this->assertSame(['Baterije'], $product->categories->pluck('name')->all());
        $this->assertEquals(['HS04' => 1, 'HS05' => 0], $product->codes->pluck('is_confirmed', 'code')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, $product->stockMovements()->count());
        $this->assertSame(2, Product::count(), 'Artikal kojeg nema u fajlu ostaje.');
    }

    public function test_sales_made_after_the_export_are_kept(): void
    {
        $path = $this->export();
        $this->product->setStock(2, null);

        $this->assertSame([], ProductImport::read($path)->items);
        $import = $this->import(fn (array $rows) => [[...$rows[0], 'stock' => 20, 'stock_before' => 5]]);
        $this->assertStringContainsString('sa 5 na 2', $import->items[0]['warnings'][0]);
    }

    public function test_new_products_get_a_code_and_defaults(): void
    {
        $new = ['name' => 'Nova baterija', 'price' => 30, 'category' => 'Baterije > Za laptop'];
        $import = $this->import(fn () => [$new, ['sku' => 'ART-00003', 'name' => 'Druga'] + $new]);
        $this->assertSame([], $import->errors);
        $import->save();

        $product = Product::firstWhere('name', 'Nova baterija');
        $this->assertSame(['ART-00004', 'nova-baterija', 5, 12, ProductStatus::Active], [$product->sku, $product->slug, $product->stock, $product->warranty_months, $product->status]);
        $this->assertNotNull(Product::firstWhere('sku', 'ART-00003'));
    }

    public function test_hidden_product_that_gets_a_price_is_pointed_out(): void
    {
        $this->product->update(['price' => 0]);
        $import = $this->import(fn (array $rows) => [[...$rows[0], 'price' => 10]]);

        $this->assertStringContainsString('ostaje skriven', $import->items[0]['warnings'][0]);
    }

    public function test_missing_columns_are_left_alone(): void
    {
        $path = $this->file(['Šifra', 'Cijena (KM)'], [['art-00001', 77]]);
        ProductImport::read($path)->save();

        $this->assertSame(['77.00', 'HP'], [$this->product->fresh()->price, $this->product->fresh()->brand->name]);
    }

    #[DataProvider('mistakes')]
    public function test_mistakes_stop_the_import(array $change, string $message): void
    {
        $import = $this->import(fn (array $rows) => [[...$rows[0], ...$change], [...$rows[1], 'price' => 99]]);

        $this->assertStringContainsString($message, implode("\n", $import->errors));
        $this->expectException(\InvalidArgumentException::class);
        $import->save();
    }

    public static function mistakes(): array
    {
        return [
            'iznos' => [['price' => 'dvadeset'], 'nije ispravan iznos'],
            'negativno' => [['price' => -5], 'nije ispravan iznos'],
            'datum' => [['price' => new \DateTimeImmutable('2026-05-12')], 'pretvorio u datum'],
            'akcija' => [['sale_price' => 500], 'manja od redovne'],
            'zaliha' => [['stock' => 1.5], 'nije ispravan broj'],
            'marka' => [['brand' => 'Nepoznata'], 'marka „Nepoznata“ ne postoji'],
            'kategorija' => [['category' => 'Nema je'], 'kategorija „Nema je“ ne postoji'],
            'status' => [['status' => 'možda'], 'Aktivan ili Skriven'],
            'dupla šifra' => [['sku' => 'ART-00002'], 'je već u redu'],
            'isti naziv' => [['sku' => null], 'već postoji pod šifrom ART-00001'],
            'nepotpun novi' => [['sku' => 'X1', 'price' => null], 'mora imati naziv, cijenu i kategoriju'],
        ];
    }

    public function test_wrong_files_are_refused(): void
    {
        $this->assertStringContainsString('Šifra', ProductImport::read($this->file(['Nešto'], [['a']]))->errors[0]);
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'x'), 'nije excel');
        $this->assertStringContainsString('ne može pročitati', ProductImport::read($path)->errors[0]);
    }

    public function test_admin_checks_and_saves_with_a_backup(): void
    {
        $this->actingAs($this->user('admin'));
        $path = $this->file(['Šifra', 'Cijena (KM)'], [['ART-00001', 77]]);

        $page = Livewire::test(ImportProducts::class)
            ->set('file', UploadedFile::fake()->createWithContent('artikli.xlsx', file_get_contents($path)))
            ->call('check')->assertHasNoErrors()->assertSee('Mijenja se: 1')->assertSee('77,00');
        $this->assertSame('50.00', $this->product->fresh()->price, 'Pregled ništa ne snima.');

        $page->call('save')->assertNotified('Uvoz je završen')->assertActionVisible('backup');
        $this->assertSame('77.00', $this->product->fresh()->price);

        $files = Storage::disk('local')->files('uvoz-artikala');
        $this->assertCount(1, $files);
        $this->assertEquals(50, $this->rows(Storage::disk('local')->path($files[0]))[1][4]);
    }

    public function test_export_follows_the_table_filter(): void
    {
        $this->actingAs($this->user('admin'));
        $response = Livewire::test(ListProducts::class)->searchTable('B2')->callAction('export')->assertFileDownloaded();
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, base64_decode($response->effects['download']['content']));

        $this->assertSame(['Šifra', 'ART-00002'], array_column($this->rows($path), 0));
    }

    public function test_only_admin_can_export_and_import(): void
    {
        $this->actingAs($this->user('operater'));
        $this->get(ImportProducts::getUrl())->assertForbidden();
        Livewire::test(ListProducts::class)->assertActionHidden('export')->assertActionHidden('import');
    }

    private function sheetProduct(string $sku, string $name, Category $category): Product
    {
        $product = Product::create(['sku' => $sku, 'name' => $name, 'slug' => strtolower($sku), 'price' => 50, 'stock' => 5, 'warranty_months' => 12, 'status' => ProductStatus::Active]);
        $product->categories()->attach($category, ['is_primary' => true]);

        return $product;
    }

    private function export(): string
    {
        app(ProductExport::class)->write($path = tempnam(sys_get_temp_dir(), 'x'));

        return $path;
    }

    private function import(callable $edit): ProductImport
    {
        $keys = array_keys(ProductExport::COLUMNS);
        $rows = Product::with(['brand', 'categories.parent', 'codes'])->orderBy('id')->get()->map(fn ($p) => ProductExport::values($p))->all();
        $lines = array_map(fn ($row) => array_map(fn ($key) => $row[$key] ?? null, $keys), $edit($rows));

        return ProductImport::read($this->file(array_column(ProductExport::COLUMNS, 0), $lines));
    }

    private function file(array $header, array $lines): string
    {
        $writer = new Writer;
        $writer->openToFile($path = tempnam(sys_get_temp_dir(), 'x'));
        foreach ([$header, ...$lines] as $line) {
            // Naziv koji počinje znakom = mora ostati tekst.
            $writer->addRow(new Row(array_map(fn ($v) => is_string($v) && $v !== '' ? new StringCell($v, null) : Cell::fromValue($v, $v instanceof \DateTimeInterface ? (new Style)->setFormat('dd.mm.yyyy') : null), $line)));
        }
        $writer->close();

        return $path;
    }

    private function rows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        return $rows;
    }
}
