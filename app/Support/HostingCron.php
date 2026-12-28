<?php

namespace App\Support;

class HostingCron
{
    /** PHP za zakazane zadatke u cPanelu: ista verzija na kojoj radi stranica, jer ona sigurno ima potrebne dodatke. */
    public static function php(): string
    {
        return '/usr/local/bin/ea-php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
    }
}
