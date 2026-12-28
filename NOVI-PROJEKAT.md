# Nova trgovina iz osnove

Administracija i pozadina su iste u svim trgovinama. Svaka trgovina ima svoj repozitorij, bazu, podatke i izgled.

## 1. Napravi kopiju s vezom na osnovu

U repozitoriju nove trgovine:

```sh
git remote add osnova https://github.com/spotiboris-cell/webshop-osnova.git
git fetch osnova main
git merge osnova/main --allow-unrelated-histories
```

Ako se `README.md` sukobi, uzmi onaj iz osnove. Historija osnove mora ostati u trgovini (bez „squash“), jer se samo tako kasnije unaprjeđenja prenose jednom komandom.

## 2. Šta se mijenja u novoj trgovini

| Šta | Gdje |
|---|---|
| Naziv trgovine, početak šifre proizvoda | `APP_NAME` i `SKU_PREFIX` u `.env` |
| Firma, adresa, telefon, e-mail, radno vrijeme, dostava, OLX trgovina | administracija, Postavke trgovine; nadzorna ploča podsjeća šta nedostaje |
| Boja administracije (tamnija, jer je tekst na dugmadima bijel), početna zaliha i garancija | `config/shop.php` |
| Boje i izgled trgovine | `resources/css/app.css`, `resources/views` osim mapa `filament` i `mail` |
| Ikone | `public/favicon.svg`, `public/aplikacija` |
| Pravila za uvoz s OLX-a | `config/olx.php` |
| Tekstovi stranica | `database/stranice` prije prvog postavljanja, poslije u administraciji pod Stranice |
| Domena na hostingu | `hosting/public_html.htaccess` |

Prije otvaranja provjeri s vlasnikom:

- Cijena dostave (12 KM), rok dostave (24 do 48 sati), besplatna dostava (preko 150 KM), početna zaliha (5) i garancija (12 mjeseci) su samo početne vrijednosti.
- „Do 13 sati“ za slanje isti dan piše na početnoj i na stranici Dostava.
- Pravne stranice su pisane za prodavca iz Republike Srpske. Za drugo sjedište i drugu vrstu robe tekst treba prilagoditi.

Svaka trgovina dobija svoju bazu, svoj `APP_KEY` i svoje lozinke. Ništa od toga se ne kopira iz druge trgovine.

## 3. Unaprjeđenja administracije

Unaprjeđenje se prvo radi ovdje, u `webshop-osnova`, a zatim prenosi u trgovine:

```sh
git fetch osnova main
git merge osnova/main
```

- Dijelovi koji su isti svuda: `app`, `database/migrations`, `lang`, `routes`, `resources/views/filament`, `resources/views/mail`, `resources/svg`, `public/css/administracija.css` i njihovi testovi. Ako trgovini treba nešto drugačije u njima, dodaj postavku u osnovu umjesto izmjene u trgovini.
- Izmjena baze je uvijek nova migracija. Postojeće se ne mijenjaju, jer su u trgovinama već izvršene.
- Na hosting idu samo promijenjeni fajlovi. Ako ima novih migracija, administrator poslije toga na nadzornoj ploči klikne „Završi nadogradnju“.
- Baterishop je nastao prije osnove i nema zajedničku historiju s njom, pa se u njega izmjene prenose ručno.

## 4. Izgled administracije

- Sav izgled je u `public/css/administracija.css`. Ne prolazi kroz Vite, pa se poslije izmjene na hosting šalje samo taj fajl.
- Ikone su [Lucide](https://lucide.dev), u `resources/svg/lucide`. Fajl `truck.svg` se u kodu zove `lucide-truck`. Nova ikona se dodaje kao novi SVG fajl u istu mapu, bez biblioteke.
- Gotovi dijelovi stranica su u `resources/views/filament/komponente`, a uputstvo je na vrhu svakog fajla: `<x-admin::status>` (tačka i tekst), `<x-admin::bar>` i `<x-admin::bar-item>` (traka stanja), `<x-admin::compare>` (staro i novo), `<x-admin::score>` (rezultat do 100), `<x-admin::progress>`, `<x-admin::skeleton>` i `<x-admin::empty>`.
- Kartice s brojevima su Filamentov `Stat::make(...)->icon('lucide-...')`, a bočni panel je akcija sa `->slideOver()`.
- Straničenje, prikaz na telefonu i dugme Filteri su isti u svim tabelama i podešavaju se u `AdminPanelProvider`.
- Ako postoji `resources/views/filament/dropshipping/status.blade.php`, prikazuje se na vrhu nadzorne ploče.

## Šta osnova ima

- Narudžbe sa statusima, naljepnicama 10x15 cm i A4, e-mail obavještenjima i obavještenjima na telefon
- Proizvodi, kategorije, marke, oznake, zalihe s historijom, akcije, uvoz i izvoz kroz Excel
- Nadzorna ploča s grafovima i statistika posjeta bez kolačića (link na DB-IP na stranici Posjete mora ostati)
- Stranice, baneri, preusmjerenja, korisnici s dvije uloge
- Uvoz oglasa s OLX-a, s prijedlozima novih marki i kategorija; isključen je dok se ne upiše OLX trgovina
- Postavljanje i nadogradnja na hostingu bez SSH-a

## Šta osnova nema

Varijante proizvoda (veličina, boja), kartično plaćanje, više jezika i druge valute.
