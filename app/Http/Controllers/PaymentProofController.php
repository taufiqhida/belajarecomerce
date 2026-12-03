<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PaymentProofController extends Controller
{
    /** Disk privat, bukan public, agar bukti transfer tidak bisa ditebak lewat URL. */
    private const DISK = 'local';
    private const DIRECTORY = 'bukti-transfer';

    /**
     * Pembeli mengunggah bukti transfer dari halaman riwayat pesanan.
     * Sama seperti riwayat: kode pesanan + 4 digit akhir HP harus cocok.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_code' => 'required|string|max:30',
            'pin' => 'required|digits:4',
            'proof' => 'required|file|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'proof.required' => 'Pilih file bukti transfer dulu.',
            'proof.mimes' => 'Bukti transfer harus berupa gambar JPG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran file maksimal 2 MB.',
        ]);

        $order = Order::where('order_code', strtoupper(trim($data['order_code'])))->first();
        $last4 = $order ? substr(preg_replace('/\D/', '', (string) $order->customer_phone), -4) : '';

        if (!$order || !hash_equals($last4, $data['pin'])) {
            return response()->json(['message' => 'Kode pesanan atau sandi salah'], 422);
        }

        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Bukti transfer hanya bisa dikirim untuk pesanan yang belum dibayar.'], 422);
        }

        // Ganti bukti lama kalau pembeli mengirim ulang
        if ($order->payment_proof_path) {
            Storage::disk(self::DISK)->delete($order->payment_proof_path);
        }

        $file = $request->file('proof');
        if (!$file->isValid() || !$file->getRealPath()) {
            \Illuminate\Support\Facades\Log::warning('Upload bukti gagal', ['error' => $file->getError(), 'size' => $file->getSize(), 'real' => $file->getRealPath(), 'tmp' => sys_get_temp_dir()]);
            return response()->json(['message' => 'File gagal diterima server (kode ' . $file->getError() . '). Coba pilih ulang, atau pakai ukuran lebih kecil.'], 422);
        }

        $path = $file->store(self::DIRECTORY, self::DISK);

        $order->forceFill([
            'payment_proof_path' => $path,
            'payment_proof_uploaded_at' => now(),
        ])->save();

        return response()->json(['ok' => true, 'message' => 'Bukti transfer terkirim. Admin akan mengecek pembayaran Anda.']);
    }

    /** Admin melihat bukti transfer. Hanya admin yang punya izin kelola pesanan. */
    public function show(Order $order): BinaryFileResponse
    {
        $admin = auth('admin')->user();
        abort_unless($admin && $admin->hasPermission('manage_orders'), 403);
        abort_unless($order->payment_proof_path && Storage::disk(self::DISK)->exists($order->payment_proof_path), 404);

        return response()->file(Storage::disk(self::DISK)->path($order->payment_proof_path), [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
