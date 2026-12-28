<?php

namespace App\Services\Dropshipping;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Između kopiranja novih datoteka i klika na „Završi nadogradnju“ tablica agenta još nema, a trgovina mora raditi. */
class Module
{
    private const CACHE = 'dropshipping-spreman';

    private static ?bool $isReady = null;

    public static function isReady(): bool
    {
        if (self::$isReady) {
            return true;
        }

        try {
            // Pamti se samo potvrdan odgovor, pa se nakon nadogradnje ništa ne mora brisati.
            if (Cache::get(self::CACHE) || Schema::hasTable('dropshipping_audit_logs')) {
                Cache::add(self::CACHE, true, 86400);

                return self::$isReady = true;
            }
        } catch (Throwable) {
            // Bez baze ili keša agent jednostavno nije spreman.
        }

        return false;
    }

    /** Nakon vraćanja migracije. */
    public static function forget(): void
    {
        self::$isReady = null;
        Cache::forget(self::CACHE);
    }
}
