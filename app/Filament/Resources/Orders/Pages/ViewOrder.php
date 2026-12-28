<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Narudžba '.$this->record->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('status')->label('Promijeni status')
                ->fillForm(fn () => ['status' => $this->record->status])
                ->schema([OrderResource::statusSelect()])
                ->action(fn (array $data) => OrderResource::changeStatus($this->record, $data['status'])),
            OrderResource::paidAction(),
            OrderResource::labelAction(),
            EditAction::make()->label('Uredi podatke')->color('gray'),
            OrderResource::deleteAction(),
        ];
    }
}
