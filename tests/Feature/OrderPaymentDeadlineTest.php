<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPaymentDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pm = PaymentMethod::create(['name' => 'Transfer BCA', 'type' => 'bank', 'is_active' => true]);
    }

    private function product(float $stock): Product
    {
        return Product::create([
            'name' => 'Bawal', 'slug' => 'bawal-' . uniqid(), 'base_price' => 50000, 'modal_price' => 0,
            'stock' => $stock, 'is_active' => true,
        ]);
    }

    /** Pesanan pending yang batas bayarnya sudah lewat, dengan satu item 2 kg dari produk $product. */
    private function expiredOrder(Product $product, array $extra = []): Order
    {
        $order = Order::create(array_merge([
            'order_code' => 'TS-' . strtoupper(uniqid()), 'customer_name' => 'Budi', 'customer_phone' => '081200000001',
            'delivery_method' => 'pickup', 'payment_method_id' => $this->pm->id, 'subtotal' => 100000, 'admin_fee' => 0,
            'discount_amount' => 0, 'unique_code' => 1, 'total' => 100001, 'status' => 'pending',
            'ordered_at' => now()->subHours(2), 'payment_due_at' => now()->subMinutes(10),
        ]));
        // Kolom bukti transfer tidak di-fillable (diisi lewat forceFill di controller)
        $order->forceFill($extra)->save();

        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'price' => 50000, 'quantity' => 1, 'weight_kg' => 2, 'subtotal' => 100000,
        ]);

        return $order;
    }

    public function test_pesanan_kedaluwarsa_tanpa_bukti_dibatalkan_dan_stok_kembali(): void
    {
        $product = $this->product(8);
        $order = $this->expiredOrder($product);
        Product::whereKey($product->id)->update(["stock" => 6]); // stok sudah dikurangi saat pesanan dibuat

        $this->artisan('orders:cancel-unpaid')->assertSuccessful();

        $this->assertEquals('cancelled', $order->fresh()->status);
        $this->assertEquals(8, (float) $product->fresh()->stock);
    }

    public function test_pesanan_kedaluwarsa_dengan_bukti_transfer_tidak_dibatalkan(): void
    {
        $product = $this->product(6);
        $order = $this->expiredOrder($product, [
            'payment_proof_path' => 'bukti-transfer/bukti.jpg',
            'payment_proof_uploaded_at' => now(),
        ]);

        $this->artisan('orders:cancel-unpaid')->assertSuccessful();

        $this->assertEquals('pending', $order->fresh()->status);
        $this->assertEquals(6, (float) $product->fresh()->stock);
    }

    public function test_pesanan_yang_diaktifkan_lagi_mendapat_batas_bayar_baru_dan_stok_dikurangi(): void
    {
        $product = $this->product(8);
        $order = $this->expiredOrder($product);
        $order->update(['status' => 'cancelled']);         // stok kembali ke 10
        Product::whereKey($product->id)->update(["stock" => 10]);
        $this->assertEquals(10, (float) $product->fresh()->stock);

        $order->fresh()->update(['status' => 'pending']);

        $fresh = $order->fresh();
        $this->assertTrue($fresh->payment_due_at->isFuture());
        $this->assertEquals(8, (float) $product->fresh()->stock);

        // Tidak lagi dibatalkan oleh pengecekan otomatis
        $this->artisan('orders:cancel-unpaid');
        $this->assertEquals('pending', $fresh->fresh()->status);
    }

    public function test_pesanan_tidak_bisa_diaktifkan_lagi_kalau_stok_kurang(): void
    {
        $product = $this->product(1);
        $order = $this->expiredOrder($product);
        $order->update(['status' => 'cancelled']);          // stok kembali ke 3
        Product::whereKey($product->id)->update(["stock" => 1]);                   // sudah terjual ke pembeli lain

        $this->expectException(\DomainException::class);
        try {
            $order->fresh()->update(['status' => 'pending']);
        } finally {
            $this->assertEquals('cancelled', $order->fresh()->status);
            $this->assertEquals(1, (float) $product->fresh()->stock);
        }
    }
}
