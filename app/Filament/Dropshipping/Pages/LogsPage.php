<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\SupplierSyncLog;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class LogsPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;

    protected static ?string $slug = 'agent/logovi';

    protected static ?string $title = 'Logovi i izvještaji';

    protected static ?int $navigationSort = 11;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scroll-text';

    protected string $view = 'filament.dropshipping.tabela';

    #[Url]
    public string $prikaz = 'dogadaji';

    protected function getViewData(): array
    {
        $week = SupplierSyncLog::where('created_at', '>', now()->subDays(7))->toBase()->selectRaw('type, level, COUNT(*) AS total')->groupBy('type', 'level')->get();

        return ['top' => 'filament.dropshipping.logovi', 'week' => $week->groupBy('type')->map(fn ($rows) => ['total' => (int) $rows->sum('total'), 'errors' => (int) $rows->where('level', 'error')->sum('total')])];
    }

    public function show(string $view): void
    {
        $this->prikaz = $view === 'administratori' ? 'administratori' : 'dogadaji';
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        $period = Filter::make('date')->schema([DatePicker::make('from')->label('Od'), DatePicker::make('to')->label('Do')])
            ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '>=', $day))->when($data['to'] ?? null, fn ($q, $day) => $q->whereDate('created_at', '<=', $day)));
        $table->defaultSort('id', 'desc');

        if ($this->prikaz === 'administratori') {
            return $table->query(fn () => AuditLog::query()->with('user'))
                ->columns([
                    TextColumn::make('created_at')->label('Kada')->dateTime('d. m. Y. H:i')->sortable(),
                    TextColumn::make('user.name')->label('Tko')->placeholder('Agent'),
                    TextColumn::make('action')->label('Što')->weight('medium')->searchable(),
                    TextColumn::make('subject')->label('Na čemu')->placeholder('—')->wrap()->searchable(),
                    TextColumn::make('info')->label('Detalji')->state(fn (AuditLog $record) => $record->details ? json_encode($record->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null)->limit(120)->wrap()->placeholder('—'),
                ])
                ->filters([$period])->emptyStateHeading('Nema zapisa');
        }

        return $table->query(fn () => SupplierSyncLog::query()->with('supplier'))
            ->columns([
                TextColumn::make('created_at')->label('Kada')->dateTime('d. m. Y. H:i')->sortable(),
                TextColumn::make('level')->label('Vrsta')->badge()->formatStateUsing(fn ($state) => SupplierSyncLog::LEVELS[$state] ?? $state)->color(fn ($state) => ['error' => 'danger', 'warning' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('type')->label('Područje')->formatStateUsing(fn ($state) => SupplierSyncLog::TYPES[$state] ?? $state),
                TextColumn::make('message')->label('Događaj')->wrap()->searchable()->extraAttributes(['style' => 'min-width:18rem;overflow-wrap:anywhere']),
                TextColumn::make('supplier.name')->label('Dobavljač')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('level')->label('Vrsta')->options(SupplierSyncLog::LEVELS), SelectFilter::make('type')->label('Područje')->options(SupplierSyncLog::TYPES), $period])
            ->emptyStateHeading('Nema događaja')->emptyStateDescription('Zapisi se čuvaju '.config('dropshipping.keep_logs').' dana.');
    }
}
