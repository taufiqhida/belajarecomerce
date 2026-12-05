<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseService
{
    /**
     * Mencatat pembelian (stok masuk) dan menambah stok produk.
     * Semua dalam satu transaksi: kalau satu baris gagal, tidak ada yang tersimpan.
     *
     * @param  array{supplier_name:string, purchased_at:mixed, notes?:?string, items:array<int, array{product_id:int, weight_kg:float|string, unit_cost:float|string}>}  $data
     */
    public function record(array $data): Purchase
    {
        return DB::transaction(function () use ($data) {
            $items = collect($data['items'])
                ->map(fn ($line) => [
                    'product_id' => (int) $line['product_id'],
                    'weight_kg' => round((float) $line['weight_kg'], 2),
                    'unit_cost' => round((float) $line['unit_cost'], 2),
                ])
                ->filter(fn ($line) => $line['weight_kg'] > 0);

            if ($items->isEmpty()) {
                throw new \InvalidArgumentException('Pembelian harus berisi minimal satu produk dengan berat lebih dari 0.');
            }

            $total = $items->sum(fn ($line) => $line['weight_kg'] * $line['unit_cost']);

            $purchase = Purchase::create([
                'purchase_code' => 'PB-' . strtoupper(Str::random(8)),
                'supplier_name' => $data['supplier_name'],
                'purchased_at' => $data['purchased_at'] ?? now(),
                'total_cost' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $line) {
                $product = Product::whereKey($line['product_id'])->lockForUpdate()->firstOrFail();

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'weight_kg' => $line['weight_kg'],
                    'unit_cost' => $line['unit_cost'],
                    'subtotal' => $line['weight_kg'] * $line['unit_cost'],
                ]);

                // Pembelian menambah stok biasa (kg). Stok PO hanya diubah lewat pengaturan produk.
                $product->increment('stock', $line['weight_kg']);
            }

            return $purchase->load('items');
        });
    }

    /**
     * Menghapus pembelian dan mengembalikan stok seperti sebelum dicatat.
     * Ditolak kalau stok sekarang tidak cukup (misalnya sebagian sudah terjual).
     */
    public function delete(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            $purchase->load('items');

            $products = [];
            foreach ($purchase->items->groupBy('product_id') as $productId => $lines) {
                $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
                $back = (float) $lines->sum('weight_kg');
                if ((float) $product->stock < $back) {
                    throw new \DomainException("Tidak bisa dihapus: stok {$product->name} sekarang " . rtrim(rtrim(number_format((float) $product->stock, 2, ',', '.'), '0'), ',') . ' kg, kurang dari ' . rtrim(rtrim(number_format($back, 2, ',', '.'), '0'), ',') . ' kg yang harus dikembalikan.');
                }
                $products[$productId] = $product;
            }

            foreach ($purchase->items as $item) {
                $products[$item->product_id]->decrement('stock', (float) $item->weight_kg);
            }

            $purchase->items()->delete();
            $purchase->delete();
        });
    }
}
