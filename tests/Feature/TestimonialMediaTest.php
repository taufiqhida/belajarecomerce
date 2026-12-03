<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\StoreSetting;
use App\Models\Testimonial;
use App\Models\TestimonialMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TestimonialMediaTest extends TestCase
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
            'order_code' => 'TS-ULAS0001', 'customer_name' => 'Budi', 'customer_phone' => '081200000001',
            'delivery_method' => 'pickup', 'payment_method_id' => $pm->id, 'subtotal' => 100000, 'admin_fee' => 0,
            'discount_amount' => 0, 'unique_code' => 1, 'total' => 100001, 'status' => 'completed', 'ordered_at' => now(),
        ]);
    }

    private function submit(array $files = [], array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/testimonial/submit', array_merge([
            'order_code' => 'TS-ULAS0001',
            'rating' => 5,
            'content' => 'Ikannya segar sekali',
            'media' => $files,
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function approvedTestimonial(): Testimonial
    {
        $testimonial = Testimonial::create([
            'order_code' => 'TS-ULAS0001', 'customer_name' => 'Budi', 'rating' => 5,
            'content' => 'Bagus', 'product_name' => 'Bawal', 'status' => 'approved',
        ]);
        $testimonial->media()->create(['path' => 'ulasan-media/foto.jpg', 'type' => 'image']);
        Storage::disk('local')->put('ulasan-media/foto.jpg', 'isi');
        return $testimonial;
    }

    public function test_ulasan_dengan_dua_foto_dan_satu_video_tersimpan(): void
    {
        $this->submit([
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.png'),
            UploadedFile::fake()->create('clip.mp4', 2000, 'video/mp4'),
        ])->assertOk()->assertJson(['success' => true]);

        $testimonial = Testimonial::where('order_code', 'TS-ULAS0001')->firstOrFail();
        $this->assertEquals('pending', $testimonial->status);
        $this->assertCount(3, $testimonial->media);
        $this->assertEquals(1, $testimonial->media->where('type', 'video')->count());
        foreach ($testimonial->media as $m) {
            Storage::disk('local')->assertExists($m->path);
        }
    }

    public function test_ulasan_tanpa_media_tetap_bisa_dikirim(): void
    {
        $this->submit()->assertOk()->assertJson(['success' => true]);

        $this->assertEquals(0, TestimonialMedia::count());
    }

    public function test_lebih_dari_tiga_file_ditolak(): void
    {
        $this->submit([
            UploadedFile::fake()->image('1.jpg'),
            UploadedFile::fake()->image('2.jpg'),
            UploadedFile::fake()->image('3.jpg'),
            UploadedFile::fake()->image('4.jpg'),
        ])->assertStatus(422);

        $this->assertEquals(0, Testimonial::count());
    }

    public function test_file_selain_foto_dan_video_ditolak(): void
    {
        $this->submit([UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['media.0']);
    }

    public function test_video_lebih_dari_10mb_ditolak(): void
    {
        $this->submit([UploadedFile::fake()->create('besar.mp4', 11000, 'video/mp4')])
            ->assertStatus(422);
    }

    public function test_media_ulasan_pending_tidak_tampil_untuk_publik(): void
    {
        $testimonial = $this->approvedTestimonial();
        $testimonial->update(['status' => 'pending']);
        $media = $testimonial->media->first();

        $this->get(route('testimonial.media', $media))->assertNotFound();
    }

    public function test_media_ulasan_disetujui_tampil_untuk_publik(): void
    {
        $media = $this->approvedTestimonial()->media->first();

        $this->get(route('testimonial.media', $media))->assertOk();
    }

    public function test_admin_bisa_melihat_media_ulasan_pending(): void
    {
        $testimonial = $this->approvedTestimonial();
        $testimonial->update(['status' => 'pending']);
        $media = $testimonial->media->first();

        $admin = AdminUser::create(['name' => 'A', 'email' => 'a@a.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.testimonial-media', $media))->assertOk();
    }

    public function test_tamu_tidak_bisa_membuka_media_admin(): void
    {
        $media = $this->approvedTestimonial()->media->first();

        $this->get(route('admin.testimonial-media', $media))->assertForbidden();
    }
}
