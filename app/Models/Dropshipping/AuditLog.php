<?php

namespace App\Models\Dropshipping;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ko je u administraciji što uradio. Tajni podaci se ovdje nikad ne upisuju. */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'dropshipping_audit_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function write(string $action, ?string $subject = null, array $details = []): void
    {
        self::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject, 'details' => $details ?: null, 'created_at' => now()]);
    }
}
