<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\SupplierImport;
use App\Services\Dropshipping\Catalog;
use App\Services\Dropshipping\Importer;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Throwable;

class ImportProduct extends SupplierJob
{
    public function __construct(public int $importId, public string $productId)
    {
        $this->toQueue(self::BULK);
    }

    protected function work(): void
    {
        $import = SupplierImport::with('supplier')->find($this->importId);
        if (! $import?->isOpen()) {
            return;
        }

        $result = app(Catalog::class)->import($import->supplier, Suppliers::for($import->supplier), $this->productId, $import->id, Importer::isEuOnly($import->filters));
        if ($result['product'] === null) {
            Importer::reject($import->supplier_id, $this->productId);
            $this->log('uvoz', "Proizvod $this->productId je preskočen jer nema zalihe u EU skladištu.", 'info', $import->supplier_id);
        }
        $this->count($result['is_new'] ? 'imported' : 'skipped');
    }

    protected function giveUp(Throwable $e): void
    {
        $this->log('uvoz', "Proizvod $this->productId nije uvezen: {$e->getMessage()}", 'error', SupplierImport::whereKey($this->importId)->value('supplier_id'));
        $this->count('failed');
    }

    private function count(string $column): void
    {
        SupplierImport::whereKey($this->importId)->incrementEach(['processed' => 1, $column => 1]);
        app(Importer::class)->finish($this->importId);
    }
}
