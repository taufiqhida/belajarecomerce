<?php

namespace App\Filament\Resources\ManualSaleResource\Pages;

use App\Filament\Resources\ManualSaleResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListManualSales extends ListRecords
{
    protected static string $resource = ManualSaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Catat Penjualan'),
        ];
    }
}
