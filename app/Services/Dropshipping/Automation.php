<?php

namespace App\Services\Dropshipping;

use App\Models\Dropshipping\ProductPriceRule;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierProduct;

/** Granice za automatski rad. Administrator može ručno objaviti i proizvod koji ih ne ispunjava. */
class Automation
{
    /** @return string[] pravila koja proizvod ne ispunjava */
    public static function violations(SupplierProduct $product): array
    {
        $product->loadMissing(['supplierCategory', 'variants']);
        $costs = ExchangeRate::rate() ? $product->variants->where('is_active', true)->map(fn ($variant) => ExchangeRate::toShop((float) $variant->cost_usd)) : collect();
        $limits = Settings::all();
        $days = $product->delivery_days_max;

        return array_values(array_filter([
            $limits['cost_from'] !== null && $costs->min() < $limits['cost_from'] ? 'Nabavna cijena je ispod dozvoljene.' : null,
            $limits['cost_to'] !== null && $costs->max() > $limits['cost_to'] ? 'Nabavna cijena je iznad dozvoljene.' : null,
            self::isCategoryAllowed($product->supplierCategory, $product->supplier_id) ? null : 'Kategorija dobavljača nije dozvoljena.',
            $limits['only_eu'] && ! in_array($product->ship_from, config('dropshipping.eu'), true) ? 'Nije u EU skladištu.' : null,
            // Pravilo ocjene vrijedi samo kad dobavljač ocjenu objavljuje.
            $limits['min_rating'] !== null && $product->rating !== null && $product->rating < $limits['min_rating'] ? 'Ocjena je ispod dozvoljene.' : null,
            $limits['max_delivery_days'] > 0 && ($days === null || $days > $limits['max_delivery_days']) ? 'Rok dostave je predug ili nepoznat.' : null,
            $product->margin_min === null || $product->margin_min < $limits['min_margin'] ? 'Marža je ispod najmanje dozvoljene.' : null,
            $product->duplicate_of_id !== null ? 'Vjerovatno je duplikat postojećeg proizvoda.' : null,
        ]));
    }

    /** Čim postoji ijedna dozvoljena kategorija, sve ostale su zabranjene. */
    public static function isCategoryAllowed(?SupplierCategory $category, int $supplierId): bool
    {
        if ($category?->rule === SupplierCategory::FORBIDDEN) {
            return false;
        }

        return $category?->rule === SupplierCategory::ALLOWED
            || SupplierCategory::where('supplier_id', $supplierId)->where('rule', SupplierCategory::ALLOWED)->doesntExist();
    }

    /** Cijena se mijenja za sve proizvode na koje pravilo može uticati. */
    public static function markForReprice(?ProductPriceRule $rule = null): int
    {
        return SupplierProduct::query()->when($rule, fn ($query) => match ($rule->scope) {
            ProductPriceRule::PRODUCT => $query->whereKey($rule->scope_id),
            ProductPriceRule::SUPPLIER => $query->where('supplier_id', $rule->scope_id),
            ProductPriceRule::CATEGORY => $query->where(fn ($q) => $q->where('category_id', $rule->scope_id)->orWhere(fn ($q) => $q->whereNull('category_id')->whereRelation('supplierCategory', 'category_id', $rule->scope_id))),
            default => $query,
        })->update(['needs_reprice' => true]);
    }
}
