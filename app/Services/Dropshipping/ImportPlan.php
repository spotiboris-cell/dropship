<?php

namespace App\Services\Dropshipping;

use App\Models\Category;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Početni katalog u jednom koraku: za svaki red plana napravi kategoriju u webshopu, poveže je s grupama
 * dobavljača i pokrene poseban uvoz sa zadanim brojem proizvoda.
 */
class ImportPlan
{
    /** Svaka potkategorija u svakom skladištu je jedan upit od 50 CJ bodova, pa široka grupa ne smije potrošiti dnevnu kvotu. */
    private const MAX_QUERIES = 100;

    /**
     * Prijedlog koji administrator mijenja prije pokretanja. Grupe se nude samo ako ih dobavljač stvarno ima.
     * "skip" su engleske riječi u nazivu potkategorije za robu s posebnim pravilima u EU.
     */
    private const PRESET = [
        ['name' => 'Moda i modni dodaci', 'wanted' => 45, 'groups' => ["Women's Clothing", "Men's Clothing", 'Bags & Shoes', 'Jewelry & Watches'], 'skip' => 'baby, kids, child'],
        ['name' => 'Dom i organizacija', 'wanted' => 45, 'groups' => ['Home, Garden & Furniture', 'Home Improvement'], 'skip' => 'baby, kids, toy'],
        ['name' => 'Beauty i njega', 'wanted' => 27, 'groups' => ['Health, Beauty & Hair'], 'skip' => 'skin care, makeup, cosmetic, lipstick, eye shadow, mask, essential oil, perfume, tattoo, nail gel, polish, sunscreen, supplement, medical, health care'],
        ['name' => 'Elektronika i dodaci', 'wanted' => 27, 'groups' => ['Consumer Electronics', 'Phones & Accessories', 'Computer & Office'], 'skip' => 'battery, batteries, charger, power bank, adapter, toy'],
        ['name' => 'Sport i fitness', 'wanted' => 27, 'groups' => ['Sports & Outdoors'], 'skip' => 'helmet, protective, climbing, life jacket, kids'],
        ['name' => 'Kućni ljubimci', 'wanted' => 27, 'groups' => ['Pet Supplies'], 'skip' => 'food, treat, medic, flea'],
    ];

    public function __construct(private Importer $importer) {}

    public function preset(Supplier $supplier): array
    {
        $known = collect($this->groups($supplier))->keys()->keyBy(fn (string $group) => Str::lower($group));

        return array_map(fn (array $row) => ['groups' => collect($row['groups'])->map(fn (string $group) => $known[Str::lower($group)] ?? null)->filter()->values()->all()] + $row, self::PRESET);
    }

    /** @return array<string, string> Prva i druga razina kategorija dobavljača */
    public function groups(Supplier $supplier): array
    {
        $groups = [];
        foreach ($supplier->categories()->orderBy('path')->pluck('path') as $path) {
            $parts = explode(' > ', $path);
            for ($i = 1; $i <= min(2, count($parts)); $i++) {
                $group = implode(' > ', array_slice($parts, 0, $i));
                $groups[$group] = $group;
            }
        }

        return $groups;
    }

    /** @return Collection<int, SupplierCategory> */
    public function categories(Supplier $supplier, array $groups, ?string $skip): Collection
    {
        $words = array_filter(array_map(fn (string $word) => Str::lower(trim($word)), explode(',', (string) $skip)));

        return $supplier->categories()->where(fn ($q) => $q->whereNull('rule')->orWhere('rule', '!=', SupplierCategory::FORBIDDEN))->orderBy('path')->get()
            ->filter(fn (SupplierCategory $category) => collect($groups)->contains(fn (string $group) => $category->path === $group || str_starts_with($category->path, "$group > ")))
            // Naziv glavne grupe se ne gleda, jer bi npr. "Health, Beauty & Hair" ispala cijela.
            ->reject(fn (SupplierCategory $category) => Str::contains(Str::lower(Str::after($category->path, ' > ')), $words))->values();
    }

    /**
     * @param  array<int, array{name: string, groups: string[], wanted: int, skip?: ?string}>  $rows
     * @return string[] Nazivi redova u kojima nije ostala nijedna kategorija dobavljača
     */
    public function start(Supplier $supplier, array $rows, array $filters): array
    {
        $filters['countries'] = Importer::countries($supplier);
        $most = max(10, min(25, intdiv(self::MAX_QUERIES, max(1, count($filters['countries'])))));
        $empty = [];
        foreach (array_values($rows) as $position => $row) {
            $categories = $this->categories($supplier, $row['groups'], $row['skip'] ?? null);
            if ($categories->isEmpty()) {
                $empty[] = $row['name'];

                continue;
            }

            DB::transaction(function () use ($categories, $row, $position) {
                $shop = Category::firstOrCreate(['parent_id' => null, 'slug' => Str::slug($row['name'])], ['name' => $row['name'], 'position' => $position + 1]);
                // Veze koje je administrator već upisao ostaju.
                SupplierCategory::whereKey($categories->modelKeys())->whereNull('category_id')->update(['category_id' => $shop->id]);
            });

            $this->importer->start($supplier, ['categories' => $this->spread($categories, min($most, (int) $row['wanted']))->pluck('external_id')->all()] + $filters, (int) $row['wanted']);
        }

        return $empty;
    }

    /** Ravnomjerno raspoređen izbor, da ne prođu samo prve potkategorije po abecedi. */
    private function spread(Collection $categories, int $limit): Collection
    {
        $count = $categories->count();

        return $count <= $limit ? $categories : collect(range(0, $limit - 1))->map(fn (int $i) => $categories[intdiv($i * $count, $limit)]);
    }
}
