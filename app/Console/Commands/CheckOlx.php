<?php

namespace App\Console\Commands;

use App\Services\OlxSync;
use App\Support\Shop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckOlx extends Command
{
    private const IMPORT_SECONDS = 300;

    protected $signature = 'shop:olx';

    protected $description = 'Provjerava OLX trgovinu i nove oglase dodaje u webshop. Pokreće ga Cron Jobs.';

    public function handle(OlxSync $olx): int
    {
        if (! Schema::hasTable('olx_proposals')) {
            $this->error('Prvo klikni „Završi nadogradnju“ na početnoj stranici administracije.');

            return self::FAILURE;
        }

        if (Shop::olxAddress() === null) {
            $this->info('OLX trgovina nije upisana u Postavke trgovine, pa nema šta provjeriti.');

            return self::SUCCESS;
        }

        // Uvoz pokrenut u administraciji nastavlja se i kad je stranica zatvorena.
        $olx->importStep(self::IMPORT_SECONDS);

        if (! OlxSync::state()['auto']) {
            $this->info('Automatsko dodavanje je isključeno u administraciji.');

            return self::SUCCESS;
        }

        try {
            $count = $olx->run();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($count === null
            ? 'Druga provjera već radi.'
            : "Novih oglasa: {$count['found']}. Dodano: {$count['added']}. Već postoji: {$count['linked']}. Nije uspjelo: {$count['failed']}.");

        return self::SUCCESS;
    }
}
