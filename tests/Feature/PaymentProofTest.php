<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\StoreSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        StoreSetting::create(['store_name' => 'Test Store', 'whatsapp_number' => '6281234567890', 'site_mode' => 'live', 'message_template' => 'x']);
        $pm = PaymentMethod::create(['name' => 'Transfer BCA', 'type' => 'bank', 'is_active' => true]);

        $this->order = Order::create([
            'order_code' => 'TS-PROOF001', 'customer_name' => 'Budi', 'customer_phone' => '081200000001',
            'delivery_method' => 'pickup', 'payment_method_id' => $pm->id, 'subtotal' => 100000, 'admin_fee' => 0,
            'discount_amount' => 0, 'unique_code' => 123, 'total' => 100123, 'status' => 'pending', 'ordered_at' => now(),
        ]);
    }

    private function upload(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/riwayat-pesanan/bukti', array_merge([
            'order_code' => 'TS-PROOF001',
            'pin' => '0001',
            'proof' => UploadedFile::fake()->image('bukti.jpg', 200, 200),
        ], $overrides));
    }

    public function test_pembeli_dengan_kode_dan_sandi_benar_bisa_mengunggah_bukti(): void
    {
        $this->upload()->assertOk()->assertJson(['ok' => true]);

        $this->order->refresh();
        $this->assertNotNull($this->order->payment_proof_path);
        $this->assertStringStartsWith('bukti-transfer/', $this->order->payment_proof_path);
        $this->assertNotNull($this->order->payment_proof_uploaded_at);
        Storage::disk('local')->assertExists($this->order->payment_proof_path);
    }

    public function test_sandi_salah_ditolak_dan_tidak_menyimpan_file(): void
    {
        $this->upload(['pin' => '9999'])->assertStatus(422);

        $this->order->refresh();
        $this->assertNull($this->order->payment_proof_path);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_file_bukan_gambar_ditolak(): void
    {
        $this->upload(['proof' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['proof']);
    }

    public function test_file_lebih_dari_2mb_ditolak(): void
    {
        $this->upload(['proof' => UploadedFile::fake()->image('besar.jpg')->size(3000)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['proof']);
    }

    public function test_pesanan_yang_sudah_dibayar_tidak_bisa_diunggah(): void
    {
        $this->order->update(['status' => 'processing']);

        $this->upload()->assertStatus(422);
        $this->assertNull($this->order->fresh()->payment_proof_path);
    }

    public function test_unggahan_ulang_menggantikan_bukti_lama(): void
    {
        $this->upload()->assertOk();
        $first = $this->order->fresh()->payment_proof_path;

        $this->upload()->assertOk();
        $second = $this->order->fresh()->payment_proof_path;

        $this->assertNotEquals($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
    }

    public function test_admin_tanpa_login_tidak_bisa_membuka_bukti(): void
    {
        $this->upload()->assertOk();

        $this->get(route('admin.bukti', $this->order))->assertForbidden();
    }

    public function test_admin_dengan_izin_bisa_membuka_bukti(): void
    {
        $this->upload()->assertOk();

        $admin = AdminUser::create(['name' => 'A', 'email' => 'a@a.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')
            ->get(route('admin.bukti', $this->order))
            ->assertOk()
            ->assertOk();
    }

    public function test_admin_tanpa_izin_manage_orders_ditolak(): void
    {
        $this->upload()->assertOk();

        $staff = AdminUser::create(['name' => 'S', 'email' => 's@s.test', 'password' => bcrypt('x'), 'role' => 'admin', 'permissions' => ['manage_products'], 'is_active' => true]);
        $this->actingAs($staff, 'admin')
            ->get(route('admin.bukti', $this->order))
            ->assertForbidden();
    }
}
