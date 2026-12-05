<?php

namespace Tests\Feature;

use App\Models\ManualSale;
use App\Models\Product;
use App\Support\ManualSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualSaleTest extends TestCase
{
    use RefreshDatabase;

    private function product(float $stock): Product
    {
        return Product::create([
            'name' => 'Kakap', 'slug' => 'kakap-' . uniqid(), 'base_price' => 50000, 'modal_price' => 0,
            'stock' => $stock, 'is_active' => true,
        ]);
    }

    public function test_penjualan_manual_mengurangi_stok_dan_menghitung_total(): void
    {
        $product = $this->product(10);

        $sale = app(ManualSaleService::class)->record([
            'customer_name' => 'Bu Sri',
            'sold_at' => now(),
            'payment_method' => 'Tunai',
            'items' => [['product_id' => $product->id, 'weight_kg' => 3, 'price_per_kg' => 60000]],
        ]);

        $this->assertEquals(7, (float) Product::find($product->id)->stock);
        $this->assertEquals(180000, (float) $sale->total_amount);
        $this->assertStringStartsWith('PM-', $sale->sale_code);
        $this->assertCount(1, $sale->items);
    }

    public function test_stok_kurang_menolak_dan_stok_tidak_berubah(): void
    {
        $product = $this->product(2);

        try {
            app(ManualSaleService::class)->record([
                'sold_at' => now(),
                'items' => [['product_id' => $product->id, 'weight_kg' => 5, 'price_per_kg' => 60000]],
            ]);
            $this->fail('Seharusnya ditolak.');
        } catch (\DomainException $e) {
            $this->assertEquals(2, (float) Product::find($product->id)->stock);
            $this->assertEquals(0, ManualSale::count());
        }
    }

    public function test_hapus_penjualan_manual_mengembalikan_stok(): void
    {
        $product = $this->product(10);
        $sale = app(ManualSaleService::class)->record([
            'sold_at' => now(),
            'items' => [['product_id' => $product->id, 'weight_kg' => 4, 'price_per_kg' => 10000]],
        ]);

        app(ManualSaleService::class)->delete($sale);

        $this->assertEquals(10, (float) Product::find($product->id)->stock);
        $this->assertEquals(0, ManualSale::count());
        $this->assertEquals(0, \App\Models\ManualSaleItem::count());
    }

    public function test_satu_produk_di_dua_baris_memotong_stok_dua_kali(): void
    {
        $product = $this->product(10);

        app(ManualSaleService::class)->record([
            'sold_at' => now(),
            'items' => [
                ['product_id' => $product->id, 'weight_kg' => 2, 'price_per_kg' => 10000],
                ['product_id' => $product->id, 'weight_kg' => 3, 'price_per_kg' => 20000],
            ],
        ]);

        $this->assertEquals(5, (float) Product::find($product->id)->stock);
    }
}
