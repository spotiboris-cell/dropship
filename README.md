# Osnova za webshopove

Zajednička administracija i pozadina za sve webshopove, s neutralnim početnim izgledom. Laravel, MySQL/MariaDB, Blade, Tailwind i Filament. Kupovina je bez registracije, plaćanje pouzećem, karticom (Stripe) ili uplatom na račun. Cijene su u eurima, a tekstovi za kupce na hrvatskom.

**Nova trgovina se pravi po uputi u [NOVI-PROJEKAT.md](NOVI-PROJEKAT.md).** Ovaj repozitorij nema proizvode, logotip, podatke firme ni lozinke i takav treba ostati.

## Pokretanje na računaru

Potrebno: PHP 8.3 ili noviji, Composer i MySQL ili MariaDB. Node.js treba samo za izmjenu izgleda.

| Komanda | Šta radi |
|---|---|
| `composer install` | preuzima PHP biblioteke |
| `cp .env.example .env` | pravi lokalne postavke; u `.env` upiši naziv trgovine i podatke baze |
| `php artisan key:generate` | pravi tajni ključ aplikacije |
| `php artisan migrate --seed` | pravi tabele, postavke i stranice |
| `php artisan shop:admin e-mail` | pravi administratora, lozinka se unosi skriveno |
| `php artisan shop:install` | sve gore navedeno odjednom, za hosting bez SSH-a; podatke čita iz `.env` |
| `sh postavi.sh` | na hostingu pronalazi PHP i pokreće `shop:install`; rezultat piše u `postavljanje.txt` |
| `php artisan shop:olx` | samo za trgovine u BiH: nove oglase iz OLX trgovine dodaje u webshop; na hostingu ga dvaput na sat pokreće Cron Jobs |
| `php artisan shop:dropshipping` | rad Dropshipping Agenta: uvoz, sinkronizacija, narudžbe; na hostingu ga svake minute pokreće Cron Jobs |
| `php artisan serve` | pokreće trgovinu na http://localhost:8000 |

Administracija je na `/admin`. Operater vidi narudžbe i proizvode, administrator sve. Proizvodi se dodaju ručno, uvozom iz Excela ili s OLX-a.

## Dropshipping Agent

Uvoz, cijene, zaliha i narudžbe dobavljača (prvi je CJdropshipping). Postavljanje, API veze, migracija, cron i dodavanje novog dobavljača su u [docs/DROPSHIPPING-AGENT.md](docs/DROPSHIPPING-AGENT.md).

## Razvoj

- `npm install && npm run build` pravi CSS i JavaScript. Rezultat (`public/build`) je u repozitoriju, pa hosting ne treba Node.js.
- `php artisan test` pokreće testove nad bazom `webshop_test`.
- `.env`, podaci kupaca i popisi proizvoda ne idu u repozitorij.
