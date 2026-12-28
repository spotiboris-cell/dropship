<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\ProductAiOptimization as Optimization;
use App\Services\Dropshipping\AiOptimizer;
use Throwable;

class OptimizeProduct extends SupplierJob
{
    public function __construct(public int $optimizationId, public bool $isAutomatic = false)
    {
        $this->toQueue(self::BULK);
    }

    protected function work(): void
    {
        $draft = Optimization::with('supplierProduct')->find($this->optimizationId);
        if ($draft?->status !== Optimization::WAITING) {
            return;
        }

        $optimizer = app(AiOptimizer::class);
        $optimizer->run($draft);

        // Ono što je administrator već upisao automatika ne zamjenjuje.
        if ($this->isAutomatic && blank($draft->warnings) && blank($draft->supplierProduct->name)) {
            $optimizer->accept($draft);
        }
    }

    protected function giveUp(Throwable $e): void
    {
        $draft = Optimization::with('supplierProduct')->find($this->optimizationId);
        $draft?->update(['status' => Optimization::FAILED, 'error' => mb_substr($e->getMessage(), 0, 490)]);
        $this->log('ai', "{$draft?->supplierProduct?->sku}: {$e->getMessage()}", 'error', $draft?->supplierProduct?->supplier_id);
    }
}
