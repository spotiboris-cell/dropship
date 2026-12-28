<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Settings\SettingResource;
use App\Models\Setting;
use Filament\Widgets\Widget;

/** Podsjeća na podatke bez kojih se trgovina ne smije otvoriti. Nestane kad su svi upisani. */
class MissingSettings extends Widget
{
    protected static ?int $sort = -9;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.missing-settings';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isAdmin() && Setting::missing() !== [];
    }

    protected function getViewData(): array
    {
        return ['missing' => Setting::missing(), 'url' => SettingResource::getUrl()];
    }
}
