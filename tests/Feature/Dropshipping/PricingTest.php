<?php

namespace Tests\Feature\Dropshipping;

use App\Models\Dropshipping\ProductPriceRule;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\PriceCalculator;
use App\Services\Dropshipping\Settings;
use App\Services\Dropshipping\Suppliers\Suppliers;

class PricingTest extends AgentTestCase
{
    /** Bez PDV-a, naknada i zaokruživanja marža mora biti točno ona iz pravila. */
    public function test_margin_and_markup_are_different_things(): void
    {
        Settings::save(['usd_rate' => 1, 'vat_percent' => 0, 'payment_percent' => 0, 'payment_fixed' => 0, 'min_profit' => 0, 'min_price' => 0, 'min_margin' => 0, 'rounding' => '0.01']);
        $calculator = app(PriceCalculator::class);

        $margin = $calculator->price(60, 0, 'DE', new ProductPriceRule(['type' => 'marza', 'percent' => 40]));
        $this->assertSame([100.0, 40.0, 40.0, 66.67], [$margin['price'], $margin['profit'], $margin['margin'], $margin['markup']]);

        $markup = $calculator->price(60, 0, 'DE', new ProductPriceRule(['type' => 'markup', 'percent' => 40]));
        $this->assertSame([84.0, 24.0, 28.57, 40.0], [$markup['price'], $markup['profit'], $markup['margin'], $markup['markup']]);
    }

    public function test_every_cost_is_covered(): void
    {
        Settings::save(['usd_rate' => 1, 'vat_percent' => 25, 'payment_percent' => 1.5, 'payment_fixed' => 0.25, 'customs_fee' => 3, 'other_costs' => 0.5, 'rounding' => '0.01']);
        $result = app(PriceCalculator::class)->price(10, 2, 'CN', new ProductPriceRule(['type' => 'marza', 'percent' => 40]));

        $this->assertSame(15.5, $result['cost']);
        $this->assertEqualsWithDelta($result['price'], $result['vat'] + $result['payment'] + $result['cost'] + $result['profit'], 0.02);
        $this->assertEqualsWithDelta(40, $result['margin'], 0.1);
        $this->assertSame(12.5, app(PriceCalculator::class)->price(10, 2, 'DE', null)['cost']);
    }

    public function test_rounding_never_lowers_the_price(): void
    {
        foreach (['0.90' => ['17.23' => 17.9, '17.9' => 17.9, '17.95' => 18.9], '0.99' => ['17.23' => 17.99, '18.0' => 18.99], '1.00' => ['17.01' => 18.0, '17.0' => 17.0], '0.50' => ['17.2' => 17.5, '17.51' => 18.0]] as $rounding => $cases) {
            Settings::save(['rounding' => (string) $rounding]);
            foreach ($cases as $price => $expected) {
                $this->assertSame($expected, PriceCalculator::round((float) $price), "$rounding: $price");
            }
        }
    }

    public function test_rule_is_chosen_by_scope_and_cost(): void
    {
        $product = $this->import();
        $rule = fn (float $cost) => app(PriceCalculator::class)->ruleFor($product, $cost)?->percent;

        $this->assertSame([40.0, 35.0, 30.0, 25.0], [$rule(5), $rule(20), $rule(50), $rule(100)]);

        ProductPriceRule::create(['scope' => 'dobavljac', 'scope_id' => $this->cj->id, 'percent' => 33]);
        $this->assertSame(33.0, $rule(5));
        ProductPriceRule::create(['scope' => 'proizvod', 'scope_id' => $product->id, 'percent' => 22]);
        $this->assertSame(22.0, $rule(5));
    }

    public function test_impossible_margin_blocks_the_product(): void
    {
        ProductPriceRule::query()->update(['percent' => 99]);

        $this->assertNotNull($this->import()->problem);
    }

    public function test_missing_rate_blocks_the_price_until_it_is_entered(): void
    {
        Settings::save(['usd_rate' => null]);
        $product = $this->import();
        $this->assertNull($product->price_min);
        $this->assertStringContainsString('Tečaj', $product->problem);

        Settings::save(['usd_rate' => 0.9]);
        app(Catalog::class)->sync($product, Suppliers::for($this->cj));
        $this->assertNotNull($product->refresh()->price_min);
        $this->assertNull($product->problem);
    }
}
