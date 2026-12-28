<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\SupplierImport;
use App\Services\Dropshipping\Importer;
use Throwable;

/** Jedna stranica uvoza. Poslije nje se u red dodaje sljedeća. */
class RunImport extends SupplierJob
{
    public function __construct(public int $importId)
    {
        $this->toQueue(self::BULK);
    }

    protected function work(): void
    {
        $import = SupplierImport::with('supplier')->find($this->importId);

        if ($import && app(Importer::class)->step($import)) {
            self::dispatch($this->importId);
        }
    }

    protected function giveUp(Throwable $e): void
    {
        $import = SupplierImport::find($this->importId);
        $import?->update(['status' => SupplierImport::FAILED, 'message' => mb_substr($e->getMessage(), 0, 490), 'finished_at' => now()]);
        $this->log('uvoz', "Uvoz $this->importId je stao: {$e->getMessage()}", 'error', $import?->supplier_id);
    }
}
