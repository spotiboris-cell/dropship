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

for PHP in /usr/bin/ea-php85 /usr/local/bin/ea-php85 /opt/cpanel/ea-php85/root/usr/bin/php /opt/alt/php85/usr/bin/php \
    /usr/bin/ea-php84 /opt/cpanel/ea-php84/root/usr/bin/php /opt/alt/php84/usr/bin/php /usr/local/bin/php /usr/bin/php; do
    [ -x "$PHP" ] && "$PHP" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80306 ? 0 : 1);' >/dev/null 2>&1 && break
    PHP=
done

{
    date
    if [ -z "$PHP" ]; then
        echo 'GREŠKA: PHP 8.3 ili noviji nije pronađen.'
        exit 1
    fi
    echo "PHP: $PHP"
    "$PHP" -r '$m = array_filter(["ctype", "curl", "dom", "fileinfo", "intl", "mbstring", "openssl", "pdo_mysql", "session", "tokenizer", "xml", "zip"], fn ($e) => ! extension_loaded($e)); if ($m) { echo "GREŠKA: u PHP-u nedostaje: ", implode(", ", $m), "\n"; exit(1); }' || exit 1
    "$PHP" artisan shop:install --no-ansi
} > "$LOG" 2>&1
