<?php

namespace App\Services\Dropshipping;

use App\Jobs\Dropshipping\ImportProduct;
use App\Jobs\Dropshipping\RunImport;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierImport;
use App\Models\Dropshipping\SupplierProduct;
use App\Models\Dropshipping\SupplierSyncLog;
use App\Services\Dropshipping\Suppliers\Suppliers;
use Illuminate\Support\Facades\Cache;

/**
 * Uvoz radi stranicu po stranicu: pročita jednu, za svaki novi proizvod doda posao u red i zakaže sljedeću.
 * Zato u memoriji nikad nije više od 100 proizvoda, a prekinuti uvoz nastavlja tamo gdje je stao.
 *
 * Filteri: keyword, categories[], countries[], cost_from i cost_to (valuta trgovine), min_stock, sort (ključ iz SORTS), ids[]
 * Kad je izabrano više kategorija ili skladišta, broj proizvoda se ravnomjerno dijeli na njih.
 */
class Importer
{
    public const PAGE = 100;

    public const MAX = 20000;

    public const SORTS = ['popular' => 'Najčešće u drugim trgovinama', 'trending' => 'Trenutno u trendu', 'newest' => 'Najnoviji', 'match' => 'Najbolje odgovara pretrazi'];

    /** @param array<string, mixed> $filters */
    public function start(Supplier $supplier, array $filters, int $wanted, bool $isAutomatic = false): SupplierImport
    {
        $filters = array_filter($filters, fn ($value) => filled($value) && $value !== false);
        $import = SupplierImport::create([
            'supplier_id' => $supplier->id, 'user_id' => auth()->id(), 'is_automatic' => $isAutomatic, 'status' => SupplierImport::WAITING,
            'filters' => $filters, 'cursor' => ['query' => 0, 'page' => 1, 'is_done' => false], 'wanted' => max(1, min(self::MAX, $wanted)),
        ]);
        AuditLog::write('uvoz pokrenut', "Uvoz $import->id", ['filteri' => $filters, 'najviše' => $import->wanted]);
        RunImport::dispatch($import->id);

        return $import;
    }

    public function stop(SupplierImport $import): void
    {
        SupplierImport::whereKey($import->id)->whereIn('status', [SupplierImport::WAITING, SupplierImport::RUNNING])->update(['status' => SupplierImport::STOPPED, 'finished_at' => now()]);
        AuditLog::write('uvoz zaustavljen', "Uvoz $import->id");
    }

    /** Vraća se jednu stranicu unazad, jer su poslovi te stranice možda odbačeni. Već uvezeni se preskaču. */
    public function resume(SupplierImport $import): void
    {
        $import->refresh();
        if ($import->isOpen()) {
            return;
        }

        $cursor = $import->cursor;
        $cursor = ['query' => $cursor['last_query'] ?? 0, 'page' => $cursor['last_page'] ?? 1, 'target' => $cursor['last_target'] ?? null, 'is_done' => false];
        $import->update(['status' => SupplierImport::RUNNING, 'cursor' => $cursor, 'queued' => $import->processed, 'finished_at' => null, 'message' => null]);
        AuditLog::write('uvoz nastavljen', "Uvoz $import->id");
        RunImport::dispatch($import->id);
    }

    /** Prva stranica rezultata za pregled prije uvoza. Ništa se ne upisuje. */
    public function preview(Supplier $supplier, array $filters, int $page = 1, int $size = 20): array
    {
        $api = Suppliers::for($supplier);
        $queries = $this->queries($filters);
        // Pregled pokazuje prvu kombinaciju kategorije i države, a ukupan broj sabira sve, najviše deset.
        $result = $api->search($this->filter($filters, $queries[0]), $page, $size);
        $total = $result['total'];
        foreach ($page === 1 ? array_slice($queries, 1, 9) : [] as $query) {
            $total += $api->search($this->filter($filters, $query), 1, 1)['total'];
        }

        $known = $this->known($supplier->id, array_column($result['items'], 'id'));

        return [
            'items' => array_map(fn (array $item) => $item + ['is_known' => isset($known[$item['id']])], $result['items']),
            'total' => $total, 'pages' => $result['pages'], 'is_partial' => count($queries) > 10,
        ];
    }

    /** Obrađuje jednu stranicu. Vraća false kad više nema što tražiti. */
    public function step(SupplierImport $import): bool
    {
        // Dva radnika ne smiju istovremeno pomjerati isti uvoz.
        return Cache::lock("dropshipping-uvoz-$import->id", 300)->get(function () use ($import) {
            $import->refresh();
            if (! $import->isOpen() || $import->cursor['is_done']) {
                return false;
            }

            $import->update(['status' => SupplierImport::RUNNING]);

            return empty($import->filters['ids']) ? $this->searchPage($import) : $this->listPage($import);
        });
    }

