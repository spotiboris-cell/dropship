<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LowestPriceTest extends TestCase
{
    use RefreshDatabase;

    private function later(int $days): void
    {
        $this->travel($days)->days();
    }

    public function test_discount_shows_the_lowest_price_of_the_last_30_days(): void
    {
        $product = $this->product(['price' => 50]);
        $this->later(40);
        $product->update(['price' => 45]);
        $this->later(10);
        $product->update(['price' => 60]);
        $this->later(5);
        $product->update(['sale_price' => 40]);

        $this->assertSame('45.00', $product->refresh()->lowest_price);
        foreach (["/products/$product->slug", '/akcije', '/', '/kategorije/laptop'] as $url) {
            $this->get($url)->assertOk()->assertSee('Najniža cijena u 30 dana prije sniženja: 45,00 €');
        }
    }

    public function test_price_from_before_the_period_counts_while_it_was_still_valid(): void
    {
        $product = $this->product(['price' => 50]);
        $this->later(100);
        $product->update(['sale_price' => 40]);
        $this->assertSame('50.00', $product->refresh()->lowest_price);

        // Cijena koja je istekla prije više od 30 dana se ne broji.
        $product->update(['sale_price' => null]);
        $this->later(31);
        $product->update(['sale_price' => 45]);
        $this->assertSame('50.00', $product->refresh()->lowest_price);
    }

    public function test_raised_price_is_not_a_fake_discount(): void
    {
        $product = $this->product(['price' => 50]);
        $this->later(5);
        $product->update(['price' => 90, 'sale_price' => 50]);
        $product->update(['price' => 90, 'sale_price' => 55]);

        $this->assertFalse($product->refresh()->isDiscounted());
        $this->assertSame('55.00', $product->currentPrice());
        $this->get("/products/$product->slug")->assertSee('55,00 €')->assertDontSee('90,00 €');
        $this->get('/akcije')->assertDontSee($product->name);
    }

    public function test_new_product_has_no_earlier_price_to_compare(): void
    {
        $product = $this->product(['price' => 50, 'sale_price' => 40]);
        $this->assertFalse($product->isDiscounted());

        config(['shop.country' => 'BA']);
        $this->assertTrue($product->isDiscounted());
        $this->assertSame(1, Product::discounted()->count());
    }

    public function test_hidden_prices_and_other_changes_are_not_recorded(): void
    {
        $product = $this->product(['price' => 10, 'status' => 'skriven']);
        $product->update(['price' => 50, 'status' => 'aktivan']);
        $product->update(['stock' => 1, 'name' => 'Novi naziv']);
        $product->update(['status' => 'skriven']);
        $product->update(['status' => 'aktivan']);

        $this->assertSame(['50.00'], $product->prices()->pluck('price')->all());
        $this->assertNull($product->refresh()->lowest_price);
    }
}
