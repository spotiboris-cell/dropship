<?php

namespace App\Models\Dropshipping;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierImport extends Model
{
    public const WAITING = 'ceka';

    public const RUNNING = 'u_toku';

    public const DONE = 'zavrsen';

    public const STOPPED = 'zaustavljen';

    public const FAILED = 'greska';

    public const LABELS = [
        self::WAITING => 'Čeka', self::RUNNING => 'U toku', self::DONE => 'Završen', self::STOPPED => 'Zaustavljen', self::FAILED => 'Greška',
    ];

    public const COLORS = [
        self::WAITING => 'gray', self::RUNNING => 'info', self::DONE => 'success', self::STOPPED => 'gray', self::FAILED => 'danger',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['filters' => 'array', 'cursor' => 'array', 'finished_at' => 'datetime', 'is_automatic' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::WAITING, self::RUNNING], true);
    }
}
