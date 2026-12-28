# Dropshipping Agent

Dio administracije koji uvozi proizvode dobavljača, računa prodajne cijene, prati zalihu i šalje plaćene narudžbe. Prvi dobavljač je CJdropshipping. Vidi ga samo administrator, u izborniku „Dropshipping Agent“.

**Stanje provjere (28. 12. 2026.):** adrese i polja su uspoređeni sa službenom CJ dokumentacijom, a CJ-ov poslužitelj je stvarno odgovorio na upite s neispravnim ključem. Uvoz, dostava i narudžbe još nisu provjereni sa stvarnim CJ računom, a Stripe i Claude nisu provjereni sa stvarnim ključevima. Testovi koriste lažne odgovore u istom obliku.

## Postavljanje, korak po korak

1. Prebaci nove datoteke na hosting. Na nadzornoj ploči klikni **Završi nadogradnju**.
2. U cPanelu otvori **Cron Jobs**, izaberi **Once Per Minute** i zalijepi naredbu koju prikazuje ekran agenta: `/usr/local/bin/ea-php84 /putanja/artisan shop:dropshipping >/dev/null 2>&1`. Put do PHP-a prati verziju na kojoj radi stranica, pa naredbu uvijek kopiraj s ekrana. To je jedini zadatak koji agent treba.
3. Na [cjdropshipping.com](https://www.cjdropshipping.com) napravi API ključ. U administraciji otvori **Dobavljači**, klikni **Poveži** i zalijepi ga. Zatim **Preuzmi kategorije**.
4. U **Marže i cijene** provjeri tečaj, PDV, carinu i pravila. PDV i carinu potvrdi s knjigovođom.
5. U **Postavkama trgovine** upiši IBAN i primatelja, ili u `.env` Stripe ključeve. Proizvodi dobavljača ne mogu se platiti pouzećem.
6. U **Uvoz proizvoda** potraži, pregledaj i uvezi nekoliko proizvoda. Upiši naziv, opis i kategoriju ručno ili s AI-jem, pa objavi.
7. Dok je uključen **Probni način**, napravi narudžbu i odobri je u **Narudžbe**. Tek kad prođe, isključi probni način u **Postavkama**.
8. Automatizacije uključuj jednu po jednu. Uvoz, AI, objava i slanje narudžbi su na početku isključeni.

## Postavke u `.env`

| Ključ | Čemu služi |
|---|---|
| `CJ_API_KEY` | Može umjesto upisa u administraciji i ima prednost pred njim |
| `CJ_PER_SECOND`, `CJ_POINTS_PER_DAY` | Ograničenja CJ računa, početno 1 zahtjev u sekundi i 50.000 bodova dnevno |
| `ANTHROPIC_API_KEY` | AI Product Optimizer |
| `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Kartice. U Stripeu dodaj webhook na `https://domena/poruke/stripe` za događaje `checkout.session.completed` i `checkout.session.async_payment_succeeded` |

Ključevi su samo na serveru. CJ ključ i token upisani u administraciji su šifrirani s `APP_KEY`, ne prikazuju se i nisu u dnevniku. Ako se `APP_KEY` promijeni, CJ ključ treba upisati ponovno.

## Kako radi

- **Uvoz** ide stranicu po stranicu u redu poslova, najviše 20.000 proizvoda. Isti proizvod se nikad ne uvozi dvaput, a sličan naziv ili ista fotografija se označe kao mogući duplikat. Jedan proizvod troši 10 CJ bodova, pa 20.000 proizvoda na besplatnom CJ računu traje oko 4 do 5 dana.
- **Izbor najboljih proizvoda:** „Prvo uvezi“ određuje redoslijed. CJ ne daje broj prodaja, pa „Najčešće u drugim trgovinama“ koristi broj objava (`listedNum`), a „Trenutno u trendu“ CJ-ovu oznaku. Uz više kategorija ili skladišta broj proizvoda se ravnomjerno dijeli, pa prva kategorija ne potroši sve.
- **Samo EU skladišta** (ekran Automatizacije, uključeno na početku) vrijedi za svaki uvoz i za prodaju. Proizvod bez zalihe u EU se ne uvozi, a kad EU zaliha nestane, prodaja staje umjesto da roba krene iz Kine. Za proizvode koji otpadnu uvoz traži zamjenu pod istim uvjetima, a ako je nema, pokaže koliko nedostaje.
- **Početni plan** na ekranu za uvoz pokreće poseban uvoz za svaku kategoriju webshopa, sa svojim brojem proizvoda. Usput pravi kategorije i povezuje ih s grupama dobavljača. Prijedlog u planu preskače potkategorije s posebnim EU pravilima, ali filter radi samo po nazivu, pa proizvode ipak treba pregledati.
- **Cijena** = (nabava, dostava, carina i ostalo) + naknada za plaćanje + zarada + PDV, pa zaokruživanje. Marža je udio zarade u cijeni bez PDV-a, a markup dodatak na trošak. Proizvod ispod najmanje zarade ne može se objaviti.
- **Podaci o sigurnosti** (proizvođač, odgovorna osoba u EU, upozorenja) prikazuju se na stranici proizvoda, a proizvod dobavljača se bez njih ne može objaviti. CJ ih u podacima proizvoda ne daje, pa ih treba tražiti i upisati ručno, pojedinačno ili za više označenih proizvoda. Obični proizvodi imaju ista polja, ali se zbog njih ne zaustavljaju.
- **Varijante** su posebni proizvodi povezani na glavni. U trgovini se vidi jedan proizvod s izborom.
- **Sinkronizacija** ne dira ručno promijenjen naziv, opis ni cijenu, osim ako to dozvoliš. CJ promjenu same cijene ne javlja odmah, pa je otkriva redovna provjera.
- **Narudžba** ide dobavljaču tek kad je plaćena i odobrena. Broj zahtjeva je stalan, pa ponovljeno slanje ne pravi drugu narudžbu. Status „kreirana“ nastaje tek kad CJ vrati svoj broj. Neuspjeli pokušaj se ponavlja, a zatim čeka administratora, koji dobiva e-mail.
- **Uvozni PDV:** za robu izvan EU do 150 € narudžba se šalje s CJ-ovim IOSS brojem. Skuplja pošiljka se zaustavlja i čeka tvoju odluku. CJ-ov IOSS trošak može biti dodatan, zato ga provjeri na prvoj probnoj narudžbi i s knjigovođom.
- **AI prijedlog** ne dira original. Tvrdnje kojih nema kod dobavljača (certifikati, jamstvo, vodootpornost i slično) dobivaju upozorenje i ne prihvaćaju se same.
- **Povrat novca** se radi ručno, na Stripeu ili u banci.

## Za programera

| Dio | Mjesto |
|---|---|
| Poslovna pravila | `app/Services/Dropshipping` |
| Dobavljači | `app/Services/Dropshipping/Suppliers` |
| Poslovi u redu | `app/Jobs/Dropshipping`, veza `dropshipping`, redovi `agent-hitno`, `agent-sinkronizacija`, `agent-uvoz` |
| Raspored | `Scheduler::tick()`, poziva ga `shop:dropshipping` svake minute i zatim 50 sekundi obrađuje red |
| Ekrani | `app/Filament/Dropshipping`, `resources/views/filament/dropshipping` |
| Plaćanje | `app/Services/Payments.php` |
| Postavke | `config/dropshipping.php` i `Settings::DEFAULTS` |
| Migracija | `2026_12_28_100001_create_dropshipping_tables.php`: 14 novih tablica i prazni stupci u `products` i `orders` |

**CJ adrese koje koristi:** `authentication/getAccessToken`, `product/getCategory`, `product/globalWarehouseList`, `product/listV2`, `product/query`, `logistic/freightCalculate`, `logistic/trackInfo`, `shopping/order/createOrderV2`, `shopping/order/getOrderDetail`, `webhook/set`, `webhook/product/subscribe`. Dokumentacija: https://developers.cjdropshipping.com/en/api/api2/

**Dolazne poruke:** `/poruke/dobavljac/{ključ}` i `/poruke/stripe`. Prihvaća se samo ispravan potpis, a poruka samo pokreće novo čitanje stanja.

**Novi dobavljač:** napravi klasu koja ispunjava `SupplierAdapter`, dodaj je u `config/dropshipping.php` pod `suppliers` i novom migracijom upiši red u tablicu `suppliers`. Uvoz, cijene, sinkronizacija i narudžbe rade bez izmjene.

**Testovi:** `php artisan test tests/Feature/Dropshipping tests/Feature/PaymentTest.php`. Nikad ne zovu pravi API.

**Kopije podataka** agenta prave se svaki dan u `storage/app/private/agent-kopije` i čuvaju 7 dana. Ne zamjenjuju kopiju cijele baze na hostingu.
