<?php

namespace App\Filament\Dropshipping\Concerns;

use App\Models\Dropshipping\AuditLog;
use App\Services\Dropshipping\Settings;
use Filament\Notifications\Notification;

/** Obrazac nad postavkama agenta. Stranica određuje polja, a imena polja su ključevi postavki. */
trait SavesSettings
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @return string[] */
    abstract protected function settingKeys(): array;

    /** @param array<string, mixed> $changes postavke koje su se stvarno promijenile */
    protected function settingsSaved(array $changes): void {}

    protected function fillSettings(): void
    {
        $this->form->fill(array_intersect_key(Settings::all(), array_flip($this->settingKeys())));
    }

    public function save(): void
    {
        $new = array_intersect_key($this->form->getState(), array_flip($this->settingKeys()));
        $old = Settings::all();
        $changes = array_filter($new, fn ($value, $key) => $value != $old[$key] || ($value === null) !== ($old[$key] === null), ARRAY_FILTER_USE_BOTH);

        if ($changes !== []) {
            Settings::save($changes);
            AuditLog::write('postavke promijenjene', $this->getTitle(), ['prije' => array_intersect_key($old, $changes), 'poslije' => $changes]);
            $this->settingsSaved($changes);
        }

        Notification::make()->success()->title('Postavke su sačuvane.')->send();
    }
}
