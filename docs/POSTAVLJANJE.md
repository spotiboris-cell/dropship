# Kako postaviti pikni.com.hr na hosting

Upute su za hosting s cPanelom. Računaj da ti trebaju: domena pikni.com.hr spojena na hosting, PHP 8.3 ili noviji i jedna MySQL ili MariaDB baza.

**Važno:** otvori cPanel hostinga na kojem je pikni.com.hr, a ne onaj na kojem je Baterishop. Ako u `public_html` već postoji druga stranica, stani i javi. Paket donosi svoju datoteku `.htaccess` i zamijenio bi postojeću.

## 1. Pripremi hosting

1. Provjeri da je domena pikni.com.hr tvoja i spojena na ovaj hosting.
2. U cPanelu otvori **SSL/TLS Status** i pokreni **AutoSSL** za pikni.com.hr i www.pikni.com.hr. Pričekaj zelenu bravu.
3. Otvori **MultiPHP Manager** i za pikni.com.hr izaberi **inherit**. Zatim otvori **Select PHP Version**, izaberi 8.4 i na kartici **Extensions** uključi `dom`, `fileinfo`, `intl`, `mbstring` i `zip`. Ako tog izbornika nema, u MultiPHP Manageru izaberi PHP 8.4, a podršku hostinga pitaj je li uključen dodatak intl.
4. Otvori **MySQL Database Wizard**. Napravi bazu i korisnika, pa uključi **ALL PRIVILEGES**. Zapiši puni naziv baze, korisnika i lozinku.

## 2. Prebaci datoteke

1. Otvori **File Manager**, pa mapu `public_html`.
2. Gore desno otvori **Settings** i uključi **Show Hidden Files (dotfiles)**.
3. Klikni **Upload** i pošalji `pikni-trgovina.zip`.
4. Desni klik na datoteku, pa **Extract** u `/public_html`. Trebaš dobiti mapu `trgovina` i datoteku `.htaccess`.
5. Obriši `pikni-trgovina.zip` s hostinga.

## 3. Upiši podatke

U mapi `trgovina` desni klik na `.env`, pa **Edit**. Upiši iza znaka `=`, bez razmaka. Ako lozinka ima posebne znakove, stavi je u navodnike.

| Red | Što upisati |
|---|---|
| `DB_DATABASE` | puni naziv baze |
| `DB_USERNAME` | puni naziv korisnika baze |
| `DB_PASSWORD` | lozinka baze |
| `ADMIN_EMAIL` | tvoj e-mail za prijavu |
| `ADMIN_PASSWORD` | nova lozinka, najmanje 12 znakova |
| `TEST_PASSWORD` | bilo koja lozinka; dok stoji, trgovina je zaključana za kupce i Google |

Klikni **Save Changes**. Ove lozinke ne šalji u chat.

## 4. Pokreni postavljanje

1. U cPanelu otvori **Cron Jobs** i izaberi **Once Per Minute**.
2. U polje **Command** upiši naredbu, a `KORISNIK` zamijeni svojim korisničkim imenom u cPanelu:
   `sh /home/KORISNIK/public_html/trgovina/postavi.sh`
3. Pričekaj dvije minute i u mapi `trgovina` otvori `postavljanje.txt`. Na kraju treba pisati **GOTOVO**. Ako piše GREŠKA, kopiraj mi tu poruku.
   Ako red `PHP:` počinje s `/opt/alt/`, u MultiPHP Manageru ostavi **inherit**. Ako u njemu piše npr. `ea-php84`, ondje izaberi tu istu verziju (PHP 8.4).
4. Obriši taj cron zadatak, a u `.env` obriši lozinku iza `ADMIN_PASSWORD=`.

Red `APP_KEY` u `.env` od sada više ne mijenjaj, jer su njime zaključani spremljeni ključevi.

## 5. Prva prijava

1. Otvori https://pikni.com.hr. Kad te pita za lozinku, upiši onu iz `TEST_PASSWORD`.
2. Otvori https://pikni.com.hr/admin i prijavi se.
3. U **Postavkama trgovine** upiši podatke tvrtke, telefon, e-mail i dostavu.
4. Za Dropshipping Agent dodaj **novi** cron zadatak jednom u minuti. Točnu naredbu pokazuje ekran agenta.
5. Na ekranu **Dobavljači** upiši CJ ključ.

## Prije otvaranja za kupce

- U `.env` upiši podatke za slanje e-maila (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`). Bez toga kupac ne dobiva potvrdu.
- Podesi plaćanje, pregledaj pravne stranice s pravnikom i PDV s knjigovođom.
- Tek tada obriši lozinku iza `TEST_PASSWORD=`.
