<?php

namespace App\Services\Dropshipping\Suppliers;

use App\Models\Dropshipping\Supplier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * CJdropshipping API 2.0, https://developers.cjdropshipping.com/en/api/api2/
 * Bodovi po zahtjevu: https://developers.cjdropshipping.com/en/api/api2/standard/points.html
 */
class CjAdapter implements SupplierAdapter
{
    private const OK = 200;

    private const BAD_KEY = 1600005;

    private const BAD_TOKEN = [1600001, 1600002, 1600003];

    /** Privremene greške: sustav zauzet, previše zahtjeva, isteklo čekanje, skladišta nedostupna. */
    private const TEMPORARY = [1600000, 1600200, 1600301, 1608002];

    private const NO_POINTS = [429, 1600201, 16900500];

    private const NOT_FOUND = [1602000, 1602001, 1602002, 1602003];

    /** Narudžba je kod CJ-a napravljena, samo plaćanje iz salda nije prošlo. */
    private const CREATED_UNPAID = [1603001, 1604000, 1604001];

    private Quota $quota;

    private bool $isUrgent = false;

    public function __construct(private Supplier $supplier)
    {
        $this->quota = self::quota();
    }

    public static function make(Supplier $supplier): self
    {
        return new self($supplier);
    }

    public static function quota(): Quota
    {
        return new Quota('cj', max(0.1, config('dropshipping.cj.per_second')), max(1, config('dropshipping.cj.points_per_day')), config('dropshipping.cj.points_reserved'));
    }

    public function urgent(): self
    {
        $copy = clone $this;
        $copy->isUrgent = true;

        return $copy;
    }

    public function hasCredentials(): bool
    {
        return filled($this->key());
    }

    public function connect(): void
    {
        $this->forgetToken();
        $this->token();
        $this->get('/product/globalWarehouseList');
    }

    public function categories(): array
    {
        $list = [];
        foreach ($this->get('/product/getCategory', points: 10) as $first) {
            foreach ($first['categoryFirstList'] ?? [] as $second) {
                foreach ($second['categorySecondList'] ?? [] as $third) {
                    if (filled($third['categoryId'] ?? null)) {
                        $names = array_filter([$first['categoryFirstName'] ?? null, $second['categorySecondName'] ?? null, $third['categoryName'] ?? null]);
                        $list[] = ['id' => (string) $third['categoryId'], 'name' => (string) end($names), 'path' => implode(' > ', $names)];
                    }
                }
            }
        }

        return $list;
    }

    public function warehouses(): array
    {
        return collect($this->get('/product/globalWarehouseList', points: 10))->reject(fn ($row) => $row['disabled'] ?? false)
            ->pluck('countryCode')->filter()->map(fn ($code) => Str::upper($code))->unique()->values()->all();
    }

    /** Bodovi se dopunjuju svake minute. Dok traje uvoz, pola ostaje njemu. */
    public function syncPerMinute(bool $isImporting): int
    {
        $refill = (int) max(1, floor($this->quota->perDay() / 1440 / 10));

        return match (true) {
            $isImporting => (int) ceil($refill / 2),
            $this->quota->left() > $this->quota->perDay() / 2 => max($refill, 40),
            default => $refill,
        };
    }

    public function searchLimit(): int
    {
        return 6000;
    }

