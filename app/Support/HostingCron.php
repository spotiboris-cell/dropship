<?php

namespace App\Support;

class HostingCron
{
    /** PHP za zakazane zadatke u cPanelu: ista verzija na kojoj radi stranica, jer ona sigurno ima potrebne dodatke. */
    public static function php(): string
    {
        // „Select PHP Version“ u cPanelu koristi zaseban PHP u /opt/alt, sa svojim dodacima.
        return str_starts_with(PHP_BINDIR, '/opt/alt/')
            ? PHP_BINDIR.'/php'
            : '/usr/local/bin/ea-php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
    }
}
