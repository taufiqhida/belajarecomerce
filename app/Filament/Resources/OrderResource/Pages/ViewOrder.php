<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            OrderResource::setShippingAction(Actions\Action::class),
            OrderResource::sendInvoiceAction(Actions\Action::class),
            Actions\Action::make('perpanjang_bayar')
                ->label('Perpanjang Batas Bayar')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->visible(fn () => $this->getRecord()->status === 'pending')
                ->form([
                    \Filament\Forms\Components\TextInput::make('days')
                        ->label('Tambah berapa hari')
                        ->numeric()->minValue(1)->maxValue(30)->default(7)->required(),
                ])
                ->action(function (array $data) {
                    $this->getRecord()->update(['payment_due_at' => now()->addDays((int) $data['days'])]);
                }),
            Actions\EditAction::make()->label('Update Status'),
            Actions\Action::make('cetak_nota')
                ->label('🖨️ Cetak Nota')
                ->color('success')
                ->url(fn() => route('admin.nota', $this->record->id))
                ->openUrlInNewTab(),
        ];
    }
}
