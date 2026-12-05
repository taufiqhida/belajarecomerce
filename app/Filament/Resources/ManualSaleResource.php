<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ManualSaleResource\Pages;
use App\Models\AdminUser;
use App\Models\ManualSale;
use App\Models\Product;
use App\Support\ManualSaleService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ManualSaleResource extends Resource
{
    protected static ?string $model = ManualSale::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Penjualan Manual';
    protected static ?string $modelLabel = 'Penjualan Manual';
    protected static ?string $navigationGroup = 'Penjualan';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Data Penjualan')->schema([
                TextInput::make('customer_name')->label('Nama Pembeli (opsional)'),
                DateTimePicker::make('sold_at')->label('Tanggal')->default(now())->required(),
                TextInput::make('payment_method')->label('Metode Bayar')->placeholder('Tunai, Transfer, dll.'),
                Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ])->columns(2),

            Section::make('Ikan yang dijual')->schema([
                Repeater::make('items')
                    ->label('Daftar Ikan')
                    ->schema([
                        Select::make('product_id')
                            ->label('Produk')
                            ->options(fn () => Product::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->minValue(0.01)->required(),
                        TextInput::make('price_per_kg')->label('Harga per kg')->numeric()->prefix('Rp')->minValue(0)->required(),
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
            ->defaultSort('sold_at', 'desc')
            ->columns([
                TextColumn::make('sale_code')->label('Kode')->searchable(),
                TextColumn::make('customer_name')->label('Pembeli')->placeholder('-')->searchable(),
                TextColumn::make('sold_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('payment_method')->label('Bayar')->placeholder('-'),
                TextColumn::make('items_count')->label('Jumlah Item')->counts('items'),
                TextColumn::make('total_amount')->label('Total')->money('IDR'),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading('Hapus penjualan ini?')
                    ->modalDescription('Stok ikan akan dikembalikan ke gudang.')
                    ->visible(fn () => auth('admin')->user()?->isSuperAdmin() ?? false)
                    ->action(fn (ManualSale $record) => app(ManualSaleService::class)->delete($record))
                    ->successNotificationTitle('Penjualan dihapus dan stok sudah dikembalikan.'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListManualSales::route('/'),
            'create' => Pages\CreateManualSale::route('/create'),
        ];
    }

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();
        return $admin instanceof AdminUser && $admin->hasPermission('manage_orders');
    }
}
