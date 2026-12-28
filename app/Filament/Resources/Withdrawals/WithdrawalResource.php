<?php

namespace App\Filament\Resources\Withdrawals;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Withdrawals\Pages\ManageWithdrawals;
use App\Models\Withdrawal;
use App\Services\WithdrawalMessages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class WithdrawalResource extends Resource
{
    protected static ?string $model = Withdrawal::class;

    protected static ?string $slug = 'raskidi';

    protected static ?string $modelLabel = 'raskid ugovora';

    protected static ?string $pluralModelLabel = 'Raskidi ugovora';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|UnitEnum|null $navigationGroup = 'Prodaja';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-rotate-ccw';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) Withdrawal::whereNull('resolved_at')->count()) ?: null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('name')->label('Kupac'),
            TextEntry::make('email')->label('E-mail')->copyable(),
            TextEntry::make('order_number')->label('Narudžba, kako ju je kupac upisao'),
            TextEntry::make('iban')->label('IBAN za povrat')->placeholder('Nije upisan')->copyable(),
            TextEntry::make('items')->label('Proizvodi')->placeholder('Svi iz narudžbe')->columnSpanFull(),
            TextEntry::make('created_at')->label('Podneseno')->dateTime('d. m. Y. H:i:s'),
            TextEntry::make('confirmed_at')->label('Potvrda poslana kupcu')->placeholder('Nije poslana')->dateTime('d. m. Y. H:i:s'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Podneseno')->dateTime('d. m. Y. H:i')->sortable(),
                TextColumn::make('name')->label('Kupac')->searchable()->description(fn (Withdrawal $record) => $record->email),
                TextColumn::make('order_number')->label('Narudžba')->searchable()->wrap()
                    ->description(fn (Withdrawal $record) => $record->order_id ? null : 'Broj nije prepoznat, provjeri ručno'),
                TextColumn::make('refund')->label('Vratiti novac do')->state(fn (Withdrawal $record) => $record->created_at->addDays(14)->format('d. m. Y.'))
                    ->color(fn (Withdrawal $record) => ! $record->resolved_at && $record->created_at->addDays(14)->isPast() ? 'danger' : null),
                TextColumn::make('state')->label('Stanje')->badge()
                    ->state(fn (Withdrawal $record) => $record->resolved_at ? 'Riješeno' : ($record->confirmed_at ? 'Čeka povrat' : 'Potvrda nije poslana'))
                    ->color(fn (string $state) => ['Riješeno' => 'success', 'Čeka povrat' => 'warning'][$state] ?? 'danger'),
            ])
            ->filters([
                TernaryFilter::make('resolved_at')->label('Riješeno')->nullable()->placeholder('Svi')->trueLabel('Riješeni')->falseLabel('Neriješeni'),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                ActionGroup::make([
                    Action::make('order')->label('Otvori narudžbu')->icon('lucide-shopping-bag')->color('gray')
                        ->visible(fn (Withdrawal $record) => $record->order_id !== null)
                        ->url(fn (Withdrawal $record) => OrderResource::getUrl('view', ['record' => $record->order_id])),
                    Action::make('resolve')->label('Označi kao riješeno')->icon('lucide-check')->color('gray')
                        ->visible(fn (Withdrawal $record) => $record->resolved_at === null)->requiresConfirmation()
                        ->modalDescription('Klikni kad je novac vraćen kupcu. Status narudžbe i zalihu mijenjaš posebno, na narudžbi.')
                        ->action(fn (Withdrawal $record) => $record->update(['resolved_at' => now()])),
                    Action::make('confirm')->label('Pošalji potvrdu ponovno')->icon('lucide-send')->color('gray')
                        ->action(fn (Withdrawal $record) => app(WithdrawalMessages::class)->confirm($record)
                            ? Notification::make()->success()->title("Potvrda je poslana na $record->email")->send()
                            : Notification::make()->danger()->persistent()->title('Potvrda nije poslana')->body('Provjeri postavke e-maila, pa pokušaj ponovno.')->send()),
                    DeleteAction::make()->visible(fn (Withdrawal $record) => $record->resolved_at !== null && auth()->user()->isAdmin()),
                ]),
            ])
            ->emptyStateHeading('Nema raskida')
            ->emptyStateDescription('Izjave kupaca sa stranice Raskid ugovora pojavljuju se ovdje.')
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageWithdrawals::route('/')];
    }
}
