<?php

namespace App\Services\Dropshipping\Suppliers;

use App\Models\Dropshipping\Supplier;
use Illuminate\Http\Request;

/**
 * Sve što agent traži od dobavljača. Novi dobavljač je nova klasa upisana u config/dropshipping.php,
 * a uvoz, cijene, sinkronizacija i narudžbe ostaju isti. Iznosi dobavljača su u USD.
 *
 * Proizvod (product): id, sku, name, description, images[], category_id, category_path, is_on_sale, rating, data[],
 *   variants[]: id, sku, label, image, weight (g), cost (USD), inventory [država => ['total' => int, 'verified' => int]]
 * Stavka narudžbe: variant_id, sku, quantity
 */
interface SupplierAdapter
{
    public static function make(Supplier $supplier): self;

    /** Isti dobavljač, ali za narudžbe: smije trošiti i rezervisani dio kvote. */
    public function urgent(): self;

    /** Provjerava pristupne podatke stvarnim zahtjevom. Baca SupplierException kad veza ne radi. */
    public function connect(): void;

    public function hasCredentials(): bool;

    /** @return array<int, array{id: string, name: string, path: string}> */
    public function categories(): array;

    /** @return string[] dvoslovne oznake država u kojima dobavljač ima skladište */
    public function warehouses(): array;

    /** Koliko proizvoda sinkronizacija smije pročitati u ovoj minuti, a da ne potroši kvotu. */
    public function syncPerMinute(bool $isImporting): int;

    /** Najviše rezultata koje dobavljač daje po jednoj pretrazi. */
    public function searchLimit(): int;

    /**
     * @param  array{keyword?: ?string, category?: ?string, country?: ?string, cost_from?: ?float, cost_to?: ?float, min_stock?: ?int, sort?: ?string}  $filter
     * @return array{items: array<int, array{id: string, sku: string, name: string, image: ?string, cost: ?float, stock: ?int, category: ?string}>, total: int, pages: int}
     */
    public function search(array $filter, int $page, int $size = 100): array;

    /** Pretvara ID, šifru ili adresu stranice proizvoda u upit za product(). */
    public function product(string $idOrSku): array;

    /**
     * @param  array<int, array{variant_id: string, quantity: int}>  $lines
     * @return array<int, array{method: string, cost: float, days_min: ?int, days_max: ?int}>
     */
    public function shipping(array $lines, string $from, string $to, ?string $postalCode = null): array;

    /**
     * Mora biti sigurno za ponavljanje: isti broj narudžbe nikad ne pravi drugu narudžbu.
     *
     * prepay_tax: true plaća uvozni PDV unaprijed, false ga ostavlja kupcu, null kad pošiljka ne prolazi carinu.
     *
     * @param  array{number: string, name: string, phone: string, email: ?string, address: string, city: string, postal_code: string, country: string, country_name: string, from: string, method: string, note: ?string, sandbox: bool, pay: bool, amount: float, prepay_tax: ?bool}  $order
     * @param  array<int, array{variant_id: string, sku: string, quantity: int, line_id: string}>  $lines
     * @return array{id: string, amount: ?float, is_paid: bool, message: ?string}
     */
    public function createOrder(array $order, array $lines): array;

    /** @return array{status: string, state: ?string, amount: ?float, method: ?string, tracking_number: ?string, tracking_url: ?string} state: kreirana, u_obradi, poslana, isporucena, otkazana */
    public function order(string $supplierOrderId): array;

    /** @return array{status: ?string, is_delivered: bool, carrier: ?string}|null */
    public function tracking(string $number): ?array;

    /** Provjerava potpis poruke i vraća ID-jeve proizvoda, varijanti i narudžbi koje treba ponovo pročitati. Null kad potpis nije ispravan. */
    public function readWebhook(Request $request): ?array;

    /** Traži od dobavljača da promjene javlja na ovu adresu. */
    public function registerWebhook(string $url): void;

    /** @param string[] $productIds */
    public function subscribe(array $productIds): void;
}
