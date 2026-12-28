<?php

namespace App\Filament\Dropshipping\Pages;

use App\Filament\Dropshipping\Concerns\AgentPage;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Dropshipping\AuditLog;
use App\Models\Dropshipping\ProductAiOptimization as Draft;
use App\Models\Dropshipping\SupplierProduct;
use App\Services\Dropshipping\AiOptimizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AiPage extends Page implements HasTable
{
    use AgentPage;
    use InteractsWithTable;

    protected static ?string $slug = 'agent/ai';

    protected static ?string $title = 'AI Product Optimizer';

    protected static ?int $navigationSort = 9;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-wand-sparkles';

    protected string $view = 'filament.dropshipping.tabela';

    protected function getViewData(): array
    {
        $month = Draft::where('created_at', '>=', now()->startOfMonth());

        return ['top' => 'filament.dropshipping.ai', 'isConfigured' => AiOptimizer::isConfigured(), 'busy' => Draft::where('status', Draft::WAITING)->count(), 'ready' => Draft::where('status', Draft::READY)->count(),
            'missing' => SupplierProduct::whereNull('name')->where('stock', '>', 0)->count(), 'month' => (clone $month)->count(), 'tokens' => (int) (clone $month)->sum('input_tokens') + (int) (clone $month)->sum('output_tokens')];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => SupplierProduct::query()->with(['latestOptimization', 'supplierCategory']))
            ->columns([
                ImageColumn::make('photo')->label('')->state(fn (SupplierProduct $record) => $record->image())->imageSize(44)->extraImgAttributes(['loading' => 'lazy', 'referrerpolicy' => 'no-referrer', 'alt' => '', 'style' => 'border-radius:.5rem;object-fit:cover']),
                TextColumn::make('original_name')->label('Originalni naziv')->limit(70)->wrap()->searchable()->description(fn (SupplierProduct $record) => $record->sku)->extraAttributes(['style' => 'min-width:13rem']),
                TextColumn::make('latestOptimization.name')->label('AI prijedlog')->limit(70)->wrap()->placeholder('Još nije napravljen')->weight('medium')->extraAttributes(['style' => 'min-width:13rem']),
                TextColumn::make('latestOptimization.seo_score')->label('SEO')->badge()->placeholder('—')->color(fn ($state) => $state >= 80 ? 'success' : ($state >= 50 ? 'warning' : 'danger')),
                TextColumn::make('latestOptimization.status')->label('Obrada')->badge()->placeholder('Nije počela')->formatStateUsing(fn ($state) => Draft::LABELS[$state] ?? $state)->color(fn ($state) => Draft::COLORS[$state] ?? 'gray')
                    ->description(fn (SupplierProduct $record) => $record->latestOptimization?->warnings ? 'Upozorenja: '.count($record->latestOptimization->warnings) : $record->latestOptimization?->error),
            ])
            ->filters([
                SelectFilter::make('state')->label('Obrada')->options(['nema' => 'Bez prijedloga'] + Draft::LABELS)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $value === 'nema' ? $q->doesntHave('optimizations') : $q->whereHas('latestOptimization', fn ($q) => $q->where('product_ai_optimizations.status', $value)))),
            ])
            ->recordActions([$this->reviewAction(), $this->generateAction()])
            ->toolbarActions([
                BulkAction::make('generateMany')->label('Generiraj')->icon('lucide-sparkles')->requiresConfirmation()
                    ->modalDescription('Svaki proizvod se naplaćuje na tvom Claude računu. Prijedlozi čekaju tvoj pregled.')
                    ->action(function (Collection $records) {
                        if ($this->isConfigured()) {
                            $records->each(fn (SupplierProduct $record) => CatalogPage::optimize($record));
                            Notification::make()->success()->title("U obradi: {$records->count()}")->send();
                        }
                    })->deselectRecordsAfterCompletion(),
                BulkAction::make('acceptMany')->label('Prihvati bez upozorenja')->icon('lucide-check')->color('gray')->requiresConfirmation()
                    ->modalDescription('Prihvaćaju se samo gotovi prijedlozi kod kojih provjera nije našla podatke kojih nema kod dobavljača.')
                    ->action(function (Collection $records) {
                        $ready = $records->load('latestOptimization.supplierProduct')->pluck('latestOptimization')->filter(fn (?Draft $draft) => $draft?->status === Draft::READY && blank($draft->warnings));
                        $ready->each(fn (Draft $draft) => app(AiOptimizer::class)->accept($draft));
                        AuditLog::write('AI prijedlozi prihvaćeni', "Proizvoda: {$ready->count()}");
                        Notification::make()->success()->title("Prihvaćeno: {$ready->count()} od {$records->count()}")->send();
                    })->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('id', 'desc')->poll(fn () => Draft::where('status', Draft::WAITING)->exists() ? '5s' : null)
            ->emptyStateHeading('Nema proizvoda')->emptyStateDescription('Prvo uvezi proizvode dobavljača.');
    }

    private function generateAction(): Action
    {
        return Action::make('generate')->label(fn (SupplierProduct $record) => $record->latestOptimization ? 'Generiraj ponovo' : 'Generiraj')->icon('lucide-sparkles')->color('gray')
            ->disabled(fn (SupplierProduct $record) => $record->latestOptimization?->status === Draft::WAITING)
            ->action(function (SupplierProduct $record) {
                if ($this->isConfigured()) {
                    CatalogPage::optimize($record);
                    Notification::make()->success()->title('Prijedlog se pravi.')->body('Gotov je za minutu ili dvije.')->send();
                }
            });
    }

    /** Pregled prije spremanja: lijevo original, desno prijedlog, a ispod polja koja se mogu doraditi. */
    private function reviewAction(): Action
    {
        return Action::make('review')->label('Pregledaj')->icon('lucide-eye')->slideOver()->modalWidth(Width::FiveExtraLarge)
            ->visible(fn (SupplierProduct $record) => in_array($record->latestOptimization?->status, [Draft::READY, Draft::ACCEPTED, Draft::REJECTED], true))
            ->modalHeading(fn (SupplierProduct $record) => $record->original_name)->modalSubmitActionLabel('Prihvati i spremi')
            ->fillForm(fn (SupplierProduct $record) => $record->latestOptimization->only(['name', 'description', 'seo_title', 'seo_description', 'keywords', 'tags', 'category_id']))
            ->schema(fn (SupplierProduct $record) => [
                View::make('filament.dropshipping.prijedlog')->viewData(['product' => $record, 'draft' => $record->latestOptimization, 'original' => AiOptimizer::plain($record->original_description)]),
                Section::make('Doradi prije spremanja')->collapsible()->collapsed()->columns(2)->schema([
                    TextInput::make('name')->label('Naziv')->required()->maxLength(240)->columnSpanFull(),
                    Textarea::make('description')->label('Opis')->required()->rows(10)->maxLength(8000)->columnSpanFull(),
                    TextInput::make('seo_title')->label('SEO naslov')->maxLength(180),
                    Select::make('category_id')->label('Kategorija')->options(fn () => ProductResource::categoryOptions())->searchable(),
                    Textarea::make('seo_description')->label('Meta opis')->rows(2)->maxLength(180)->columnSpanFull(),
                    TagsInput::make('keywords')->label('Ključne riječi'), TagsInput::make('tags')->label('Oznake'),
                ]),
            ])
            ->extraModalFooterActions(fn (SupplierProduct $record) => $record->latestOptimization?->status === Draft::READY ? [
                Action::make('reject')->label('Odbij')->color('gray')->cancelParentActions()->action(fn () => $record->latestOptimization->update(['status' => Draft::REJECTED])),
            ] : [])
            ->action(function (SupplierProduct $record, array $data) {
                app(AiOptimizer::class)->accept($record->latestOptimization, $data);
                AuditLog::write('AI prijedlog prihvaćen', $record->sku);
                Notification::make()->success()->title('Tekst je spremljen.')->body('Izvorni podaci dobavljača su ostali spremljeni.')->send();
            });
    }

    private function isConfigured(): bool
    {
        if (! AiOptimizer::isConfigured()) {
            Notification::make()->warning()->title('Claude API ključ nije upisan u .env.')->send();
        }

        return AiOptimizer::isConfigured();
    }
}
