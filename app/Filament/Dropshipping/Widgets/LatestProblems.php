<?php

namespace App\Filament\Dropshipping\Widgets;

use App\Filament\Dropshipping\Pages\LogsPage;
use App\Models\Dropshipping\SupplierSyncLog;
use Filament\Widgets\Widget;

/** Zadnje greške i upozorenja, da se problem vidi bez otvaranja dnevnika. */
class LatestProblems extends Widget
{
    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.dropshipping.problemi';

    protected function getViewData(): array
    {
        return ['logs' => SupplierSyncLog::where('level', '!=', 'info')->where('created_at', '>', now()->subDays(7))->latest('id')->limit(6)->get(), 'url' => LogsPage::getUrl()];
    }
}