    public function search(array $filter, int $page, int $size = 100): array
    {
        $data = $this->get('/product/listV2', array_filter([
            'keyWord' => Str::limit((string) ($filter['keyword'] ?? ''), 200, ''),
            'categoryId' => $filter['category'] ?? null,
            'countryCode' => $filter['country'] ?? null,
            'startSellPrice' => $filter['cost_from'] ?? null,
            'endSellPrice' => $filter['cost_to'] ?? null,
            'startWarehouseInventory' => $filter['min_stock'] ?? null,
            // CJ ne daje broj prodaja, nego u koliko je trgovina proizvod objavljen (1) i oznaku "trending" (productFlag 0).
            'orderBy' => ['popular' => 1, 'trending' => 1, 'newest' => 3][$filter['sort'] ?? ''] ?? null,
            'productFlag' => ($filter['sort'] ?? null) === 'trending' ? 0 : null,
            'features' => 'enable_category',
        ], fn ($value) => filled($value)) + ['page' => $page, 'size' => min(100, $size)], points: 50);

        $items = collect($data['content'] ?? [])->flatMap(fn ($group) => $group['productList'] ?? [])
            ->filter(fn ($row) => filled($row['id'] ?? null))
            ->map(fn ($row) => [
                'id' => (string) $row['id'],
                'sku' => (string) ($row['sku'] ?? $row['spu'] ?? ''),
                'name' => (string) ($row['nameEn'] ?? ''),
                'image' => $row['bigImage'] ?? null,
                'cost' => $this->amount($row['nowPrice'] ?? null) ?? $this->amount($row['sellPrice'] ?? null),
                'stock' => isset($row['warehouseInventoryNum']) ? (int) $row['warehouseInventoryNum'] : null,
                'category' => $row['threeCategoryName'] ?? null,
                'listed' => isset($row['listedNum']) ? (int) $row['listedNum'] : null,
            ])->unique('id')->values()->all();

        return ['items' => $items, 'total' => (int) ($data['totalRecords'] ?? 0), 'pages' => (int) ($data['totalPages'] ?? 0)];
    }

    public function product(string $idOrSku): array
    {
        $value = trim($idOrSku);

        // Adresa stranice proizvoda završava ovako: ...-p-1392053744945991680.html
        if (preg_match('/-p-([A-Za-z0-9\-]+)\.html/', $value, $match)) {
            $value = $match[1];
        }

        $data = $this->get('/product/query', [Str::startsWith(Str::upper($value), 'CJ') ? 'productSku' : 'pid' => $value], points: 10);
        if (blank($data['pid'] ?? null)) {
            throw new SupplierException("CJ nema proizvod $value.", isNotFound: true);
        }

        $images = $data['productImageSet'] ?? null;

        return [
            'id' => (string) $data['pid'],
            'sku' => (string) ($data['productSku'] ?? $data['pid']),
            'name' => trim((string) ($data['productNameEn'] ?? '')),
            'description' => (string) ($data['description'] ?? ''),
            'images' => array_values(array_unique(array_filter([$data['bigImage'] ?? null, ...(is_array($images) ? $images : [])], 'is_string'))),
            'category_id' => filled($data['categoryId'] ?? null) ? (string) $data['categoryId'] : null,
            'category_path' => $data['categoryName'] ?? null,
            // Dokumentacija navodi samo status 3, „odobren za prodaju“.
            'is_on_sale' => ! isset($data['status']) || (string) $data['status'] === '3',
            // CJ u odgovoru nema ocjenu dobavljača.
            'rating' => null,
            'data' => collect($data)->only(['productWeight', 'packingWeight', 'materialNameEn', 'packingNameEn', 'productKeyEn', 'productProEn', 'productProEnSet', 'productType', 'categoryName', 'entryCode', 'supplierName', 'suggestSellPrice', 'listedNum', 'createrTime'])->filter(fn ($value) => filled($value))->all(),
            'variants' => collect($data['variants'] ?? [])->filter(fn ($row) => filled($row['vid'] ?? null) && $this->amount($row['variantSellPrice'] ?? null) !== null)->map(fn ($row) => [
                'id' => (string) $row['vid'],
                'sku' => (string) ($row['variantSku'] ?? $row['vid']),
                'label' => filled($row['variantKey'] ?? null) ? (string) $row['variantKey'] : null,
                'image' => $row['variantImage'] ?? null,
                'weight' => isset($row['variantWeight']) ? (int) round((float) $row['variantWeight']) : null,
                'cost' => $this->amount($row['variantSellPrice']),
                'inventory' => collect($row['inventories'] ?? [])->filter(fn ($stock) => filled($stock['countryCode'] ?? null))->groupBy(fn ($stock) => Str::upper($stock['countryCode']))->map(fn ($rows) => [
                    'total' => (int) $rows->sum('totalInventory'),
                    'verified' => (int) $rows->sum('cjInventory'),
                ])->all(),
            ])->values()->all(),
        ];
    }

