<?php

namespace Tests\Feature\Dropshipping;

use App\Enums\Dropshipping\SupplierProductStatus;
use App\Enums\ProductStatus;
use App\Models\Dropshipping\ProductPriceRule;
use App\Models\Dropshipping\ProductSyncLog;
use App\Models\Dropshipping\SupplierImport;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Product;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Importer;
use App\Services\Dropshipping\Publisher;
use App\Services\Dropshipping\Settings;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class CatalogTest extends AgentTestCase
{
    private function sync(SupplierProduct $product): SupplierProduct
    {
        app(Catalog::class)->sync($product, Suppliers::for($this->cj));

        return $product->refresh()->load('variants.product');
    }

    private function change(array $data = [], array $variant = []): void
    {
        $this->cjAnswers['/product/query'] = fn (Request $r) => $this->cjProduct($r['pid'] ?? 'P1', $data, $variant);
    }

    private function searchResults(int $total): void
    {
        $this->cjAnswers['/product/listV2'] = function (Request $r) use ($total) {
            $ids = array_slice(range(1, $total), ($r['page'] - 1) * $r['size'], (int) $r['size']);

            return ['totalRecords' => $total, 'totalPages' => (int) ceil($total / $r['size']), 'content' => [['productList' => array_map(fn ($i) => ['id' => "S$i", 'nameEn' => "Item $i", 'sku' => "CJS$i", 'sellPrice' => '1.20 -- 3.40', 'warehouseInventoryNum' => 5], $ids)]]];
        };
    }

    private function work(): void
    {
        $this->artisan('shop:dropshipping', ['--seconds' => 60])->assertSuccessful();
    }

    public function test_import_keeps_originals_and_prefers_eu_warehouse(): void
    {
        $product = $this->import();

        $this->assertSame(['P1', 'CJP1', 'DE', 13, 'CJPacket', 12], [$product->supplier_product_id, $product->sku, $product->ship_from, $product->stock, $product->shipping_method, $product->delivery_days_max]);
        $this->assertSame('Wireless Mouse P1', $product->original_name);
        $this->assertNull($product->name);
        $this->assertSame(2, $product->variants()->count());
        $this->assertSame(0, Product::count());
        $this->assertGreaterThan(0, $product->price_min);
    }

    public function test_same_product_or_sku_is_never_duplicated(): void
    {
        $this->import();
        $this->import();
        // Isti artikal pod novim ID-jem dobavljača.
        $this->change(['pid' => 'P9', 'productSku' => 'CJP1']);
        $this->import('P9');

        $this->assertSame(1, SupplierProduct::count());
        $this->assertSame('P9', SupplierProduct::sole()->supplier_product_id);
    }

    public function test_similar_product_is_marked_as_duplicate(): void
    {
        $first = $this->import();
        $this->cjAnswers['/product/query'] = $this->cjProduct('P2', ['productNameEn' => 'MOUSE wireless, P1']);

        $this->assertSame($first->id, $this->import('P2')->duplicate_of_id);
    }

    public function test_bulk_import_goes_page_by_page_and_skips_known_products(): void
    {
        $this->searchResults(250);
        $this->cjAnswers['/product/query'] = fn (Request $r) => $this->cjProduct($r['pid']);
        $this->import('S5');

        $import = app(Importer::class)->start($this->cj, ['keyword' => 'item'], 1000);
        $this->work();

        $import->refresh();
        $this->assertSame([SupplierImport::DONE, 250, 249, 1, 0], [$import->status, $import->found, $import->imported, $import->skipped, $import->failed]);
        $this->assertSame(250, SupplierProduct::count());
        $this->assertSame(3, $this->cjRequests('/listV2'));
        // Ista težina i skladište: dostava se pita jednom, a ne 250 puta.
        $this->assertLessThan(5, $this->cjRequests('/freightCalculate'));
    }

    public function test_import_respects_limit_and_can_be_stopped_and_resumed(): void
    {
        $this->searchResults(300);
        $importer = app(Importer::class);
        $import = $importer->start($this->cj, ['keyword' => 'item'], 120);
        $importer->step($import);
        $importer->stop($import);
        $this->work();
        $this->assertSame(0, SupplierProduct::count());

        $importer->resume($import);
        $this->work();
        $this->assertSame([SupplierImport::DONE, 120], [$import->refresh()->status, $import->imported]);
        $this->assertSame(120, SupplierProduct::count());
    }

    public function test_top_products_are_split_evenly_between_categories(): void
    {
        $sizes = ['K1' => 500, 'K2' => 10, 'K3' => 500];
        $this->cjAnswers['/product/listV2'] = function ($r) use ($sizes) {
            $first = ($r['page'] - 1) * $r['size'] + 1;
            $numbers = $first > $sizes[$r['categoryId']] ? [] : range($first, min($sizes[$r['categoryId']], $first + $r['size'] - 1));

            return ['totalRecords' => $sizes[$r['categoryId']], 'totalPages' => (int) ceil($sizes[$r['categoryId']] / $r['size']),
                'content' => [['productList' => array_map(fn ($i) => ['id' => "$r[categoryId]-$i", 'listedNum' => 1000 - $i], $numbers)]]];
        };

        $import = app(Importer::class)->start($this->cj, ['categories' => array_keys($sizes), 'sort' => 'trending'], 40);
        $this->work();

        $this->assertSame([SupplierImport::DONE, 40], [$import->refresh()->status, $import->imported]);
        $count = fn (string $category) => SupplierProduct::where('supplier_product_id', 'like', "$category-%")->count();
        $this->assertSame([14, 10, 16], [$count('K1'), $count('K2'), $count('K3')]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'listV2') && (string) $r['orderBy'] === '1' && (string) $r['productFlag'] === '0');
    }

    public function test_import_stays_in_eu_warehouses_and_reports_the_shortfall(): void
    {
        $this->searchResults(30);
        // Svaki treći proizvod ima zalihu samo u Kini.
        $this->cjAnswers['/product/query'] = function (Request $r) {
            $data = $this->cjProduct($r['pid']);
            if ((int) substr($r['pid'], 1) % 3 === 0) {
                $data['variants'] = array_map(fn (array $variant) => ['inventories' => [['countryCode' => 'CN', 'totalInventory' => 900, 'cjInventory' => 900]]] + $variant, $data['variants']);
            }

            return $data;
        };
        $this->cjAnswers['/product/globalWarehouseList'] = [['countryCode' => 'CN'], ['countryCode' => 'DE']];
        $filters = ['keyword' => 'item', 'countries' => Importer::countries($this->cj)];
        $this->assertSame(['DE'], $filters['countries']);

        $import = app(Importer::class)->start($this->cj, $filters, 12);
        $this->work();
        $this->assertSame([SupplierImport::DONE, 12], [$import->refresh()->status, $import->imported]);

        $rest = app(Importer::class)->start($this->cj, $filters, 50);
        $this->work();
        $this->assertSame([SupplierImport::DONE, 8, 50], [$rest->refresh()->status, $rest->imported, $rest->wanted]);
        $this->assertSame(['DE'], SupplierProduct::distinct()->pluck('ship_from')->all());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'listV2') && ($r['countryCode'] ?? null) !== 'DE');
    }

    public function test_one_bad_product_does_not_stop_the_import(): void
    {
        $this->cjAnswers['/product/query'] = fn (Request $r) => $r['pid'] === 'B' ? $this->cjError(1602001, 'Product not found') : $this->cjProduct($r['pid']);
        $import = app(Importer::class)->start($this->cj, ['ids' => ['A', 'B', 'C']], 100);
        $this->work();

        $import->refresh();
        $this->assertSame([SupplierImport::DONE, 2, 1], [$import->status, $import->imported, $import->failed]);
    }

    public function test_used_quota_pauses_import_without_failures(): void
    {
        config(['dropshipping.cj.points_per_day' => 2030]);
        $import = app(Importer::class)->start($this->cj, ['ids' => ['A', 'B', 'C', 'D']], 100);
        $this->work();
        $import->refresh();
        $this->assertSame([SupplierImport::RUNNING, 0], [$import->status, $import->failed]);
        $this->assertLessThan(4, $import->imported);

        config(['dropshipping.cj.points_per_day' => 50000]);
        $this->travel(2)->days();
        $this->work();
        $this->assertSame([SupplierImport::DONE, 4], [$import->refresh()->status, $import->imported]);
    }

    public function test_publishing_creates_one_visible_product_with_variants(): void
    {
        $product = $this->published();
        [$black, $white] = $product->variants->pluck('product');

        $this->assertSame('Bežični miš P1, Black', $black->name);
        $this->assertSame([10, 3], [$black->stock, $white->stock]);
        $this->assertSame(ProductStatus::Active, $black->status);
        $this->assertSame(2, $black->images()->count());
        $this->get('/kategorije/misevi')->assertOk()->assertSee($black->url())->assertDontSee($white->url());
        $this->get($black->url())->assertOk()->assertSee('6 do 12 dana')->assertSee($white->url())->assertDontSee('plaćaš kuriru');
        $this->get('/pretraga?q=misevi')->assertOk();

        // Ponovljena objava ne pravi nove proizvode.
        app(Publisher::class)->publish($product);
        $this->assertSame(2, Product::count());
    }

    public function test_safety_data_is_required_and_shown_to_customers(): void
    {
        $product = $this->published();
        $page = $this->get($product->variants[0]->product->url())->assertOk();
        foreach (self::SAFETY as $value) {
            $page->assertSee($value);
        }

        $draft = $this->import('P2');
        $draft->update(['manufacturer' => self::SAFETY['manufacturer']]);
        $this->assertContains('Nedostaju podaci o sigurnosti: Odgovorna osoba u EU, Sigurnosna upozorenja.', app(Publisher::class)->blockers($draft));
    }

    public function test_out_of_stock_stops_sale_and_swaps_main_variant(): void
    {
        $product = $this->published();
        $this->change(variant: ['inventories' => []]);
        [$black, $white] = $this->sync($product)->variants->pluck('product');

        $this->assertSame([0, 3], [$black->stock, $white->stock]);
        $this->assertFalse($black->isAvailable());
        $this->assertSame([$white->id, null], [$black->variant_of_id, $white->variant_of_id]);
        $this->assertTrue(ProductSyncLog::where('field', 'stock')->where('sku', 'CJP1-01')->where('new', '0')->exists());
        $this->postJson('/kosarica', ['id' => $black->id])->assertJsonPath('count', 0);
    }

    public function test_hidden_when_out_of_stock_and_back_when_it_returns(): void
    {
        Settings::save(['when_out_of_stock' => 'sakrij']);
        $product = $this->published();
        $this->change(variant: ['inventories' => []]);
        $this->assertSame(ProductStatus::Hidden, $this->sync($product)->variants[0]->product->status);
        $this->change();
        $this->assertSame(ProductStatus::Active, $this->sync($product)->variants[0]->product->status);
    }

    public function test_cost_change_updates_price_but_manual_edits_stay(): void
    {
        $product = $this->published();
        [$black, $white] = $product->variants->pluck('product');
        $before = (float) $white->price;
        $black->update(['price' => 99, 'name' => 'Moj naziv']);

        $variants = $this->cjProduct()['variants'];
        $variants[0]['variantSellPrice'] = 8;
        $variants[1]['variantSellPrice'] = 9;
        $this->change(['variants' => $variants]);
        $this->sync($product);

        $this->assertSame(['99.00', 'Moj naziv'], [$black->refresh()->price, $black->name]);
        $this->assertGreaterThan($before, (float) $white->refresh()->price);
        $this->assertTrue(ProductSyncLog::where('field', 'cost')->where('sku', 'CJP1-02')->where('old', '6.00')->exists());

        Settings::save(['overwrite_manual_price' => true]);
        $this->sync($product);
        $this->assertNotSame('99.00', $black->refresh()->price);
    }

    public function test_product_hidden_by_admin_stays_hidden(): void
    {
        $product = $this->published();
        $black = $product->variants[0]->product;
        $black->update(['status' => ProductStatus::Hidden]);
        $this->sync($product);
        $this->assertSame(ProductStatus::Hidden, $black->refresh()->status);
    }

    public function test_withdrawn_product_is_archived_and_can_return(): void
    {
        $product = $this->published();
        $this->cjAnswers['/product/query'] = $this->cjError(1602001);
        $this->sync($product);
        $this->assertSame([SupplierProductStatus::Archived, 0], [$product->refresh()->status, $product->stock]);
        $black = Product::where('sku', 'CJP1-01')->sole();
        $this->assertSame(ProductStatus::Hidden, $black->status);

        $this->change();
        $this->sync($product);
        $this->assertSame([SupplierProductStatus::Published, null], [$product->refresh()->status, $product->problem]);
        $this->assertTrue($black->refresh()->isAvailable());
    }

    public function test_unprofitable_product_is_not_published(): void
    {
        Settings::save(['min_profit' => 500]);
        ProductPriceRule::query()->update(['min_profit' => 0]);
        $product = $this->import();
        $this->assertStringContainsString('Zarada', $product->problem);
        $this->assertContains($product->problem, app(Publisher::class)->blockers($product));
    }

    public function test_webhook_with_valid_signature_marks_product_for_sync(): void
    {
        Suppliers::for($this->cj)->product('P1');
        $product = $this->import();
        $body = json_encode(['type' => 'STOCK', 'params' => ['P1-V1' => [['areaId' => 1]]]]);
        $sign = base64_encode(hash_hmac('sha256', $body, '123', true));
        $send = fn (string $sign) => $this->call('POST', '/poruke/dobavljac/cj', [], [], [], ['HTTP_SIGN' => $sign, 'CONTENT_TYPE' => 'application/json'], $body);

        $send('pogrešan')->assertStatus(401);
        $this->assertNotNull($product->refresh()->synced_at);
        $send($sign)->assertOk();
        $this->assertNull($product->refresh()->synced_at);
        $this->post('/poruke/dobavljac/nema')->assertNotFound();

        $this->work();
        $this->assertNotNull($product->refresh()->synced_at);
    }

    public function test_unreachable_photo_host_does_not_break_publishing(): void
    {
        $this->cjAnswers['/product/query'] = $this->cjProduct('P1', ['bigImage' => 'http://127.0.0.1/a.jpg', 'productImageSet' => ['https://10.0.0.1/x.jpg']]);
        $this->assertSame(0, $this->published()->variants[0]->product->images()->count());
        $this->assertTrue(DB::table('supplier_sync_logs')->where('type', 'objava')->where('level', 'warning')->exists());
    }
}
