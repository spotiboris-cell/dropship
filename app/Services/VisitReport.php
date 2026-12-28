<?php

namespace App\Services;

use App\Models\Visit;
use App\Support\Period;
use App\Support\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Podaci za stranicu Posjete. Ista osoba se broji jednom dnevno. */
class VisitReport
{
    public function __construct(private Period $period) {}

    /** @return array{visitors: int, views: int, depth: float, ordered: int} */
    public function totals(): array
    {
        $visitors = $this->visitors()->count();
        $views = $this->visits()->count();

        return [
            'visitors' => $visitors,
            'views' => $views,
            'depth' => $visitors > 0 ? round($views / $visitors, 1) : 0.0,
            'ordered' => $this->reached('checkout.done'),
        ];
    }

    /** @return array<string, float> */
    public function daily(): array
    {
        return $this->visitors()->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')->groupBy('day')->toBase()->pluck('total', 'day')->map(fn ($v) => (float) $v)->all();
    }

    /** @return Collection<string, int> */
    public function sources(int $limit = 8): Collection
    {
        return $this->visitors()->selectRaw('source, COUNT(*) AS total')->groupBy('source')->orderByDesc('total')->limit($limit)->toBase()->pluck('total', 'source')->map(fn ($v) => (int) $v);
    }

    /** @return Collection<string, int> */
    public function devices(): Collection
    {
        return $this->visitors()->selectRaw('device, COUNT(*) AS total')->groupBy('device')->orderByDesc('total')->toBase()->pluck('total', 'device')->map(fn ($v) => (int) $v);
    }

    /** @return Collection<string, int> */
    public function countries(int $limit = 8): Collection
    {
        return $this->visitors()->selectRaw('COALESCE(country, ?) AS place, COUNT(*) AS total', [Place::UNKNOWN])->groupBy('place')->orderByDesc('total')->limit($limit)->toBase()->pluck('total', 'place')->map(fn ($v) => (int) $v);
    }

    /** @return Collection<string, int> samo gradovi u Bosni i Hercegovini */
    public function cities(int $limit = 8): Collection
    {
        return $this->visitors()->whereNotNull('city')->selectRaw('city, COUNT(*) AS total')->groupBy('city')->orderByDesc('total')->limit($limit)->toBase()->pluck('total', 'city')->map(fn ($v) => (int) $v);
    }

    /** @return Collection<string, int> dokle su posjetioci stigli */
    public function steps(): Collection
    {
        return collect([
            'Došli na stranicu' => $this->visitors()->count(),
            'Pogledali artikal' => $this->reached('product'),
            'Otvorili narudžbu' => $this->reached('checkout'),
            'Naručili' => $this->reached('checkout.done'),
        ]);
    }

    /** @return Collection<int, object{id: int, name: string, views: int, people: int}> */
    public function products(int $limit = 10): Collection
    {
        return $this->period->apply(Visit::query()->join('products', 'products.id', '=', 'visits.product_id'), 'visits.created_at')
            ->selectRaw('products.id, products.name, COUNT(*) AS views, COUNT(DISTINCT visits.visitor) AS people')
            ->groupBy('products.id', 'products.name')->orderByDesc('people')->orderByDesc('views')->limit($limit)->toBase()->get();
    }

    private function reached(string $page): int
    {
        return $this->visits()->where('page', $page)->distinct()->count('visitor');
    }

    /** Izvor je upisan samo uz prvu stranicu posjetioca u danu. */
    private function visitors(): Builder
    {
        return $this->visits()->whereNotNull('source');
    }

    private function visits(): Builder
    {
        return $this->period->apply(Visit::query());
    }
}
