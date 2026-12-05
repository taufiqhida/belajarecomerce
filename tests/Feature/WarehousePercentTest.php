<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehousePercentTest extends TestCase
{
    use RefreshDatabase;

    private function product(float $stock, ?float $capacity): Product
    {
        return Product::create([
            'name' => 'Ikan', 'slug' => 'ikan-' . uniqid(), 'base_price' => 1000, 'modal_price' => 0,
            'stock' => $stock, 'warehouse_capacity_kg' => $capacity, 'is_active' => true,
        ]);
    }

    public function test_persen_isi_gudang_dihitung_dari_stok_per_kapasitas(): void
    {
        $this->assertEquals(10.0, $this->product(10, 100)->stock_percent);
        $this->assertEquals(33.3, $this->product(10, 30)->stock_percent);
    }

    public function test_persen_dibatasi_0_sampai_100(): void
    {
        $this->assertEquals(100.0, $this->product(150, 100)->stock_percent);
        $this->assertEquals(0.0, $this->product(-5, 100)->stock_percent);
    }

    public function test_persen_kosong_kalau_kapasitas_belum_diisi(): void
    {
        $this->assertNull($this->product(10, null)->stock_percent);
        $this->assertNull($this->product(10, 0)->stock_percent);
    }
}
