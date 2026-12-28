#!/bin/sh
# Postavljanje trgovine na hostingu bez SSH-a. Pokreće ga Cron Jobs u cPanelu.
# Rezultat je u fajlu postavljanje.txt. Kad jednom uspije, naredna pokretanja ne rade ništa.
cd "$(dirname "$0")" || exit 1
LOG=postavljanje.txt

grep -q '^GOTOVO' "$LOG" 2>/dev/null && exit 0

# Zadatak se pokreće svake minute, pa čeka ako prethodni još radi.
find . -maxdepth 1 -name .postavljanje -mmin +15 -exec rmdir {} \; 2>/dev/null
mkdir .postavljanje 2>/dev/null || exit 0
trap 'rmdir .postavljanje' EXIT

# Vraća dodatke koji nedostaju, ili ništa kad je sve tu.
nedostaje() {
    "$1" -r '$m = array_filter(["ctype", "curl", "dom", "fileinfo", "intl", "mbstring", "openssl", "pdo_mysql", "session", "tokenizer", "xml", "zip"], fn ($e) => ! extension_loaded($e)); echo implode(", ", $m);' 2>/dev/null
}

{
    date
    # Hosting često ima više verzija PHP-a s različitim dodacima, pa se uzima prva koja ima sve.
    IZABRAN=
    NADJEN=
    for PHP in /usr/local/bin/ea-php85 /usr/bin/ea-php85 /opt/cpanel/ea-php85/root/usr/bin/php /opt/alt/php85/usr/bin/php \
        /usr/local/bin/ea-php84 /usr/bin/ea-php84 /opt/cpanel/ea-php84/root/usr/bin/php /opt/alt/php84/usr/bin/php \
        /usr/local/bin/ea-php83 /usr/bin/ea-php83 /opt/cpanel/ea-php83/root/usr/bin/php /opt/alt/php83/usr/bin/php \
        /usr/local/bin/php /usr/bin/php; do
        [ -x "$PHP" ] || continue
        "$PHP" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80306 ? 0 : 1);' >/dev/null 2>&1 || continue
        NADJEN=1
        FALI=$(nedostaje "$PHP")
        if [ -z "$FALI" ]; then
            IZABRAN=$PHP
            break
        fi
        echo "$PHP: nedostaje $FALI"
    done
    if [ -z "$NADJEN" ]; then
        echo 'GREŠKA: PHP 8.3 ili noviji nije pronađen.'
        exit 1
    fi
    if [ -z "$IZABRAN" ]; then
        echo 'GREŠKA: nijedna verzija PHP-a nema sve potrebne dodatke. U cPanelu otvori Select PHP Version, izaberi 8.4 i na kartici Extensions uključi dodatke koji nedostaju za /opt/alt/php84. Ako toga nema, zamoli podršku hostinga.'
        exit 1
    fi
    echo "PHP: $IZABRAN ($("$IZABRAN" -r 'echo PHP_VERSION;'))"
    "$IZABRAN" artisan shop:install --no-ansi
} > "$LOG" 2>&1
