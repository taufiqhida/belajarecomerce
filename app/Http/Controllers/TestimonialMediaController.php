<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\TestimonialMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TestimonialMediaController extends Controller
{
    private const DISK = 'local';

    /** Pembeli umum hanya bisa melihat media dari ulasan yang sudah disetujui. */
    public function show(TestimonialMedia $media): BinaryFileResponse
    {
        abort_unless($media->testimonial?->status === 'approved', 404);

        return $this->file($media);
    }

    /** Admin bisa melihat semua media, termasuk ulasan yang belum disetujui. */
    public function adminShow(TestimonialMedia $media): BinaryFileResponse
    {
        $admin = auth('admin')->user();
        abort_unless($admin instanceof AdminUser && $admin->hasPermission('manage_testimonials'), 403);

        return $this->file($media);
    }

    private function file(TestimonialMedia $media): BinaryFileResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($media->path), 404);

        return response()->file(Storage::disk(self::DISK)->path($media->path), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