    public function shipping(array $lines, string $from, string $to, ?string $postalCode = null): array
    {
        $rows = $this->post('/logistic/freightCalculate', array_filter([
            'startCountryCode' => $from,
            'endCountryCode' => $to,
            'zip' => $postalCode,
        ]) + ['products' => array_map(fn ($line) => ['vid' => $line['variant_id'], 'quantity' => $line['quantity']], $lines)], points: 10);

        return collect($rows)->filter(fn ($row) => filled($row['logisticName'] ?? null) && isset($row['logisticPrice']))->map(function ($row) {
            preg_match_all('/\d+/', (string) ($row['logisticAging'] ?? ''), $days);

            return [
                'method' => (string) $row['logisticName'],
                // Ukupan iznos sadrži i porez i naknadu za carinjenje, kad ih CJ naplaćuje.
                'cost' => (float) max($row['logisticPrice'], $row['totalPostageFee'] ?? 0),
                'days_min' => isset($days[0][0]) ? (int) $days[0][0] : null,
                'days_max' => $days[0] ? (int) end($days[0]) : null,
            ];
        })->values()->all();
    }

    public function createOrder(array $order, array $lines): array
    {
        $body = array_filter([
            'orderNumber' => $order['number'],
            'shippingZip' => $order['postal_code'],
            'shippingCountryCode' => $order['country'],
            'shippingCountry' => $order['country_name'],
            'shippingProvince' => $order['city'],
            'shippingCity' => Str::limit($order['city'], 50, ''),
            'shippingPhone' => Str::limit($order['phone'], 20, ''),
            'shippingCustomerName' => Str::limit($order['name'], 50, ''),
            'shippingAddress' => $order['address'],
            'email' => $order['email'] !== null && strlen($order['email']) <= 50 ? $order['email'] : null,
            'remark' => $order['note'],
            'logisticName' => $order['method'],
            'fromCountryCode' => $order['from'],
            // 1 = kupac plaća uvozni PDV pri preuzimanju, 3 = PDV se plaća unaprijed preko CJ-ovog IOSS broja.
            'iossType' => $order['prepay_tax'] === null ? null : ($order['prepay_tax'] ? 3 : 1),
        ], fn ($value) => filled($value)) + [
            'payType' => $order['pay'] ? 2 : 3,
            'isSandbox' => $order['sandbox'] ? 1 : 0,
            'shopLogisticsType' => 2,
            'products' => array_map(fn ($line) => ['vid' => $line['variant_id'], 'quantity' => $line['quantity'], 'storeLineItemId' => $line['line_id']], $lines),
        ];

        $answer = $this->send('POST', '/shopping/order/createOrderV2', $body, 0);
        $data = is_array($answer['data'] ?? null) ? $answer['data'] : [];
        $code = (int) ($answer['code'] ?? 0);

        // Bez broja narudžbe nema potvrde, ma što poruka govorila.
        if (filled($data['orderId'] ?? null) && ($code === self::OK || in_array($code, self::CREATED_UNPAID, true))) {
            return [
                'id' => (string) $data['orderId'],
                'amount' => $this->amount($data['actualPayment'] ?? null) ?? $this->amount($data['orderAmount'] ?? null),
                'is_paid' => $code === self::OK && $order['pay'],
                'message' => $code === self::OK ? null : (string) ($answer['message'] ?? ''),
            ];
        }

        if ($code === self::OK) {
            throw new SupplierException('CJ je odgovorio bez broja narudžbe.', isRetryable: true);
        }

        $reasons = collect($data['interceptOrderReasons'] ?? [])->map(fn ($reason) => is_array($reason) ? implode(' ', array_filter($reason, 'is_scalar')) : $reason)->implode(' ');
        // 1603001 bez broja znači da je narudžba možda napravljena. Ponovljeni zahtjev s istim brojem vraća postojeću.
        throw new SupplierException(trim("CJ nije prihvatio narudžbu ($code): ".($answer['message'] ?? '')." $reasons"), $code, isRetryable: in_array($code, [...self::TEMPORARY, 1603001], true));
    }

