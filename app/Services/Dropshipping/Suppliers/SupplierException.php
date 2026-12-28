<?php

namespace App\Services\Dropshipping\Suppliers;

use RuntimeException;

/** Greška dobavljača. isRetryable kaže da li isti zahtjev kasnije može uspjeti. */
class SupplierException extends RuntimeException
{
    public function __construct(string $message, public readonly int $supplierCode = 0, public readonly bool $isRetryable = false, public readonly bool $isNotFound = false)
    {
        parent::__construct($message, $supplierCode);
    }
}
