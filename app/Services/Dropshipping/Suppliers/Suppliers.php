<?php

namespace App\Services\Dropshipping\Suppliers;

use App\Models\Dropshipping\Supplier;
use InvalidArgumentException;

/** Pronalazi klasu za dobavljača iz config/dropshipping.php. */
class Suppliers
{
    public static function for(Supplier $supplier): SupplierAdapter
    {
        $class = config("dropshipping.suppliers.$supplier->key") ?? throw new InvalidArgumentException("Dobavljač $supplier->key nema svoju klasu.");

        return $class::make($supplier);
    }

    /** Provjerava vezu i rezultat upisuje uz dobavljača. */
    public static function check(Supplier $supplier): bool
    {
        try {
            self::for($supplier)->connect();
            $supplier->update(['status' => Supplier::CONNECTED, 'status_message' => null, 'checked_at' => now()]);
        } catch (SupplierException $e) {
            $supplier->update(['status' => $supplier->status === Supplier::DISCONNECTED && ! self::for($supplier)->hasCredentials() ? Supplier::DISCONNECTED : Supplier::FAILED, 'status_message' => mb_substr($e->getMessage(), 0, 490), 'checked_at' => now()]);
        }

        return $supplier->isConnected();
    }
}