    public function order(string $supplierOrderId): array
    {
        $data = $this->get('/shopping/order/getOrderDetail', ['orderId' => $supplierOrderId]);
        $status = Str::upper((string) ($data['orderStatus'] ?? ''));

        return [
            'status' => $status,
            'state' => match ($status) {
                'CREATED', 'IN_CART', 'UNPAID' => 'kreirana',
                'UNSHIPPED', 'PENDING', 'PROCESSING' => 'u_obradi',
                'SHIPPED' => 'poslana',
                'DELIVERED' => 'isporucena',
                'CANCELLED', 'TRASH' => 'otkazana',
                default => null,
            },
            'amount' => $this->amount($data['orderAmount'] ?? null),
            'method' => $data['logisticName'] ?? null,
            'tracking_number' => filled($data['trackNumber'] ?? null) ? (string) $data['trackNumber'] : null,
            'tracking_url' => $this->httpsUrl($data['trackingUrl'] ?? null),
        ];
    }

    public function tracking(string $number): ?array
    {
        $row = collect($this->get('/logistic/trackInfo', ['trackNumber' => $number], points: 10))->first();

        return $row ? [
            'status' => $row['trackingStatus'] ?? null,
            'is_delivered' => Str::contains((string) ($row['trackingStatus'] ?? ''), 'delivered', true) && ! Str::contains((string) $row['trackingStatus'], ['undelivered', 'not delivered'], true),
            'carrier' => $row['lastMileCarrier'] ?? $row['logisticName'] ?? null,
        ] : null;
    }

