<?php

namespace App\Filament\Widgets;

use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/** Dugme koje poslije ubacivanja novih fajlova dopuni bazu, jer na hostingu nema komandne linije. */
class PendingUpdate extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.pending-update';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isAdmin() && self::isPending();
    }

    public function finish(): void
    {
        abort_unless((bool) auth()->user()?->isAdmin(), 403);

        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->persistent()->title('Nadogradnja nije uspjela')->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Nadogradnja je završena')->send();
        $this->redirect(filament()->getUrl());
    }

    private static function isPending(): bool
    {
        $migrator = app('migrator');
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);

        return array_diff(array_keys($files), $migrator->getRepository()->getRan()) !== [];
    }
}