    /** Uvoz je gotov kad je pretraga završena i svaki proizvod iz reda obrađen. */
    public function finish(int $importId): void
    {
        $isFinished = SupplierImport::whereKey($importId)->where('status', SupplierImport::RUNNING)->where('cursor->is_done', true)
            ->whereColumn('processed', '>=', 'queued')->update(['status' => SupplierImport::DONE, 'finished_at' => now()]);

        if ($isFinished) {
            $import = SupplierImport::find($importId);
            SupplierSyncLog::write('uvoz', "Uvoz $import->id je završen: novih $import->imported, preskočeno $import->skipped, neuspjelih $import->failed.", $import->failed ? 'warning' : 'info', $import->supplier_id);
        }
    }

    private function searchPage(SupplierImport $import): bool
    {
        $api = Suppliers::for($import->supplier);
        $queries = $this->queries($import->filters);
        ['query' => $query, 'page' => $page] = $import->cursor;
        $result = $api->search($this->filter($import->filters, $queries[$query]), $page, self::PAGE);

        if ($page === 1) {
            $import->found += $result['total'];
        }

        // Dokle ova pretraga smije puniti red. Ono što jedna kategorija nema prelazi na sljedeće.
        $target = $import->cursor['target'] ?? $import->queued + (int) ceil(($import->wanted - $import->queued) / (count($queries) - $query));
        $this->enqueue($import, array_column($result['items'], 'id'), $target);

        $lastPage = min($result['pages'], intdiv($api->searchLimit(), self::PAGE));
        $next = $page < $lastPage && $result['items'] !== [] && $import->queued < $target ? ['query' => $query, 'page' => $page + 1, 'target' => $target] : ['query' => $query + 1, 'page' => 1];
        $isDone = $import->queued >= $import->wanted || ! isset($queries[$next['query']]);

        return $this->advance($import, $next, $isDone, $target);
    }

    private function listPage(SupplierImport $import): bool
    {
        $ids = $import->filters['ids'];
        $page = $import->cursor['page'];
        $import->found = count($ids);
        $this->enqueue($import, array_map('strval', array_slice($ids, ($page - 1) * self::PAGE, self::PAGE)), $import->wanted);

        return $this->advance($import, ['query' => 0, 'page' => $page + 1], $page * self::PAGE >= count($ids) || $import->queued >= $import->wanted);
    }

    private function advance(SupplierImport $import, array $next, bool $isDone, ?int $target = null): bool
    {
        $import->cursor = $next + ['is_done' => $isDone, 'last_query' => $import->cursor['query'], 'last_page' => $import->cursor['page'], 'last_target' => $target];
        $import->save();
        $this->finish($import->id);

        return ! $isDone;
    }

    /** @param string[] $ids */
    private function enqueue(SupplierImport $import, array $ids, int $target): void
    {
        $known = $this->known($import->supplier_id, $ids);
        $new = array_values(array_filter(array_unique($ids), fn (string $id) => ! isset($known[$id])));
        $import->skipped += count($ids) - count($new);
        $new = array_slice($new, 0, max(0, min($target, $import->wanted) - $import->queued));
        $import->queued += count($new);
        // Broj u redu mora biti upisan prije poslova, inače bi prvi posao pomislio da je uvoz gotov.
        $import->save();

        foreach ($new as $id) {
            ImportProduct::dispatch($import->id, $id);
        }
    }

    /** @return array<string, int> ID-jevi i šifre koje već imamo */
    private function known(int $supplierId, array $ids): array
    {
        $rows = SupplierProduct::where('supplier_id', $supplierId)->where(fn ($q) => $q->whereIn('supplier_product_id', $ids)->orWhereIn('sku', $ids))->get(['supplier_product_id', 'sku']);

        return array_flip([...$rows->pluck('supplier_product_id'), ...$rows->pluck('sku')]);
    }

    /** @return array<int, array{category: ?string, country: ?string}> */
    private function queries(array $filters): array
    {
        $list = [];
        foreach (($filters['categories'] ?? []) ?: [null] as $category) {
            foreach (($filters['countries'] ?? []) ?: [null] as $country) {
                $list[] = ['category' => $category, 'country' => $country];
            }
        }

        return $list;
    }

    private function filter(array $filters, array $query): array
    {
        return $query + [
            'keyword' => $filters['keyword'] ?? null,
            'cost_from' => filled($filters['cost_from'] ?? null) ? ExchangeRate::toUsd((float) $filters['cost_from']) : null,
            'cost_to' => filled($filters['cost_to'] ?? null) ? ExchangeRate::toUsd((float) $filters['cost_to']) : null,
            'min_stock' => $filters['min_stock'] ?? null,
            'sort' => $filters['sort'] ?? null,
        ];
    }
}