    public function readWebhook(Request $request): ?array
    {
        $secret = $this->supplier->secret('open_id');
        $sign = (string) $request->header('sign');

        if (blank($secret) || $sign === '' || ! hash_equals(base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true)), $sign)) {
            return null;
        }

        $params = (array) $request->json('params', []);

        return match (Str::upper((string) $request->json('type'))) {
            'PRODUCT' => ['products' => array_filter([(string) ($params['pid'] ?? '')])],
            'VARIANT' => ['variants' => array_filter([(string) ($params['vid'] ?? '')])],
            'STOCK' => ['variants' => array_map('strval', array_keys($params))],
            'ORDER' => ['orders' => array_filter([(string) ($params['cjOrderId'] ?? '')])],
            'LOGISTIC' => ['orders' => array_filter([(string) ($params['orderId'] ?? '')])],
            default => [],
        };
    }

    public function registerWebhook(string $url): void
    {
        $topic = ['type' => 'ENABLE', 'callbackUrls' => [$url]];
        $this->post('/webhook/set', ['product' => $topic, 'stock' => $topic, 'order' => $topic, 'logistics' => $topic]);
    }

    public function subscribe(array $productIds): void
    {
        $this->post('/webhook/product/subscribe', ['productIds' => array_values($productIds)], points: 10);
    }

    private function key(): ?string
    {
        return config('dropshipping.cj.key') ?: $this->supplier->secret('api_key');
    }

    /** Token vrijedi 180 dana, a CJ dozvoljava samo jedan zahtjev za token u sekundi. */
    private function token(): string
    {
        $token = $this->supplier->secret('access_token');
        $expires = $this->supplier->secret('expires_at');

        if ($token && $this->supplier->secret('for_key') === $this->fingerprint() && $expires && Carbon::parse($expires)->subDay()->isFuture()) {
            return $token;
        }

        if (! $this->hasCredentials()) {
            throw new SupplierException('CJ API ključ nije upisan.');
        }

        return Cache::lock('cj-token', 30)->block(20, function () {
            $this->quota->spend(0, true);
            $answer = $this->attempt(fn () => $this->http()->post($this->url('/authentication/getAccessToken'), ['apiKey' => $this->key()]));
            if ((int) $answer['code'] === self::BAD_KEY) {
                throw new SupplierException('CJ ne prihvaća ovaj API ključ. Provjeri je li kopiran cijeli.', self::BAD_KEY);
            }
            $data = $this->unwrap($answer);

            if (blank($data['accessToken'] ?? null)) {
                throw new SupplierException('CJ nije vratio token.', isRetryable: true);
            }

            $this->supplier->saveSecrets([
                'access_token' => (string) $data['accessToken'],
                'open_id' => isset($data['openId']) ? (string) $data['openId'] : null,
                'expires_at' => (string) ($data['accessTokenExpiryDate'] ?? now()->addDays(30)->toIso8601String()),
                'for_key' => $this->fingerprint(),
            ]);

            return (string) $data['accessToken'];
        });
    }

    /** Token pripada jednom ključu, pa se nakon zamjene ključa traži novi. */
    private function fingerprint(): string
    {
        return hash('sha256', (string) $this->key());
    }

    private function forgetToken(): void
    {
        $this->supplier->saveSecrets(['for_key' => '']);
    }

    private function get(string $path, array $query = [], int $points = 0): array
    {
        return $this->unwrap($this->send('GET', $path, $query, $points));
    }

    private function post(string $path, array $body, int $points = 0): array
    {
        return $this->unwrap($this->send('POST', $path, $body, $points));
    }

    private function send(string $method, string $path, array $data, int $points): array
    {
        $request = function () use ($method, $path, $data, $points) {
            $token = $this->token();
            $this->quota->spend($points, $this->isUrgent);
            $http = $this->http()->withHeaders(['CJ-Access-Token' => $token]);

            return $this->attempt(fn () => $method === 'GET' ? $http->get($this->url($path), $data) : $http->post($this->url($path), $data));
        };

        $answer = $request();
        if (in_array((int) ($answer['code'] ?? 0), self::BAD_TOKEN, true)) {
            $this->forgetToken();
            $answer = $request();
        }

        if (in_array((int) ($answer['code'] ?? 0), self::NO_POINTS, true)) {
            $this->quota->drain();

            throw new QuotaException(3600);
        }

        return $answer;
    }

    /** Odgovor bez ispravnog JSON-a je privremena greška: narudžba je možda stigla, pa je ponavljanje s istim brojem sigurno. */
    private function attempt(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new SupplierException('CJ se ne javlja.', isRetryable: true);
        }

        $answer = $response->json();
        if (! is_array($answer) || ! isset($answer['code'])) {
            throw new SupplierException("CJ je vratio neispravan odgovor (HTTP {$response->status()}).", $response->status(), isRetryable: true);
        }

        return $answer;
    }

    private function unwrap(array $answer): array
    {
        $code = (int) $answer['code'];

        if ($code !== self::OK) {
            throw new SupplierException("CJ greška $code: ".Str::limit((string) ($answer['message'] ?? ''), 300), $code, in_array($code, self::TEMPORARY, true), in_array($code, self::NOT_FOUND, true));
        }

        return is_array($answer['data'] ?? null) ? $answer['data'] : [];
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(10)->timeout(40)->withoutRedirecting();
    }

    private function url(string $path): string
    {
        return rtrim(config('dropshipping.cj.url'), '/').$path;
    }

    /** Cijena je broj, tekst „11.85“ ili raspon „0.97 -- 4.08“. Iz raspona se uzima najviša, da zarada ne bude precijenjena. */
    private function amount(mixed $value): ?float
    {
        if (! is_scalar($value) || ! preg_match_all('/\d+(?:\.\d+)?/', (string) $value, $match)) {
            return null;
        }

        return max(array_map('floatval', $match[0]));
    }

    private function httpsUrl(mixed $url): ?string
    {
        return is_string($url) && Str::startsWith($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? Str::limit($url, 500, '') : null;
    }
}
