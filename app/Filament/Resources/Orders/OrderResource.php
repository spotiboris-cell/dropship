<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\Payments;
use App\Support\Text;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $modelLabel = 'narudžba';

    protected static ?string $pluralModelLabel = 'Narudžbe';

    protected static string|UnitEnum|null $navigationGroup = 'Prodaja';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-shopping-bag';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) Order::where('status', OrderStatus::New)->count()) ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Ime i prezime')->required()->maxLength(120),
            TextInput::make('phone')->label('Telefon')->required()->maxLength(40),
            TextInput::make('address')->label('Ulica i broj')->required()->maxLength(200),
            TextInput::make('postal_code')->label('Poštanski broj')->required()->rule('digits:5'),
            TextInput::make('city')->label('Mjesto')->required()->maxLength(100),
            TextInput::make('email')->label('E-mail')->email()->maxLength(190),
            Textarea::make('admin_note')->label('Interna bilješka (kupac ne vidi)')->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dostava')->columns(2)->schema([
                TextEntry::make('name')->label('Kupac'),
                TextEntry::make('phone')->label('Telefon')->url(fn (Order $record) => 'tel:'.preg_replace('/[^\d+]/', '', $record->phone)),
                TextEntry::make('address')->label('Adresa'),
                TextEntry::make('city')->label('Mjesto')->formatStateUsing(fn (Order $record) => "$record->postal_code $record->city"),
                TextEntry::make('email')->label('E-mail')->placeholder('Nije upisan'),
                TextEntry::make('note')->label('Napomena kupca')->placeholder('Nema'),
                TextEntry::make('admin_note')->label('Interna bilješka')->placeholder('Nema')->columnSpanFull(),
            ]),
            Section::make('Iznos')->columns(2)->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('created_at')->label('Primljena')->dateTime('d. m. Y. H:i'),
                TextEntry::make('subtotal')->label('Proizvodi')->formatStateUsing(fn ($state) => Text::km($state)),
                TextEntry::make('delivery_fee')->label('Dostava')->formatStateUsing(fn ($state) => Text::km($state)),
                TextEntry::make('total')->label(fn (Order $record) => $record->paid_at || $record->awaitsPayment() ? 'Ukupno' : 'Kurir naplaćuje')->weight('bold')->size('lg')->formatStateUsing(fn ($state) => Text::km($state)),
                TextEntry::make('payment')->label('Plaćanje')->state(fn (Order $record) => Payments::LABELS[$record->payment_method] ?? 'Pouzećem')->badge()
                    ->color(fn (Order $record) => $record->paid_at ? 'success' : ($record->awaitsPayment() ? 'warning' : 'gray'))
                    ->formatStateUsing(fn (string $state, Order $record) => $state.($record->paid_at ? ', plaćeno '.$record->paid_at->format('d. m. Y.') : ($record->awaitsPayment() ? ', čeka uplatu' : ''))),
            ]),
            Section::make('Proizvodi')->columnSpanFull()->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('name')->label('Naziv'),
                    TextEntry::make('sku')->label('Šifra'),
                    TextEntry::make('quantity')->label('Količina'),
                    TextEntry::make('total')->label('Iznos')->formatStateUsing(fn ($state) => Text::km($state)),
                ]),
            ]),
            Section::make('Historija')->columnSpanFull()->collapsed()->schema([
                RepeatableEntry::make('history')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('to')->label('Status')->badge(),
                    TextEntry::make('created_at')->label('Kada')->dateTime('d. m. Y. H:i'),
                    TextEntry::make('user.name')->label('Ko')->placeholder('Kupac'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Broj')->badge()->color(fn (Order $record) => $record->status->getColor())->searchable()->sortable(),
                SelectColumn::make('status')->label('Status')->options(OrderStatus::class)->selectablePlaceholder(false)
                    ->updateStateUsing(fn (Order $record, $state) => self::changeStatus($record, $state)->value),
                TextColumn::make('created_at')->label('Primljena')->dateTime('d. m. Y. H:i')->sortable(),
                TextColumn::make('name')->label('Kupac')->searchable()->description(fn (Order $record) => $record->city),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('total')->label('Ukupno')->formatStateUsing(fn ($state) => Text::km($state))->sortable()
                    ->description(fn (Order $record) => $record->paid_at ? 'Plaćeno' : ($record->awaitsPayment() ? 'Čeka uplatu' : null)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(OrderStatus::class)->multiple(),
                Filter::make('date')->schema([
                    DatePicker::make('od')->label('Primljena od'),
                    DatePicker::make('do')->label('Primljena do'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['od'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '>=', $day))
                    ->when($data['do'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '<=', $day)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['od'] ?? null) ? 'Od '.Carbon::parse($data['od'])->format('d. m. Y.') : null,
                        ($data['do'] ?? null) ? 'Do '.Carbon::parse($data['do'])->format('d. m. Y.') : null,
                    ])),
            ])
            ->recordActions([ViewAction::make()->iconButton(), ActionGroup::make([self::paidAction(), self::labelAction(), self::deleteAction()])])
            ->toolbarActions([
                BulkAction::make('labels')->label('Naljepnice')->icon('lucide-printer')
                    ->action(fn (Collection $records, ListOrders $livewire) => $livewire->redirect(self::labelUrl($records->modelKeys()))),
                BulkAction::make('status')->label('Promijeni status')->icon('lucide-refresh-cw')->color('gray')
                    ->schema([self::statusSelect()])
                    ->action(function (Collection $records, array $data) {
                        $records->each(fn (Order $order) => self::changeStatus($order, $data['status'], notify: false));
                        $failed = $records->filter(fn (Order $order) => $order->status !== $data['status'])->pluck('number');
                        $failed->isEmpty()
                            ? Notification::make()->success()->title("Promijenjeno narudžbi: {$records->count()}")->send()
                            : Notification::make()->danger()->persistent()->title('Nije promijenjeno: '.$failed->implode(', '))->body('Na zalihi nema dovoljno proizvoda.')->send();
                    })->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Nema narudžbi')
            ->emptyStateDescription('Nove narudžbe se pojavljuju ovdje čim ih kupci pošalju.')
            ->defaultSort('id', 'desc');
    }

    public static function statusSelect(): Select
    {
        return Select::make('status')->label('Novi status')->options(OrderStatus::class)->required()
            ->helperText('Otkazana i vraćena narudžba vraćaju proizvode na zalihu.');
    }

    /** Vraća status koji narudžba ima poslije pokušaja. */
    public static function changeStatus(Order $order, OrderStatus|string $to, bool $notify = true): OrderStatus
    {
        try {
            app(OrderService::class)->changeStatus($order, $to instanceof OrderStatus ? $to : OrderStatus::from($to), auth()->id());
            $message = Notification::make()->success()->title("Narudžba $order->number: {$order->status->getLabel()}");
        } catch (ValidationException $e) {
            $order->refresh();
            $message = Notification::make()->danger()->title($e->getMessage());
        }

        if ($notify) {
            $message->send();
        }

        return $order->status;
    }

    /** Za uplate na račun, i za kartice kad Stripe javi uplatu kasnije. */
    public static function paidAction(): Action
    {
        return Action::make('paid')->label('Označi kao plaćeno')->icon('lucide-circle-check-big')->color('success')
            ->visible(fn (Order $record) => $record->awaitsPayment() && auth()->user()->isAdmin())
            ->requiresConfirmation()
            ->modalHeading(fn (Order $record) => "Je li uplata za narudžbu $record->number stigla?")
            ->modalDescription(fn (Order $record) => 'Provjeri u banci iznos '.Text::km($record->total).' i poziv na broj '.$record->number.'. Poslije potvrde narudžba s proizvodima dobavljača ide u obradu.')
            ->modalSubmitActionLabel('Uplata je stigla')
            ->action(function (Order $record) {
                app(Payments::class)->markPaid($record, auth()->id());
                Notification::make()->success()->title("Narudžba $record->number je plaćena.")->send();
            });
    }

    public static function labelAction(): Action
    {
        return Action::make('label')->label('Naljepnica')->icon('lucide-printer')->color('gray')
            ->url(fn (Order $record) => self::labelUrl([$record->id]))->openUrlInNewTab();
    }

    public static function deleteAction(): Action
    {
        return Action::make('delete')->label('Obriši')->icon('lucide-trash-2')->color('danger')
            ->visible(fn (Order $record) => auth()->user()->isAdmin() && $record->status->canBeDeleted())
            ->requiresConfirmation()
            ->modalHeading(fn (Order $record) => "Obrisati narudžbu $record->number?")
            ->modalDescription('Briše se trajno, zajedno s podacima kupca. Proizvodi se vraćaju na zalihu ako već nisu vraćeni. Ako je kupac samo odustao, bolje je promijeniti status u Otkazana.')
            ->modalSubmitActionLabel('Obriši')
            ->action(function (Order $record, Component $livewire) {
                try {
                    app(OrderService::class)->delete($record, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title("Narudžba $record->number je obrisana.")->send();

                if ($livewire instanceof ViewOrder) {
                    $livewire->redirect(self::getUrl());
                }
            });
    }

    /** @param int[] $ids */
    private static function labelUrl(array $ids): string
    {
        return route('filament.admin.labels', ['narudzbe' => implode(',', $ids)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
