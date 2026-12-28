<?php

namespace App\Filament\Dropshipping\Concerns;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Pages\Dashboard;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Suppliers\SupplierException;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Zajedničko za sve ekrane agenta: vidi ih samo administrator, i tek kad je baza nadograđena. */
trait AgentPage
{
    use AdminOnly;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return 'Dropshipping Agent';
    }

    /** Prije svega ostalog, jer ekrani čitaju tablice već pri otvaranju. */
    public function bootAgentPage(): void
    {
        if (! Module::isReady()) {
            Notification::make()->warning()->title('Prvo klikni „Završi nadogradnju“ na nadzornoj ploči.')->send();
            abort(redirect(Dashboard::getUrl()));
        }
    }

    /** Greška dobavljača ili pravila je poruka administratoru, a ne stranica s greškom. */
    protected function attempt(callable $action, ?string $success = null): bool
    {
        try {
            $action();
        } catch (SupplierException|ValidationException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();

            return false;
        }

        if ($success) {
            Notification::make()->success()->title($success)->send();
        }

        return true;
    }
}
