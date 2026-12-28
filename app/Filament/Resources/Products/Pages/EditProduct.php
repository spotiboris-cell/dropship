<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    private int $categoryId;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->categoryId = (int) $data['category_id'];
        unset($data['category_id']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->categories()->sync([$this->categoryId => ['is_primary' => true]]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['category_id'] = $this->record->primaryCategory()?->id;

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Pogledaj u trgovini')->color('gray')->url(fn () => $this->record->url(), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->status === ProductStatus::Active),
        ];
    }
}
