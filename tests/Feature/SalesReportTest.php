<?php

namespace Tests\Feature;

use App\Filament\Pages\SalesReport;
use App\Models\AdminUser;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\StoreSetting;
use App\Support\SalesReportQuery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $transfer;
    private PaymentMethod $qris;

    protected function setUp(): void
    {
        parent::setUp();
        StoreSetting::create(['store_name' => 'Test Store', 'whatsapp_number' => '6281234567890', 'site_mode' => 'live', 'message_template' => 'x']);
        $this->transfer = PaymentMethod::create(['name' => 'Transfer BCA', 'type' => 'bank', 'is_active' => true]);
        $this->qris = PaymentMethod::create(['name' => 'QRIS', 'type' => 'qris', 'is_active' => true]);

        $admin = AdminUser::create(['name' => 'A', 'email' => 'a@a.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function order(string $status, float $total, string $when, ?PaymentMethod $pm = null, ?string $code = null): Order
    {
        return Order::create([
            'order_code' => $code ?? 'TS-' . strtoupper(fake()->unique()->bothify('????####')),
            'customer_name' => 'Budi',
            'customer_phone' => '081200000001',
            'delivery_method' => 'pickup',
            'payment_method_id' => ($pm ?? $this->transfer)->id,
            'subtotal' => $total,
            'admin_fee' => 0,
            'discount_amount' => 0,
            'unique_code' => 0,
            'total' => $total,
            'status' => $status,
            'ordered_at' => Carbon::parse($when),
        ]);
    }

    private function item(Order $order, string $name, float $kg, float $subtotal): void
    {
        OrderItem::create([
            'order_id' => $order->id,
            'product_name' => $name,
            'price' => $subtotal / max($kg, 1),
            'quantity' => 1,
            'weight_kg' => $kg,
            'subtotal' => $subtotal,
        ]);
    }

    private function query(string $from, string $to): SalesReportQuery
    {
        return new SalesReportQuery(Carbon::parse($from), Carbon::parse($to));
    }

    public function test_summary_hanya_menghitung_pesanan_yang_sudah_dibayar_dalam_rentang(): void
    {
        $a = $this->order('completed', 100000, '2026-11-05 10:00', $this->transfer);
        $this->item($a, 'Bawal', 2, 100000);
        $b = $this->order('processing', 50000, '2026-11-10 09:00', $this->qris);
        $this->item($b, 'Kakap', 1, 50000);

        $this->order('pending', 70000, '2026-11-06 10:00');     // belum dibayar
        $this->order('cancelled', 80000, '2026-11-07 10:00');   // dibatalkan
        $this->order('completed', 90000, '2026-10-20 10:00');   // di luar rentang

        $s = $this->query('2026-11-01', '2026-11-30')->summary();

        $this->assertEquals(150000, $s['revenue']);
        $this->assertEquals(2, $s['orders']);
        $this->assertEquals(75000, $s['average']);
        $this->assertEquals(3, $s['kg']);
        $this->assertEquals(1, $s['cancelled']);
    }

    public function test_rentang_tanggal_mencakup_hari_terakhir_penuh(): void
    {
        $this->order('completed', 40000, '2026-11-30 23:30');

        $s = $this->query('2026-11-30', '2026-11-30')->summary();

        $this->assertEquals(1, $s['orders']);
    }

    public function test_pendapatan_harian_dan_pembayaran_dikelompokkan_benar(): void
    {
        $this->order('completed', 100000, '2026-11-05 10:00', $this->transfer);
        $this->order('completed', 20000, '2026-11-05 15:00', $this->qris);
        $this->order('shipped', 30000, '2026-11-06 10:00', $this->transfer);

        $report = $this->query('2026-11-01', '2026-11-30');

        $daily = $report->daily();
        $this->assertCount(2, $daily);
        $this->assertEquals('2026-11-05', $daily[0]->tanggal);
        $this->assertEquals(2, $daily[0]->jumlah);
        $this->assertEquals(120000, (float) $daily[0]->pendapatan);

        $payments = $report->byPaymentMethod()->keyBy('payment_method_id');
        $this->assertEquals(130000, (float) $payments[$this->transfer->id]->pendapatan);
        $this->assertEquals(20000, (float) $payments[$this->qris->id]->pendapatan);
    }

    public function test_produk_terlaris_diurutkan_berdasarkan_omzet(): void
    {
        $a = $this->order('completed', 150000, '2026-11-05 10:00');
        $this->item($a, 'Bawal', 1, 50000);
        $this->item($a, 'Kakap', 2, 100000);
        $b = $this->order('pending', 60000, '2026-11-06 10:00');
        $this->item($b, 'Tongkol', 3, 60000); // belum dibayar, tidak dihitung

        $top = $this->query('2026-11-01', '2026-11-30')->topProducts();

        $this->assertEquals(['Kakap', 'Bawal'], $top->pluck('product_name')->all());
        $this->assertEquals(2, (float) $top[0]->kg);
    }

    public function test_ekspor_csv_berisi_header_dan_hanya_pesanan_terbayar(): void
    {
        $this->order('completed', 100000, '2026-11-05 10:00', $this->transfer, 'TS-LUNAS001');
        $this->order('pending', 70000, '2026-11-06 10:00', null, 'TS-BELUM001');

        $component = Livewire::test(SalesReport::class)
            ->set('from', '2026-11-01')
            ->set('to', '2026-11-30');

        $response = $component->instance()->export();

        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Kode;Tanggal;Pelanggan', $csv);
        $this->assertStringContainsString('TS-LUNAS001', $csv);
        $this->assertStringNotContainsString('TS-BELUM001', $csv);
        $this->assertStringContainsString('Transfer BCA', $csv);
    }

    public function test_halaman_laporan_bisa_dibuka_dan_tanggal_terbalik_ditukar(): void
    {
        $this->order('completed', 100000, '2026-11-05 10:00');

        Livewire::test(SalesReport::class)
            ->set('from', '2026-11-30')
            ->set('to', '2026-11-01')
            ->assertSet('from', '2026-11-30')
            ->assertOk();

        $report = Livewire::test(SalesReport::class)->set('from', '2026-11-30')->set('to', '2026-11-01')->instance()->report;
        $this->assertEquals('2026-11-01', $report->from()->toDateString());
        $this->assertEquals('2026-11-30', $report->to()->toDateString());
    }

    public function test_admin_tanpa_izin_manage_orders_tidak_bisa_mengakses_laporan(): void
    {
        $staff = AdminUser::create(['name' => 'S', 'email' => 's@s.test', 'password' => bcrypt('x'), 'role' => 'admin', 'permissions' => ['manage_products'], 'is_active' => true]);
        $this->actingAs($staff, 'admin');

        $this->assertFalse(SalesReport::canAccess());
    }
}
