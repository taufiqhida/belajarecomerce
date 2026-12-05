<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseResource\Pages;
use App\Models\AdminUser;
use App\Models\Product;
use App\Models\Purchase;
use App\Support\PurchaseService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PurchaseResource extends Resource
{
    protected static ?string $model = Purchase::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';
    protected static ?string $navigationLabel = 'Daftar Pembelian';
    protected static ?string $modelLabel = 'Pembelian';
    protected static ?string $navigationGroup = 'Pembelian';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Data Pembelian')->schema([
                TextInput::make('supplier_name')->label('Nama Nelayan / Supplier')->required(),
                DateTimePicker::make('purchased_at')->label('Tanggal Pembelian')->default(now())->required(),
                Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ])->columns(2),

            Section::make('Ikan yang dibeli')->schema([
                Repeater::make('items')
                    ->label('Daftar Ikan')
                    ->schema([
                        Select::make('product_id')
                            ->label('Produk')
                            ->options(fn () => Product::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->minValue(0.01)->required(),
                        TextInput::make('unit_cost')->label('Harga Modal per kg')->numeric()->prefix('Rp')->minValue(0)->required(),
                    ])
                    ->columns(3)
                    ->minItems(1)
                    ->defaultItems(1)
                    ->addActionLabel('Tambah ikan')
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('purchased_at', 'desc')
            ->columns([
                TextColumn::make('purchase_code')->label('Kode')->searchable(),
                TextColumn::make('supplier_name')->label('Supplier / Nelayan')->searchable(),
                TextColumn::make('purchased_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('items_count')->label('Jumlah Item')->counts('items'),
                TextColumn::make('total_cost')->label('Total Modal')->money('IDR'),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading('Hapus pembelian ini?')
                    ->modalDescription('Stok ikan akan dikurangi kembali. Penghapusan ditolak kalau stok sekarang tidak cukup.')
                    ->visible(fn () => auth('admin')->user()?->isSuperAdmin() ?? false)
                    ->action(fn (Purchase $record) => app(PurchaseService::class)->delete($record))
                    ->successNotificationTitle('Pembelian dihapus dan stok sudah dikembalikan.'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
        ];
    }

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();
        return $admin instanceof AdminUser && $admin->hasPermission('manage_products');
    }
}
