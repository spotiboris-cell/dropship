<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\ProductExport;
use App\Support\Shop;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    public function getTabs(): array
    {
        $tab = fn (string $label, ?Closure $filter = null) => Tab::make($label)
            ->badge(fn () => Product::query()->when($filter, $filter)->count())->badgeColor('gray')->modifyQueryUsing($filter);

        return [
            'svi' => $tab('Svi'),
            'aktivni' => $tab('Aktivni', fn (Builder $query) => $query->active()),
            'skriveni' => $tab('Skriveni', fn (Builder $query) => $query->where('status', ProductStatus::Hidden)),
            'bez-zalihe' => $tab('Nema na zalihi', fn (Builder $query) => $query->where('stock', 0)),
            'provjera' => $tab('Za provjeru', fn (Builder $query) => $query->whereNotNull('review_note')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Izvezi u Excel')->icon('lucide-download')->color('gray')->visible(fn () => auth()->user()->isAdmin())
                ->tooltip('Izvozi artikle koje tablica trenutno prikazuje, sa svih stranica')
                ->action(fn (): BinaryFileResponse => $this->export()),
            Action::make('import')->label('Uvezi iz Excela')->icon('lucide-upload')->color('gray')->visible(fn () => ImportProducts::canAccess())
                ->url(ImportProducts::getUrl()),
            CreateAction::make()->label('Dodaj proizvod')->icon('lucide-plus'),
        ];
    }

    private function export(): BinaryFileResponse
    {
        set_time_limit(180);
        $path = tempnam(storage_path('framework/cache'), 'izvoz');
        app(ProductExport::class)->write($path, $this->getFilteredTableQuery());

        return response()->download($path, Str::slug(Shop::name()).'-artikli-'.now()->format('Y-m-d-Hi').'.xlsx')->deleteFileAfterSend();
    }
}
