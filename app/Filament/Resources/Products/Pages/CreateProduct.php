<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    private int $categoryId;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->categoryId = (int) $data['category_id'];
        unset($data['category_id']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->categories()->sync([$this->categoryId => ['is_primary' => true]]);
    }
}
