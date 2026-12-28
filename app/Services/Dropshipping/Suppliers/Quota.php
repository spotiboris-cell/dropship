<?php

namespace App\Services\Dropshipping\Suppliers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Čuva dva ograničenja dobavljača: zahtjeve u sekundi i dnevne bodove koji se ravnomjerno dopunjuju.
 * Dio bodova je rezervisan za narudžbe, da ih veliki uvoz ne zaustavi.
 */
class Quota
{
    public function __construct(private string $name, private float $perSecond, private int $perDay, private int $reserved) {}

    public function spend(int $points, bool $isUrgent = false): void
    {
        $wait = Cache::lock("kvota-$this->name-zakljucaj", 10)->block(15, function () use ($points, $isUrgent) {
            $now = microtime(true);
            $state = $this->state($now);

            // Bodovi koji nisu dovoljni ne troše ni mjesto u redu zahtjeva.
            $missing = $points === 0 ? 0 : $points + ($isUrgent ? 0 : $this->reserved) - $state['points'];
            if ($missing > 0) {
                throw new QuotaException((int) max(60, ceil($missing / $this->perDay * 86400)));
            }

            $start = max($now, $state['next']);
            Cache::put("kvota-$this->name", ['points' => $state['points'] - $points, 'at' => $now, 'next' => $start + 1 / $this->perSecond], 172800);

            return $start - $now;
        });

        if ($wait > 0) {
            Sleep::for((int) ceil($wait * 1000))->milliseconds();
        }
    }

    /** Dobavljač javlja da bodova više nema, iako ih po našem računu ima. */
    public function drain(): void
    {
        Cache::put("kvota-$this->name", ['points' => 0, 'at' => microtime(true), 'next' => 0], 172800);
    }

    public function left(): int
    {
        return (int) $this->state(microtime(true))['points'];
    }

    public function perDay(): int
    {
        return $this->perDay;
    }

    /** @return array{points: float, next: float} */
    private function state(float $now): array
    {
        $saved = Cache::get("kvota-$this->name") ?? ['points' => $this->perDay, 'at' => $now, 'next' => 0];
        $refill = max(0, $now - $saved['at']) / 86400 * $this->perDay;

        return ['points' => min($this->perDay, $saved['points'] + $refill), 'next' => (float) $saved['next']];
    }
}
