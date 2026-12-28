<?php

namespace Tests\Feature\Dropshipping;

use App\Services\Dropshipping\Suppliers\CjAdapter;
use App\Services\Dropshipping\Suppliers\QuotaException;
use App\Services\Dropshipping\Suppliers\SupplierException;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class CjAdapterTest extends AgentTestCase
{
    public function test_token_is_reused_and_stored_encrypted(): void
    {
        $this->cjAnswers['/product/globalWarehouseList'] = [['countryCode' => 'DE'], ['countryCode' => 'cn'], ['countryCode' => 'US', 'disabled' => true]];
        $api = Suppliers::for($this->cj);

        $this->assertSame(['DE', 'CN'], $api->warehouses());
        $api->warehouses();

        $this->assertSame(1, $this->cjRequests('/getAccessToken'));
        $this->assertStringNotContainsString('tajni-token', (string) DB::table('suppliers')->where('key', 'cj')->value('credentials'));
        $this->assertArrayNotHasKey('credentials', $this->cj->refresh()->toArray());
        Http::assertSent(fn (Request $r) => $r->hasHeader('CJ-Access-Token', 'tajni-token'));
    }

    public function test_rejected_token_is_replaced_once(): void
    {
        $calls = 0;
        $this->cjAnswers['/product/globalWarehouseList'] = function () use (&$calls) {
            return ++$calls === 1 ? $this->cjError(1600001) : [['countryCode' => 'DE']];
        };

        $this->assertSame(['DE'], Suppliers::for($this->cj)->warehouses());
        $this->assertSame(2, $this->cjRequests('/getAccessToken'));
    }

    public function test_failed_connection_is_shown_without_secrets(): void
    {
        $this->cjAnswers['/authentication/getAccessToken'] = $this->cjError(1600005, 'ne prihvaća ovaj API ključ');

        $this->assertFalse(Suppliers::check($this->cj));
        $this->assertStringContainsString('ne prihvaća ovaj API ključ', $this->cj->refresh()->status_message);
        $this->assertStringNotContainsString('CJ-test-kljuc', $this->cj->status_message);
    }

    public function test_temporary_and_permanent_errors_are_told_apart(): void
    {
        foreach ([[1600200, true, false], [1602001, false, true], [1600100, false, false]] as [$code, $isRetryable, $isNotFound]) {
            $this->cjAnswers['/product/query'] = $this->cjError($code);
            try {
                Suppliers::for($this->cj)->product('P1');
                $this->fail();
            } catch (SupplierException $e) {
                $this->assertSame([$isRetryable, $isNotFound], [$e->isRetryable, $e->isNotFound], (string) $code);
            }
        }
    }

    public function test_quota_stops_bulk_work_but_leaves_points_for_orders(): void
    {
        config(['dropshipping.cj.points_per_day' => 2015, 'dropshipping.cj.points_reserved' => 2000]);
        $api = Suppliers::for($this->cj);
        $api->product('P1');

        try {
            $api->product('P2');
            $this->fail();
        } catch (QuotaException $e) {
            $this->assertGreaterThan(0, $e->waitSeconds);
        }
        $this->assertSame('P2', $api->urgent()->product('P2')['id']);

        $this->cjAnswers['/product/query'] = $this->cjError(16900500);
        try {
            $api->urgent()->product('P3');
            $this->fail();
        } catch (QuotaException) {
            $this->assertSame(0, CjAdapter::quota()->left());
        }
    }

    public function test_product_page_address_and_sku_are_recognised(): void
    {
        $api = Suppliers::for($this->cj);
        $api->product('https://cjdropshipping.com/product/some-mouse-p-1392053744945991680.html');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pid=1392053744945991680'));
        $api->product('CJSB1001');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'productSku=CJSB1001'));
    }

    /** Potpis iz službene CJ dokumentacije (Start > Webhook, primjer 6). */
    public function test_webhook_signature_matches_the_official_example(): void
    {
        $this->cj->saveSecrets(['open_id' => '123']);
        $body = '{"messageId":"123111","messageType":"INSERT","params":"123","type":"PRODUCT"}';
        $request = fn (string $sign) => \Illuminate\Http\Request::create('/poruke/dobavljac/cj', 'POST', server: ['HTTP_SIGN' => $sign, 'CONTENT_TYPE' => 'application/json'], content: $body);

        $this->assertSame(['products' => []], Suppliers::for($this->cj)->readWebhook($request('AHxoGFMoS/4mZfJ5vFes5//Pz2QibFQhh3GlrTtnWpk=')));
        $this->assertNull(Suppliers::for($this->cj)->readWebhook($request('AHxoGFMoS/4mZfJ5vFes5//Pz2QibFQhh3GlrTtnWpl=')));
    }
}
