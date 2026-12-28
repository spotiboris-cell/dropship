<?php

namespace App\Services\Dropshipping\Suppliers;

/** Kvota dobavljača je potrošena. Posao se nastavlja kad se dopuni i ne računa se kao neuspjeh. */
class QuotaException extends SupplierException
{
    public function __construct(public readonly int $waitSeconds)
    {
        parent::__construct('Dnevna kvota dobavljača je privremeno potrošena. Posao se sam nastavlja.', isRetryable: true);
    }
}
