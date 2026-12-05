<?php

namespace App\Support;

use App\Models\ManualSale;
use App\Models\ManualSaleItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManualSaleService
{
    /**
     * Mencatat penjualan manual (langsung ke pembeli, di luar website).
     * Stok berkurang; kalau stok satu produk kurang, seluruh transaksi dibatalkan.
     *
     * @param  array{customer_name?:?string, sold_at:mixed, payment_method?:?string, notes?:?string, items:array<int, array{product_id:int, weight_kg:float|string, price_per_kg:float|string}>}  $data
     */
    public function record(array $data): ManualSale
    {
        return DB::transaction(function () use ($data) {
            $items = collect($data['items'])
                ->map(fn ($line) => [
                    'product_id' => (int) $line['product_id'],
                    'weight_kg' => round((float) $line['weight_kg'], 2),
                    'price_per_kg' => round((float) $line['price_per_kg'], 2),
                ])
                ->filter(fn ($line) => $line['weight_kg'] > 0);

            if ($items->isEmpty()) {
                throw new \InvalidArgumentException('Penjualan harus berisi minimal satu produk dengan berat lebih dari 0.');
            }

            // Cek stok dulu untuk semua baris (dikunci agar tidak bentrok dengan checkout website)
            $products = [];
            foreach ($items->groupBy('product_id') as $productId => $lines) {
                $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
                $need = (float) $lines->sum('weight_kg');
                if ((float) $product->stock < $need) {
                    throw new \DomainException("Stok {$product->name} tidak cukup. Sisa " . rtrim(rtrim(number_format((float) $product->stock, 2, ',', '.'), '0'), ',') . ' kg.');
                }
                $products[$productId] = $product;
            }

            $total = $items->sum(fn ($line) => $line['weight_kg'] * $line['price_per_kg']);

            $sale = ManualSale::create([
                'sale_code' => 'PM-' . strtoupper(Str::random(8)),
                'customer_name' => $data['customer_name'] ?? null,
                'sold_at' => $data['sold_at'] ?? now(),
                'payment_method' => $data['payment_method'] ?? null,
                'total_amount' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $line) {
                $product = $products[$line['product_id']];

                ManualSaleItem::create([
                    'manual_sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'weight_kg' => $line['weight_kg'],
                    'price_per_kg' => $line['price_per_kg'],
                    'subtotal' => $line['weight_kg'] * $line['price_per_kg'],
                ]);

                $product->decrement('stock', $line['weight_kg']);
            }

            return $sale->load('items');
        });
    }

    /** Menghapus penjualan manual dan mengembalikan stok yang dulu dikurangi. */
    public function delete(ManualSale $sale): void
    {
        DB::transaction(function () use ($sale) {
            $sale->load('items');

            foreach ($sale->items as $item) {
                Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail()
                    ->increment('stock', (float) $item->weight_kg);
            }

            $sale->items()->delete();
            $sale->delete();
        });
    }
}
