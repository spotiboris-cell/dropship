<?php

namespace App\Http\Controllers;

use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierOrder;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Http\Request;

/**
 * Dobavljač javlja da se nešto promijenilo. Sadržaju poruke se ne vjeruje:
 * proizvod ili narudžba se samo označe, a tačno stanje se pročita od dobavljača u sljedećoj minuti.
 */
class DropshippingWebhookController extends Controller
{
    public function __invoke(Request $request, string $key)
    {
        abort_unless(Module::isReady() && config("dropshipping.suppliers.$key"), 404);
        $supplier = Supplier::where('key', $key)->firstOrFail();
        $changes = Suppliers::for($supplier)->readWebhook($request);
        abort_if($changes === null, 401);

        SupplierProduct::where('supplier_id', $supplier->id)->where(fn ($query) => $query
            ->whereIn('supplier_product_id', $changes['products'] ?? [])
            ->orWhereHas('variants', fn ($q) => $q->whereIn('supplier_variant_id', $changes['variants'] ?? [])))->update(['synced_at' => null]);
        SupplierOrder::whereIn('supplier_order_id', $changes['orders'] ?? [])->whereRelation('dropshippingOrder', 'supplier_id', $supplier->id)->update(['checked_at' => null]);

        return response()->json(['ok' => true]);
    }
}
