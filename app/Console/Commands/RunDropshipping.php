<?php

namespace App\Console\Commands;

use App\Jobs\Dropshipping\SupplierJob;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Scheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Jedini posao koji hosting treba pokretati svake minute (cron). Raspoređuje zadatke i zatim obrađuje red. */
class RunDropshipping extends Command
{
    protected $signature = 'shop:dropshipping {--seconds=50 : Koliko dugo obrađuje red}';

    protected $description = 'Dropshipping Agent: sinkronizacija, uvoz, narudžbe i automatizacije';

    public function handle(Scheduler $scheduler): int
    {
        if (! Module::isReady()) {
            $this->warn('Prvo u administraciji klikni „Završi nadogradnju“.');

            return self::SUCCESS;
        }

        // Prethodna minuta možda još radi. Zaključavanje samo istekne ako server prekine proces.
        $lock = Cache::lock('dropshipping-radnik', 600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            $scheduler->tick();
            $this->callSilently('queue:work', [
                'connection' => 'dropshipping', '--queue' => implode(',', [SupplierJob::URGENT, SupplierJob::SYNC, SupplierJob::BULK]),
                '--stop-when-empty' => true, '--max-time' => (int) $this->option('seconds'), '--memory' => 256, '--sleep' => 1,
            ]);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
