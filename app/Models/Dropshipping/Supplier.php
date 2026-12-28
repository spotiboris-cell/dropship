<?php

namespace App\Models\Dropshipping;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/** Dobavljač. Pristupni podaci su šifrirani ključem APP_KEY i nikad se ne prikazuju. */
class Supplier extends Model
{
    public const CONNECTED = 'povezan';

    public const DISCONNECTED = 'nepovezan';

    public const FAILED = 'greska';

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_approved' => 'boolean', 'checked_at' => 'datetime', 'webhook_at' => 'datetime'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(SupplierCategory::class);
    }

    public function isConnected(): bool
    {
        return $this->status === self::CONNECTED;
    }

    /** Podaci šifrirani ranijim ključem APP_KEY više se ne mogu pročitati, pa ih treba upisati ponovo. */
    public function secret(string $name): ?string
    {
        return $this->secrets()[$name] ?? null;
    }

    /** @param array<string, ?string> $values */
    public function saveSecrets(array $values): void
    {
        $this->update(['credentials' => Crypt::encryptString(json_encode(array_filter($values + $this->secrets(), fn ($value) => $value !== null)))]);
    }

    /** @return array<string, string> */
    private function secrets(): array
    {
        if (blank($this->credentials)) {
            return [];
        }

        try {
            return json_decode(Crypt::decryptString($this->credentials), true) ?: [];
        } catch (DecryptException) {
            return [];
        }
    }
}
