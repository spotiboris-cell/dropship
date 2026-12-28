<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Support\Text;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/** Zajednički izgled grafova: jedna boja, tanke linije, bez legende kad je jedan niz. */
abstract class PeriodChart extends ChartWidget
{
    use ReadsPeriod;

    protected const GRAY = '#8A98A5';

    protected ?string $maxHeight = '300px';

    protected ?string $pollingInterval = null;

    protected bool $isMoney = false;

    protected bool $isHorizontal = false;

    protected bool $hasLegend = false;

    protected function getOptions(): RawJs
    {
        $value = $this->isHorizontal ? 'x' : 'y';
        $label = $this->isHorizontal ? 'y' : 'x';
        $money = $this->isMoney ? 'true' : 'false';
        $currency = Text::currency();
        $axis = $this->isHorizontal ? "'y'" : "'x'";
        $legend = $this->hasLegend ? 'true' : 'false';
        $ticks = $this->isMoney && $this->isHorizontal ? 4 : 6;
        $autoSkip = $this->isHorizontal ? 'false' : 'true';

        return RawJs::make(<<<JS
            {
                maintainAspectRatio: false,
                indexAxis: $axis,
                interaction: { mode: 'index', intersect: false, axis: $axis },
                plugins: {
                    legend: { display: $legend, position: 'bottom' },
                    tooltip: { callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + ($money
                        ? c.parsed.$value.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' $currency'
                        : c.parsed.$value) } },
                },
                scales: {
                    $value: { beginAtZero: true, border: { display: false }, ticks: { precision: 0, maxTicksLimit: $ticks, maxRotation: 0, callback: (v) => v.toLocaleString('de-DE') + ($money ? ' $currency' : '') } },
                    $label: { grid: { display: false }, ticks: { autoSkip: $autoSkip, maxRotation: 0 } },
                },
            }
        JS);
    }

    /** @param iterable<string, float|int> $values */
    protected function bars(string $label, iterable $values): array
    {
        $values = collect($values);

        return [
            'labels' => $values->keys()->all(),
            'datasets' => [['label' => $label, 'data' => $values->values()->all(), 'backgroundColor' => config('shop.admin_color'), 'borderWidth' => 0, 'borderRadius' => 4, 'maxBarThickness' => 24]],
        ];
    }
}
