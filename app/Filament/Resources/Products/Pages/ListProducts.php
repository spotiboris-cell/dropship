<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\ProductExport;
use App\Support\Shop;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Izvezi u Excel')->color('gray')->visible(fn () => auth()->user()->isAdmin())
                ->tooltip('Izvozi artikle koje tabela trenutno prikazuje, sa svih stranica')
                ->action(fn (): BinaryFileResponse => $this->export()),
            Action::make('import')->label('Uvezi iz Excela')->color('gray')->visible(fn () => ImportProducts::canAccess())
                ->url(ImportProducts::getUrl()),
            CreateAction::make(),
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
