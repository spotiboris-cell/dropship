<?php

namespace Tests\Feature\Dropshipping;

use App\Models\Category;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Publisher;
use App\Services\Dropshipping\Settings;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Lažni CJ server s odgovorima u obliku iz službene dokumentacije. Testovi nikad ne zovu pravi API. */
abstract class AgentTestCase extends TestCase
{
    protected const SAFETY = ['manufacturer' => "Mouse Co.\nShenzhen, mouse@primjer.test", 'eu_responsible' => "EU Zastupnik GmbH\nBerlin, eu@primjer.test", 'safety_warnings' => 'Nije igračka.'];

    use RefreshDatabase;

    protected Supplier $cj;

    /** @var array<string, Closure|array> putanja => podaci ili funkcija */
    protected array $cjAnswers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('public');
        Storage::fake('local');
        config(['dropshipping.cj.key' => 'CJ-test-kljuc', 'dropshipping.cj.per_second' => 1000.0, 'shop.currency' => 'EUR', 'shop.country' => 'HR']);
        $this->cj = Supplier::where('key', 'cj')->sole();
        $this->cj->update(['status' => Supplier::CONNECTED]);
        Settings::save(['usd_rate' => 0.9, 'currency_buffer' => 0, 'usd_rate_auto' => false, 'sandbox' => false]);

        $this->cjAnswers = [
            '/authentication/getAccessToken' => ['openId' => 123, 'accessToken' => 'tajni-token', 'accessTokenExpiryDate' => now()->addDays(180)->toIso8601String(), 'refreshToken' => 'r'],
            '/product/query' => fn (Request $r) => $this->cjProduct($r['pid'] ?? 'P1'),
            '/logistic/freightCalculate' => [
                ['logisticName' => 'CJPacket Sporo', 'logisticPrice' => 1.0, 'logisticAging' => '25-40'],
                ['logisticName' => 'CJPacket', 'logisticPrice' => 2.0, 'logisticAging' => '6-12'],
                ['logisticName' => 'DHL', 'logisticPrice' => 20.0, 'logisticAging' => '3-5'],
            ],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = str_replace('/api2.0/v1', '', parse_url($request->url(), PHP_URL_PATH));
            if (str_contains($request->url(), 'slike.test')) {
                return Http::response($this->photo());
            }
            if (! array_key_exists($path, $this->cjAnswers)) {
                return null;
            }

            $answer = $this->cjAnswers[$path];
            $answer = $answer instanceof Closure ? $answer($request) : $answer;

            return isset($answer['code']) || ! is_array($answer) ? $answer : Http::response(['code' => 200, 'result' => true, 'message' => 'Success', 'data' => $answer]);
        });
    }

    protected function cjProduct(string $id = 'P1', array $data = [], array $variant = []): array
    {
        return $data + [
            'pid' => $id, 'productNameEn' => "Wireless Mouse $id", 'productSku' => "CJ$id", 'bigImage' => "https://slike.test/$id.jpg", 'productImageSet' => ["https://slike.test/$id.jpg", "https://slike.test/$id-2.jpg"],
            'productWeight' => 100, 'categoryId' => 'K1', 'categoryName' => 'Computer & Office > Accessories > Mouse', 'description' => '<p>Mouse with 1600 DPI.</p><script>x()</script>', 'status' => '3',
            'variants' => [
                $variant + ['vid' => "$id-V1", 'pid' => $id, 'variantSku' => "CJ$id-01", 'variantKey' => 'Black', 'variantWeight' => 100, 'variantSellPrice' => 5, 'inventories' => [['countryCode' => 'DE', 'totalInventory' => 10, 'cjInventory' => 4], ['countryCode' => 'CN', 'totalInventory' => 900, 'cjInventory' => 0]]],
                ['vid' => "$id-V2", 'pid' => $id, 'variantSku' => "CJ$id-02", 'variantKey' => 'White', 'variantWeight' => 100, 'variantSellPrice' => 6, 'inventories' => [['countryCode' => 'DE', 'totalInventory' => 3, 'cjInventory' => 3]]],
            ],
        ];
    }

    protected function cjError(int $code, string $message = 'greška', mixed $data = null): array
    {
        return ['code' => $code, 'result' => false, 'message' => $message, 'data' => $data];
    }

    protected function import(string $id = 'P1'): SupplierProduct
    {
        return app(Catalog::class)->import($this->cj, Suppliers::for($this->cj), $id)['product'];
    }

    protected function published(string $id = 'P1'): SupplierProduct
    {
        $product = $this->import($id);
        $product->update(['name' => "Bežični miš $id", 'description' => 'Miš s 1600 DPI.', ...self::SAFETY, 'category_id' => Category::firstOrCreate(['slug' => 'misevi', 'parent_id' => null], ['name' => 'Miševi'])->id]);
        app(Catalog::class)->prepare($product, Suppliers::for($this->cj));
        $this->assertSame([], app(Publisher::class)->blockers($product->refresh()));
        app(Publisher::class)->publish($product);

        return $product->refresh()->load('variants.product');
    }

    protected function cjRequests(string $path): int
    {
        return Http::recorded(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), $path))->count();
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
