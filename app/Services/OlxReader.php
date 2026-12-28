<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Shop;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Čita javne stranice OLX trgovine. Ništa ne mijenja i ne prijavljuje se na OLX. */
class OlxReader
{
    /** Adrese s kojih se smiju preuzeti fotografije. */
    private const IMAGE_HOSTS = ['cloudfront.net', 'pik.ba', 'olx.ba'];

    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    /** @return array<int, array{olx_id: int, title: string, url: string, price: ?float, old_price: ?float}> oglasi s jedne stranice, po broju oglasa */
    public function page(int $number): array
    {
        $shop = Shop::olxAddress() ?? throw new RuntimeException('adresa OLX trgovine nije upisana u Postavke trgovine.');
        $xpath = $this->parse($this->get($shop."?page=$number")->body());
        $class = fn (string $name) => "contains(concat(' ', normalize-space(@class), ' '), ' $name ')";
        $ads = [];

        foreach ($xpath->query("//article[{$class('listing-card')}]") as $card) {
            $link = $xpath->query(".//a[{$class('listing-card__title-link')}]", $card)->item(0);
            if (! $link instanceof DOMElement || ! preg_match('#^/[a-z0-9\-/]+-(\d{5,})$#i', $link->getAttribute('href'), $m)) {
                continue;
            }

            $price = $xpath->query(".//div[{$class('listing-card__price')}]", $card)->item(0);
            $new = $price ? self::amount($xpath->evaluate('string(.//strong)', $price)) : null;
            $old = $price ? self::amount($xpath->evaluate('string(.//del)', $price)) : null;

            $ads[(int) $m[1]] = [
                'olx_id' => (int) $m[1],
                'title' => Str::limit(Str::squish($link->textContent), 250, ''),
                'url' => $link->getAttribute('href'),
                'price' => $new,
                'old_price' => $old !== null && $new !== null && $old > $new ? $old : null,
            ];
        }

        return $ads;
    }

    /** @return array{name: string, description: string, images: string[], category: string, brand: string, price: ?float, is_new: bool} */
    public function ad(string $path): array
    {
        $xpath = $this->parse($this->get("https://olx.ba$path")->body());

        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (($data['@type'] ?? null) !== 'Product' || empty($data['name'])) {
                continue;
            }

            $price = $data['offers']['price'] ?? null;

            return [
                'name' => Str::limit(Str::squish($data['name']), 250, ''),
                'description' => self::ownText((string) ($data['description'] ?? '')),
                'images' => array_values(array_filter((array) ($data['image'] ?? []), self::isImageAddress(...))),
                'category' => (string) ($data['category'] ?? ''),
                'brand' => Str::limit(Str::squish((string) (is_array($data['brand'] ?? null) ? $data['brand']['name'] ?? '' : $data['brand'] ?? '')), 100, ''),
                'price' => is_numeric($price) && $price > 0 ? (float) $price : null,
                'is_new' => ! Str::contains($data['offers']['itemCondition'] ?? '', ['Used', 'Damaged', 'Refurbished']),
            ];
        }

        throw new RuntimeException('Na stranici oglasa nema podataka o artiklu.');
    }

    /** @return string sadržaj slike */
    public function image(string $url): string
    {
        if (! self::isImageAddress($url)) {
            throw new RuntimeException('Fotografija nije na OLX adresi.');
        }

        $body = $this->get($url)->body();
        if (strlen($body) > self::MAX_IMAGE_BYTES) {
            throw new RuntimeException('Fotografija je prevelika.');
        }

        return $body;
    }

    /**
     * Opis bez dijela koji se na OLX-u ponavlja u svakom oglasu: podaci firme,
     * poštarina i garancija, jer za webshop važe drugi uslovi.
     */
    public static function ownText(string $text): string
    {
        $company = trim((string) Setting::get('company'));
        $text = $company === '' ? $text : preg_split('/'.preg_quote($company, '/').'/iu', $text)[0];
        $text = preg_replace('/[\x{1F000}-\x{1FFFF}\x{2300}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', $text);
        $lines = [];

        foreach (preg_split('/\R/u', $text) as $line) {
            $line = Str::squish($line);
            $isShared = preg_match('/po[sš]tarin|brzom po[sš]tom|garancij|warranty|na lageru|po[sš]alji(te)? nam|veliki izbor|kontaktiraj prodava|\d{3}[ \/\-]\d{3}[ \-]\d{3}|@|https?:|www\./iu', $line);
            if ($line !== '' && ! $isShared) {
                $lines[] = $line;
            }
        }

        return Str::limit(implode("\n", $lines), 5000, '');
    }

    private static function isImageAddress(mixed $url): bool
    {
        $parts = is_string($url) ? parse_url($url) : false;
        $host = Str::lower($parts['host'] ?? '');

        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['port'], $parts['user'])
            && collect(self::IMAGE_HOSTS)->contains(fn (string $allowed) => $host === $allowed || str_ends_with($host, ".$allowed"));
    }

    /** „1.900 KM“ i „2,50 KM“; „Na upit“ nema iznos. */
    private static function amount(string $text): ?float
    {
        if (! preg_match('/([\d.]+(?:,\d+)?)\s*KM/u', $text, $m)) {
            return null;
        }
        $amount = (float) str_replace(',', '.', str_replace('.', '', $m[1]));

        return $amount > 0 ? $amount : null;
    }

    private function get(string $url): Response
    {
        return Http::withUserAgent('Mozilla/5.0 (compatible; ShopSync/1.0)')->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
            ->connectTimeout(10)->timeout(30)->get($url)->throw();
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return new DOMXPath($document);
    }
}
