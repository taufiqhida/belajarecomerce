<?php

namespace App\Filament\Resources\ManualSaleResource\Pages;

use App\Filament\Resources\ManualSaleResource;
use App\Models\ManualSale;
use App\Support\ManualSaleService;
use Filament\Resources\Pages\CreateRecord;

class CreateManualSale extends CreateRecord
{
    protected static string $resource = ManualSaleResource::class;

    protected function handleRecordCreation(array $data): ManualSale
    {
        return app(ManualSaleService::class)->record($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::$resource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Penjualan dicatat dan stok sudah dikurangi.';
    }
}
