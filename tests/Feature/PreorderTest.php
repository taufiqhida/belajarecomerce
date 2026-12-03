<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\AdminUser;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\StoreSetting;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PreorderTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $pm;

    protected function setUp(): void
    {
        parent::setUp();
        StoreSetting::create(['store_name' => 'Test Store', 'whatsapp_number' => '6281234567890', 'site_mode' => 'live', 'message_template' => 'x']);
        $this->pm = PaymentMethod::create(['name' => 'Transfer BCA', 'type' => 'bank', 'is_active' => true]);
    }

    /** Produk PO dengan kuota PO 10 kg dan stok biasa 5 kg. */
    private function poProduct(float $preorderStock = 10): Product
    {
        return Product::create([
            'name' => 'Kakap PO', 'slug' => 'kakap-po-' . uniqid(), 'base_price' => 50000, 'modal_price' => 0,
            'stock' => 5, 'preorder_stock' => $preorderStock, 'is_preorder' => true, 'is_active' => true,
        ]);
    }

    /** Pesanan PO yang sudah terbuat dengan stok PO sudah dikurangi 2 kg (10 -> 8). */
    private function poOrder(Product $product, string $status = 'pending', ?\Carbon\Carbon $dueAt = null): Order
    {
        $order = Order::create([
            'order_code' => 'TS-' . strtoupper(uniqid()), 'customer_name' => 'Budi', 'customer_phone' => '081200000001',
            'delivery_method' => 'pickup', 'payment_method_id' => $this->pm->id, 'subtotal' => 100000, 'admin_fee' => 0,
            'discount_amount' => 0, 'unique_code' => 1, 'total' => 100001, 'status' => $status,
            'ordered_at' => now()->subHours(2), 'is_preorder' => true,
            'payment_due_at' => $dueAt ?? now()->subMinutes(10),
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'price' => 50000, 'quantity' => 1, 'weight_kg' => 2, 'subtotal' => 100000, 'is_preorder' => true,
        ]);
        return $order;
    }

    public function test_pesanan_po_tidak_dibatalkan_otomatis_walau_batas_bayarnya_lewat(): void
    {
        $product = $this->poProduct(8);
        $order = $this->poOrder($product);

        $this->artisan('orders:cancel-unpaid')->assertSuccessful();

        $this->assertEquals('pending', $order->fresh()->status);
        $this->assertEquals(8, (float) Product::find($product->id)->preorder_stock);
    }

    public function test_pembatalan_po_mengembalikan_kuota_po_bukan_stok_biasa(): void
    {
        $product = $this->poProduct(8);
        $order = $this->poOrder($product);

        $order->update(['status' => 'cancelled']);

        $fresh = Product::find($product->id);
        $this->assertEquals(10, (float) $fresh->preorder_stock);
        $this->assertEquals(5, (float) $fresh->stock);
    }

    public function test_pesanan_po_diaktifkan_lagi_dapat_batas_7_hari_dan_memakai_kuota_po(): void
    {
        $product = $this->poProduct(10);
        $order = $this->poOrder($product, 'cancelled');   // kuota PO kembali
        Product::whereKey($product->id)->update(['preorder_stock' => 10]);

        $order->fresh()->update(['status' => 'pending']);

        $fresh = $order->fresh();
        $this->assertTrue($fresh->payment_due_at->between(now()->addDays(6)->addHours(23), now()->addDays(7)->addMinute()));
        $this->assertEquals(8, (float) Product::find($product->id)->preorder_stock);
    }

    public function test_pesanan_po_ditolak_kalau_kuota_po_tidak_cukup(): void
    {
        $product = $this->poProduct(10);
        $order = $this->poOrder($product, 'cancelled');
        Product::whereKey($product->id)->update(['preorder_stock' => 1]);

        $this->expectException(\DomainException::class);
        $order->fresh()->update(['status' => 'pending']);
    }

    public function test_admin_bisa_memperpanjang_batas_bayar(): void
    {
        $admin = AdminUser::create(['name' => 'A', 'email' => 'a@a.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $product = $this->poProduct(10);
        $order = $this->poOrder($product);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('perpanjang_bayar', ['days' => 3])
            ->assertHasNoActionErrors();

        $this->assertTrue($order->fresh()->payment_due_at->between(now()->addDays(2)->addHours(23), now()->addDays(3)->addMinute()));
    }
}
