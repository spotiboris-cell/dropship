<?php

namespace App\Filament\Dropshipping\Pages;

use App\Enums\Dropshipping\DropshippingOrderStatus as State;
use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Dropshipping\DropshippingOrder;
use App\Services\Dropshipping\Module;
use App\Services\Dropshipping\Orders;
use App\Services\Dropshipping\Settings;
use App\Services\Payments;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AgentOrders extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;

    protected static ?string $slug = 'agent/narudzbe';

    protected static ?string $title = 'Narudžbe dobavljaču';

    protected static ?string $navigationLabel = 'Narudžbe';

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-truck';

    protected string $view = 'filament.dropshipping.tabela';

    public static function getNavigationBadge(): ?string
    {
        return Module::isReady() ? ((string) DropshippingOrder::whereIn('status', [State::AwaitingApproval, State::Failed])->count() ?: null) : null;
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Čeka odobrenje ili pregled';
    }

    protected function getViewData(): array
    {
        return ['top' => 'filament.dropshipping.sandbox'];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => DropshippingOrder::query()->with(['order', 'supplier', 'supplierOrder']))
            ->columns([
                TextColumn::make('order.number')->label('Narudžba')->badge()->color('gray')->searchable()->url(fn (DropshippingOrder $record) => OrderResource::getUrl('view', ['record' => $record->order])),
                TextColumn::make('created_at')->label('Primljena')->dateTime('d. m. Y. H:i')->sortable(),
                TextColumn::make('order.name')->label('Kupac')->searchable()->description(fn (DropshippingOrder $record) => $record->order->city),
                TextColumn::make('status')->label('Status')->badge()->description(fn (DropshippingOrder $record) => $record->supplierOrder?->is_sandbox ? 'Probna' : null),
                TextColumn::make('problem')->label('Napomena')->wrap()->placeholder('—')->color('danger')->limit(120)->extraAttributes(['style' => 'min-width:12rem']),
                TextColumn::make('supplier.name')->label('Dobavljač')->description(fn (DropshippingOrder $record) => "Skladište $record->ship_from")->toggleable(),
                TextColumn::make('supplierOrder.supplier_order_id')->label('Broj kod dobavljača')->placeholder('—')->copyable()->searchable(),
                TextColumn::make('supplierOrder.tracking_number')->label('Praćenje')->placeholder('—')->copyable()->searchable()->description(fn (DropshippingOrder $record) => $record->supplierOrder?->tracking_status),
                TextColumn::make('revenue')->label('Prodaja')->formatStateUsing(fn ($state) => Text::km($state)),
                TextColumn::make('cost')->label('Trošak')->state(fn (DropshippingOrder $record) => $record->actual_cost ?? $record->expected_cost)->formatStateUsing(fn ($state) => Text::km($state))->description(fn (DropshippingOrder $record) => $record->actual_cost === null ? 'Procjena' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(State::class)->multiple(),
                Filter::make('attention')->label('Treba moju odluku')->query(fn (Builder $query) => $query->whereIn('status', [State::AwaitingApproval, State::Failed, State::Created])),
            ])
            ->recordActions([
                Action::make('approve')->label(fn (DropshippingOrder $record) => $record->status === State::Failed ? 'Pokušaj ponovo' : 'Odobri i pošalji')->icon('lucide-send')
                    ->visible(fn (DropshippingOrder $record) => in_array($record->status, [State::AwaitingApproval, State::Failed], true) && $record->supplierOrder?->supplier_order_id === null)
                    ->requiresConfirmation()
                    ->modalDescription(fn (DropshippingOrder $record) => (Settings::get('sandbox') ? 'Probni način je uključen, pa dobavljač ne šalje robu. ' : 'Narudžba se stvarno šalje dobavljaču '.$record->supplier->name.'. ').'Očekivani trošak je '.Text::km($record->expected_cost).'. Prije slanja se ponovo provjere zaliha i cijena.')
                    ->action(fn (DropshippingOrder $record) => $this->attempt(fn () => app(Orders::class)->approve($record, auth()->id()), 'Narudžba je u redu za slanje.')),
                ActionGroup::make([
                    Action::make('view')->label('Detalji')->icon('lucide-eye')->slideOver()->modalWidth(Width::ExtraLarge)->modalSubmitAction(false)->modalCancelActionLabel('Zatvori')
                        ->modalHeading(fn (DropshippingOrder $record) => "Narudžba {$record->order->number}")->modalContent(fn (DropshippingOrder $record) => view('filament.dropshipping.narudzba', ['part' => $record])),
                    Action::make('paid')->label('Označi kao plaćeno')->icon('lucide-circle-check-big')->visible(fn (DropshippingOrder $record) => $record->order->awaitsPayment())->requiresConfirmation()
                        ->modalDescription(fn (DropshippingOrder $record) => 'Provjeri u banci iznos '.Text::km($record->order->total)." i poziv na broj {$record->order->number}.")
                        ->action(fn (DropshippingOrder $record) => app(Payments::class)->markPaid($record->order, auth()->id())),
                    Action::make('track')->label('Osvježi status')->icon('lucide-refresh-cw')->visible(fn (DropshippingOrder $record) => in_array($record->status, State::open(), true))
                        ->action(fn (DropshippingOrder $record) => $this->attempt(fn () => app(Orders::class)->track($record), 'Status je osvježen.')),
                    Action::make('real')->label('Pošalji stvarnu narudžbu')->icon('lucide-send')->requiresConfirmation()->modalDescription('Ovo je bila probna narudžba. Sada se ista šalje stvarno i dobavljač je naplaćuje.')
                        ->visible(fn (DropshippingOrder $record) => $record->supplierOrder?->is_sandbox && $record->supplierOrder->supplier_order_id && ! Settings::get('sandbox') && ! $record->order->status->releasesStock())
                        ->action(fn (DropshippingOrder $record) => $this->attempt(fn () => app(Orders::class)->sendForReal($record, auth()->id()), 'Narudžba je u redu za slanje.')),
                    Action::make('link')->label('Upiši broj s CJ stranice')->icon('lucide-link')->visible(fn (DropshippingOrder $record) => in_array($record->status, [State::AwaitingApproval, State::Failed], true))
                        ->modalDescription('Koristi ovo kad narudžba kod dobavljača već postoji, da se ne pošalje drugi put.')
                        ->schema([TextInput::make('id')->label('Broj narudžbe kod dobavljača')->required()->maxLength(100)])
                        ->action(fn (DropshippingOrder $record, array $data) => $this->attempt(fn () => app(Orders::class)->link($record, trim($data['id'])), 'Narudžba je povezana.')),
                ]),
            ])
            ->defaultSort('id', 'desc')->poll('30s')
            ->emptyStateIcon('lucide-truck')->emptyStateHeading('Nema narudžbi za dobavljača')->emptyStateDescription('Kad kupac naruči proizvod dobavljača, narudžba se pojavi ovdje.');
    }
}
