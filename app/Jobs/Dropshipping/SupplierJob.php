<?php

namespace App\Jobs\Dropshipping;

use App\Models\Dropshipping\SupplierSyncLog;
use App\Services\Dropshipping\Suppliers\QuotaException;
use App\Services\Dropshipping\Suppliers\SupplierException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Posao agenta u pozadini. Kad je kvota potrošena, čeka dopunu, a privremenu grešku ponavlja sve rjeđe. */
abstract class SupplierJob implements ShouldQueue
{
    use Queueable;

    /** Narudžbe idu prije sinkronizacije, a sinkronizacija prije uvoza. */
    public const URGENT = 'agent-hitno';

    public const SYNC = 'agent-sinkronizacija';

    public const BULK = 'agent-uvoz';

    private const WAITS = [60, 300, 900];

    /** Čekanje na kvotu ne smije potrošiti pokušaje, pa ih posao broji sam. */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    /** @return int[] */
    public function backoff(): array
    {
        return self::WAITS;
    }

    protected function toQueue(string $queue): void
    {
        $this->onConnection('dropshipping')->onQueue($queue);
    }

    abstract protected function work(): void;

    /** Šta uraditi kad posao konačno ne uspije. */
    protected function giveUp(Throwable $e): void {}

    public function handle(): void
    {
        try {
            $this->work();
        } catch (QuotaException $e) {
            $this->release($e->waitSeconds);
        } catch (SupplierException $e) {
            // Trajnu grešku nema smisla ponavljati.
            if (! $e->isRetryable) {
                $this->giveUp($e);

                return;
            }

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->giveUp($e ?? new SupplierException('Posao je prekinut.'));
    }

    protected function log(string $type, string $message, string $level = 'error', ?int $supplierId = null): void
    {
        SupplierSyncLog::write($type, $message, $level, $supplierId);
    }
}
