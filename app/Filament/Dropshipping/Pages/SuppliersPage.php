<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\Supplier;
use App\Models\Dropshipping\SupplierCategory;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\Suppliers\CjAdapter;
use App\Services\Dropshipping\Suppliers\Suppliers;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class SuppliersPage extends Page
{
    use AgentPage;

    protected static ?string $slug = 'agent/dobavljaci';

    protected static ?string $title = 'Dobavljači';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-factory';

    protected string $view = 'filament.dropshipping.dobavljaci';

    protected function getViewData(): array
    {
        return [
            'suppliers' => Supplier::withCount('products', 'categories')->orderBy('id')->get(),
            'quota' => CjAdapter::quota(),
            'hasEnvKey' => filled(config('dropshipping.cj.key')),
            'isHttps' => Str::startsWith((string) config('app.url'), 'https://'),
        ];
    }

    public function connectAction(): Action
    {
        return Action::make('connect')->label(fn (array $arguments) => $this->supplier($arguments)->isConnected() ? 'Promijeni ključ' : 'Poveži')->icon('lucide-key-round')->size('sm')
            ->modalHeading('Poveži CJdropshipping')
            ->modalDescription('Na cjdropshipping.com otvori My CJ, zatim Authorization i API, pa kopiraj API key. Ključ se šifrira na serveru i više se nigdje ne prikazuje.')
            ->modalSubmitActionLabel('Spremi i provjeri vezu')
            ->schema([TextInput::make('key')->label('CJ API ključ')->password()->autocomplete('off')->required()->maxLength(500)])
            ->action(function (array $arguments, array $data) {
                $supplier = $this->supplier($arguments);
                $supplier->saveSecrets(['api_key' => trim($data['key']), 'for_key' => '']);
                AuditLog::write('ključ dobavljača promijenjen', $supplier->name);
                $this->verify($supplier);
            });
    }

    public function checkAction(): Action
    {
        return Action::make('check')->label('Provjeri vezu')->icon('lucide-plug-zap')->color('gray')->size('sm')->action(fn (array $arguments) => $this->verify($this->supplier($arguments)));
    }

    public function loadCategoriesAction(): Action
    {
        return Action::make('loadCategories')->label('Preuzmi kategorije')->icon('lucide-folder-tree')->color('gray')->size('sm')
            ->action(function (array $arguments) {
                $supplier = $this->supplier($arguments);
                $this->attempt(function () use ($supplier) {
                    $rows = array_map(fn (array $row) => ['supplier_id' => $supplier->id, 'external_id' => $row['id'], 'name' => Str::limit($row['name'], 250, ''), 'path' => Str::limit($row['path'], 490, ''), 'created_at' => now(), 'updated_at' => now()], Suppliers::for($supplier)->categories());
                    foreach (array_chunk($rows, 500) as $chunk) {
                        // Povezivanje i pravila koja je administrator već upisao ostaju.
                        SupplierCategory::upsert($chunk, ['supplier_id', 'external_id'], ['name', 'path', 'updated_at']);
                    }
                    Notification::make()->success()->title('Preuzeto kategorija: '.count($rows))->send();
                });
            });
    }

    public function approveAction(): Action
    {
        return Action::make('approve')->label(fn (array $arguments) => $this->supplier($arguments)->is_approved ? 'Ukini odobrenje' : 'Odobri za automatske narudžbe')->icon('lucide-shield-check')->color('gray')->size('sm')->requiresConfirmation()
            ->modalDescription(fn (array $arguments) => $this->supplier($arguments)->is_approved ? 'Nove narudžbe će čekati tvoje odobrenje.' : 'Kad je uključena automatizacija „Obrada narudžbi“, plaćene narudžbe idu ovom dobavljaču bez tvoje potvrde.')
            ->action(function (array $arguments) {
                $supplier = $this->supplier($arguments);
                $supplier->update(['is_approved' => ! $supplier->is_approved]);
                AuditLog::write($supplier->is_approved ? 'dobavljač odobren' : 'odobrenje dobavljača ukinuto', $supplier->name);
            });
    }

    public function activeAction(): Action
    {
        return Action::make('active')->label(fn (array $arguments) => $this->supplier($arguments)->is_active ? 'Zaustavi' : 'Uključi')->icon('lucide-circle-pause')->color('gray')->size('sm')->requiresConfirmation()
            ->modalDescription(fn (array $arguments) => $this->supplier($arguments)->is_active ? 'Sinkronizacija i automatsko slanje se zaustavljaju. Objavljeni proizvodi ostaju u prodaji sa zadnjom poznatom zalihom.' : 'Agent ponovo sinkronizira proizvode ovog dobavljača.')
            ->action(function (array $arguments) {
                $supplier = $this->supplier($arguments);
                $supplier->update(['is_active' => ! $supplier->is_active]);
                AuditLog::write($supplier->is_active ? 'dobavljač uključen' : 'dobavljač zaustavljen', $supplier->name);
            });
    }

    public function webhookAction(): Action
    {
        return Action::make('webhook')->label('Uključi trenutne obavijesti')->icon('lucide-bell')->color('gray')->size('sm')->requiresConfirmation()
            ->modalDescription('CJ će na adresu trgovine odmah javljati promjene zalihe, cijene i narudžbi. Trgovina mora biti dostupna preko https adrese.')
            ->action(function (array $arguments) {
                $supplier = $this->supplier($arguments);
                $this->attempt(function () use ($supplier) {
                    Suppliers::for($supplier)->registerWebhook(route('dropshipping.webhook', $supplier->key));
                    $supplier->update(['webhook_at' => now()]);
                    SupplierProduct::where('supplier_id', $supplier->id)->update(['subscribed_at' => null]);
                    AuditLog::write('trenutne obavijesti uključene', $supplier->name);
                }, 'Trenutne obavijesti su uključene.');
            });
    }

    private function verify(Supplier $supplier): void
    {
        Suppliers::check($supplier)
            ? Notification::make()->success()->title("Veza s dobavljačem $supplier->name radi.")->send()
            : Notification::make()->danger()->persistent()->title('Veza ne radi')->body($supplier->status_message)->send();
    }

    private function supplier(array $arguments): Supplier
    {
        return Supplier::findOrFail($arguments['id'] ?? 0);
    }
}
