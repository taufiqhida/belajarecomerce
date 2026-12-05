<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Support\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function product(float $stock = 5): Product
    {
        return Product::create([
            'name' => 'Tuna Test', 'slug' => 'tuna-test-' . uniqid(), 'base_price' => 50000, 'modal_price' => 0,
            'stock' => $stock, 'preorder_stock' => 0, 'is_active' => true,
        ]);
    }

    public function test_pembelian_menambah_stok_dan_menghitung_total(): void
    {
        $product = $this->product(5);

        $purchase = app(PurchaseService::class)->record([
            'supplier_name' => 'Pak Ali',
            'purchased_at' => now(),
            'items' => [['product_id' => $product->id, 'weight_kg' => 10, 'unit_cost' => 40000]],
        ]);

        $this->assertEquals(15, (float) Product::find($product->id)->stock);
        $this->assertEquals(400000, (float) $purchase->total_cost);
        $this->assertCount(1, $purchase->items);
        $this->assertEquals('Tuna Test', $purchase->items->first()->product_name);
        $this->assertStringStartsWith('PB-', $purchase->purchase_code);
    }

    public function test_hapus_pembelian_mengembalikan_stok(): void
    {
        $product = $this->product(5);
        $purchase = app(PurchaseService::class)->record([
            'supplier_name' => 'Pak Ali', 'purchased_at' => now(),
            'items' => [['product_id' => $product->id, 'weight_kg' => 10, 'unit_cost' => 1000]],
        ]);

        app(PurchaseService::class)->delete($purchase);

        $this->assertEquals(5, (float) Product::find($product->id)->stock);
        $this->assertEquals(0, Purchase::count());
    }

    public function test_hapus_pembelian_ditolak_kalau_stok_sudah_terjual(): void
    {
        $product = $this->product(0);
        $purchase = app(PurchaseService::class)->record([
            'supplier_name' => 'Pak Ali', 'purchased_at' => now(),
            'items' => [['product_id' => $product->id, 'weight_kg' => 10, 'unit_cost' => 1000]],
        ]);
        Product::whereKey($product->id)->update(['stock' => 4]); // sebagian sudah terjual

        try {
            app(PurchaseService::class)->delete($purchase);
            $this->fail('Seharusnya ditolak.');
        } catch (\DomainException) {
            $this->assertEquals(4, (float) Product::find($product->id)->stock);
            $this->assertEquals(1, Purchase::count());
        }
    }

    public function test_pembelian_dengan_banyak_produk_menghitung_total_semua_baris(): void
    {
        $a = $this->product(0);
        $b = $this->product(0);

        $purchase = app(PurchaseService::class)->record([
            'supplier_name' => 'Pak Budi',
            'purchased_at' => now(),
            'items' => [
                ['product_id' => $a->id, 'weight_kg' => 2.5, 'unit_cost' => 10000],
                ['product_id' => $b->id, 'weight_kg' => 4, 'unit_cost' => 20000],
            ],
        ]);

        $this->assertEquals(25000 + 80000, (float) $purchase->total_cost);
        $this->assertEquals(2.5, (float) Product::find($a->id)->stock);
        $this->assertEquals(4, (float) Product::find($b->id)->stock);
    }

    public function test_pembelian_tanpa_berat_valid_ditolak_dan_stok_tidak_berubah(): void
    {
        $product = $this->product(5);

        try {
            app(PurchaseService::class)->record([
                'supplier_name' => 'Pak Cahyo',
                'purchased_at' => now(),
                'items' => [['product_id' => $product->id, 'weight_kg' => 0, 'unit_cost' => 40000]],
            ]);
            $this->fail('Seharusnya ditolak.');
        } catch (\InvalidArgumentException $e) {
            $this->assertEquals(5, (float) Product::find($product->id)->stock);
            $this->assertEquals(0, Purchase::count());
        }
    }

    public function test_produk_tidak_ada_membatalkan_seluruh_pembelian(): void
    {
        $product = $this->product(5);

        try {
            app(PurchaseService::class)->record([
                'supplier_name' => 'Pak Dedi',
                'purchased_at' => now(),
                'items' => [
                    ['product_id' => $product->id, 'weight_kg' => 3, 'unit_cost' => 10000],
                    ['product_id' => 999999, 'weight_kg' => 2, 'unit_cost' => 10000],
                ],
            ]);
            $this->fail('Seharusnya gagal.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertEquals(5, (float) Product::find($product->id)->stock);
            $this->assertEquals(0, Purchase::count());
        }
    }
}
