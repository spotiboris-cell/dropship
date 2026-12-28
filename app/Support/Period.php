<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Period izabran na nadzornoj ploči. Oba dana su uključena. */
readonly class Period
{
    public const OPTIONS = [
        'danas' => 'Danas',
        '7' => 'Zadnjih 7 dana',
        '30' => 'Zadnjih 30 dana',
        '90' => 'Zadnjih 90 dana',
        'mjesec' => 'Ovaj mjesec',
        'prosli' => 'Prošli mjesec',
        'godina' => 'Ova godina',
        'datumi' => 'Izaberi datume',
    ];

    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'avg', 'sep', 'okt', 'nov', 'dec'];

    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    /** @param array<string, mixed>|null $filters */
    public static function fromFilters(?array $filters): self
    {
        $today = CarbonImmutable::today();

        return match ($filters['period'] ?? '30') {
            'danas' => new self($today, $today),
            '7' => new self($today->subDays(6), $today),
            '90' => new self($today->subDays(89), $today),
            'mjesec' => new self($today->startOfMonth(), $today),
            'prosli' => new self($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()),
            'godina' => new self($today->startOfYear(), $today),
            'datumi' => self::custom($filters['od'] ?? null, $filters['do'] ?? null, $today),
            default => new self($today->subDays(29), $today),
        };
    }

    private static function custom(mixed $from, mixed $to, CarbonImmutable $today): self
    {
        $to = self::date($to) ?? $today;
        $from = self::date($from) ?? $to->subDays(29);

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        // Duži period bi samo usporio stranicu.
        return new self($from->max($to->subYears(5)), $to);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** Jednako dug period neposredno prije ovog. */
    public function previous(): self
    {
        return new self($this->from->subDays($this->days()), $this->from->subDay());
    }

    public function apply(Builder $query, string $column = 'created_at'): Builder
    {
        return $query->where($column, '>=', $this->from)->where($column, '<', $this->to->addDay());
    }

    public function label(): string
    {
        return $this->from->equalTo($this->to)
            ? $this->from->format('d. m. Y.')
            : $this->from->format('d. m. Y.').' do '.$this->to->format('d. m. Y.');
    }

    /**
     * Zbraja dnevne vrijednosti po danima, sedmicama ili mjesecima, da graf ostane čitljiv.
     *
     * @param  array<string, float|int>  $daily  datum (Y-m-d) => vrijednost
     * @return array<string, float> oznaka => vrijednost
     */
    public function group(array $daily): array
    {
        $unit = match (true) {
            $this->days() <= 45 => 'dan',
            $this->days() <= 185 => 'sedmica',
            default => 'mjesec',
        };
        $groups = [];

        for ($i = 0, $day = $this->from; $day <= $this->to; $i++, $day = $day->addDay()) {
            $key = match ($unit) {
                'dan' => $day->format('d. m.'),
                'sedmica' => 'od '.$this->from->addDays(intdiv($i, 7) * 7)->format('d. m.'),
                'mjesec' => self::MONTHS[$day->month - 1].' '.$day->year,
            };
            $groups[$key] = ($groups[$key] ?? 0) + (float) ($daily[$day->toDateString()] ?? 0);
        }

        return $groups;
    }
}
