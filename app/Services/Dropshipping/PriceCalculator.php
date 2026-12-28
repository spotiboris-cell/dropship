<?php

namespace App\Services\Dropshipping;

use App\Models\Dropshipping\ProductPriceRule;
use App\Models\Dropshipping\SupplierProduct;
use Illuminate\Support\Collection;

/**
 * Prodajna cijena iz troška i pravila.
 *
 * Trošak T = nabavna + dostava + carina + ostalo. Od prodajne cijene P odbijaju se PDV i naknada za plaćanje, pa je
 * zarada = P / (1 + pdv) - P * naknada% - naknada - T.
 * Marža je zarada / (P bez PDV-a), a markup je zarada / T. To su dva različita broja i nikad se ne miješaju.
 */
class PriceCalculator
{
    /** @var Collection<int, ProductPriceRule>|null */
    private ?Collection $rules = null;

    /**
     * @return array{price: float, profit: float, margin: float, markup: float, cost: float, purchase: float, vat: float, payment: float, rule: ?ProductPriceRule, problem: ?string}
     */
    public function price(float $costUsd, float $shipping, ?string $shipFrom, ?ProductPriceRule $rule): array
    {
        $purchase = round(ExchangeRate::toShop($costUsd), 2);
        $cost = round($purchase + $shipping + $this->customs($shipFrom) + (float) Settings::get('other_costs'), 2);
        $vat = (float) Settings::get('vat_percent') / 100;
        $fee = (float) Settings::get('payment_percent') / 100;
        $fixed = (float) Settings::get('payment_fixed');
        $minProfit = (float) ($rule?->min_profit ?? Settings::get('min_profit'));

        // Dio svake naplaćene jedinice koji ostaje nakon PDV-a i naknade.
        $kept = 1 / (1 + $vat) - $fee;
        $percent = ($rule?->percent ?? 0) / 100;

        $prices = [
            (float) ($rule?->min_price ?? Settings::get('min_price')),
            ($cost + $fixed + $minProfit) / $kept,
        ];
        $problem = null;

        if ($rule === null) {
            $problem = 'Nijedno pravilo cijene ne vrijedi za ovaj proizvod.';
        } elseif ($rule->type === ProductPriceRule::MARKUP) {
            $prices[] = ($cost * (1 + $percent) + $fixed) / $kept;
        } elseif (($share = (1 - $percent) / (1 + $vat) - $fee) > 0) {
            $prices[] = ($cost + $fixed) / $share;
        } else {
            $problem = 'Marža iz pravila je previsoka uz ovaj PDV i naknadu za plaćanje.';
        }

        $price = self::round(max($prices));

        return ['rule' => $rule, 'cost' => $cost, 'purchase' => $purchase] + $this->result($price, $cost, $problem);
    }

    /** Zarada na zadanoj prodajnoj cijeni, npr. na onoj koju je administrator sam upisao. */
    public function result(float $price, float $cost, ?string $problem = null): array
    {
        $vatPercent = (float) Settings::get('vat_percent');
        $net = $price / (1 + $vatPercent / 100);
        $payment = $price * (float) Settings::get('payment_percent') / 100 + (float) Settings::get('payment_fixed');
        $profit = round($net - $payment - $cost, 2);
        $margin = $net > 0 ? round($profit / $net * 100, 2) : 0.0;

        // Zaokruženi prikaz marže ne smije zaustaviti proizvod koji je točno na granici.
        if ($profit < (float) Settings::get('min_profit') - 0.01) {
            $problem ??= 'Zarada je ispod najmanje dozvoljene.';
        } elseif ($margin < (float) Settings::get('min_margin') - 0.01) {
            $problem ??= 'Marža je ispod najmanje dozvoljene.';
        }

        return [
            'price' => $price, 'profit' => $profit, 'margin' => max(-9999, $margin), 'markup' => $cost > 0 ? round($profit / $cost * 100, 2) : 0.0,
            'vat' => round($price - $net, 2), 'payment' => round($payment, 2), 'problem' => $problem,
        ];
    }

    /** Pravilo proizvoda je ispred kategorije, kategorija ispred dobavljača, a dobavljač ispred globalnog. */
    public function ruleFor(SupplierProduct $product, float $purchase): ?ProductPriceRule
    {
        $this->rules ??= ProductPriceRule::where('is_active', true)->where('scope', '!=', ProductPriceRule::PRODUCT)->get();
        $category = $product->shopCategoryId();

        return $this->best(ProductPriceRule::where('is_active', true)->where('scope', ProductPriceRule::PRODUCT)->where('scope_id', $product->id)->get(), $purchase)
            ?? ($category ? $this->best($this->rules->where('scope', ProductPriceRule::CATEGORY)->where('scope_id', $category), $purchase) : null)
            ?? $this->best($this->rules->where('scope', ProductPriceRule::SUPPLIER)->where('scope_id', $product->supplier_id), $purchase)
            ?? $this->best($this->rules->where('scope', ProductPriceRule::GLOBAL), $purchase);
    }

    public function customs(?string $shipFrom): float
    {
        return $shipFrom !== null && in_array($shipFrom, config('dropshipping.eu'), true) ? 0.0 : (float) Settings::get('customs_fee');
    }

    /** Uvijek prema gore, da zaokruživanje ne pojede zaradu: 17,23 postaje 17,90. */
    public static function round(float $price): float
    {
        $cents = (int) ceil(round($price * 100, 4));
        $whole = intdiv($cents, 100) * 100;

        $rounded = match ((string) Settings::get('rounding')) {
            '0.90' => $cents <= $whole + 90 ? $whole + 90 : $whole + 190,
            '0.99' => $whole + 99,
            '0.50' => (int) ceil($cents / 50) * 50,
            '1.00' => (int) ceil($cents / 100) * 100,
            default => $cents,
        };

        return $rounded / 100;
    }

    /** @param Collection<int, ProductPriceRule> $rules */
    private function best(Collection $rules, float $purchase): ?ProductPriceRule
    {
        return $rules->filter(fn (ProductPriceRule $rule) => $rule->cost_from <= $purchase)->sortByDesc('cost_from')->first();
    }
}
