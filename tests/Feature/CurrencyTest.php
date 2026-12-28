<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\ProductExport;
use App\Support\Shop;
use App\Support\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_bosnian_shop_can_still_use_km(): void
    {
        config(['shop.currency' => 'BAM', 'shop.country' => 'BA']);
        Setting::addMissing();

        $this->assertNotNull(Setting::find('olx_shop'));
        $this->assertSame('Cijena dostave (KM)', Setting::find('delivery_fee')->label);
        $this->assertSame('12,50 KM', Text::km(12.5));
        $this->assertSame('Cijena (KM)', ProductExport::title('price'));
    }

    public function test_default_shop_is_croatian_and_in_euros(): void
    {
        Setting::addMissing();
        Setting::firstWhere('key', 'phone')->update(['value' => '091 234 5678']);
        $product = $this->product(['price' => 19.90]);

        $this->get("/products/$product->slug")->assertOk()->assertSee('19,90 €')->assertSee('"priceCurrency":"EUR"', false)->assertDontSee(' KM');
        $this->get('/')->assertOk()->assertSee('Hrvatskoj')->assertDontSee('BiH');
        $this->assertStringContainsString('<html lang="hr">', $this->get('/')->getContent());
        $this->assertNull(Setting::find('olx_shop'));
        $this->assertSame('Cijena dostave (€)', Setting::firstWhere('key', 'delivery_fee')->label);
        $this->assertSame('tel:+385912345678', Shop::phoneLink());
        $this->assertSame('Cijena (€)', ProductExport::title('price'));
    }
}
