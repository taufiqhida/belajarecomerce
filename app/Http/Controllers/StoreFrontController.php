<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use App\Models\DiscountCode;
use App\Models\FlashSale;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\Testimonial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreFrontController extends Controller
{
    public function home(Request $request)
    {
        $setting = StoreSetting::current();
        $categories = Category::where('is_active', true)->orderBy('sort_order')->get();
        $query = Product::where('is_active', true)->with([
            'category',
            'variants' => fn($q) => $q->where('is_active', true),
            'flashSales' => fn($q) => $q->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now()),
        ]);

        if ($request->filled('kategori')) {
            $query->whereHas('category', fn($q) => $q->where('slug', $request->kategori));
        }
        if ($request->filled('q')) {
            $query->where('name', 'like', '%' . $request->q . '%');
        }

        $products = $query->orderBy('sort_order')->paginate(16);

        $flashSales = FlashSale::where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->with('product')
            ->get();

        // Top customers berdasarkan jumlah order yang SELESAI saja
        $topCustomers = Order::select('customer_name', 'customer_phone')
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('SUM(total) as total_spent')
            ->where('status', 'completed')
            ->groupBy('customer_name', 'customer_phone')
            ->orderByDesc('total_orders')
            ->limit(10)
            ->get();

        return view('home', compact('products', 'categories', 'flashSales', 'setting', 'topCustomers'));
    }

    public function productDetail(string $slug)
    {
        $setting = StoreSetting::current();
        $product = Product::where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'category',
                'variants' => fn($q) => $q->where('is_active', true)->orderBy('sort_order'),
                'flashSales' => fn($q) => $q->where('is_active', true)
                    ->where('starts_at', '<=', now())
                    ->where('ends_at', '>=', now()),
            ])
            ->firstOrFail();

        $flashSale = $product->activeFlashSale();
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('sort_order')->get();

        // Ambil testimoni yang sudah di-approve untuk produk ini
        $testimonials = Testimonial::approved()
            ->where('product_name', $product->name)
            ->with('media')
            ->latest()
            ->limit(20)
            ->get();

        // Hitung total unit terjual untuk produk ini
        // Total kg terjual (pesanan yang tidak dibatalkan)
        $soldCount = (float) OrderItem::where('product_id', $product->id)
            ->whereHas('order', fn($q) => $q->where('status', '!=', 'cancelled'))
            ->sum('weight_kg');

        $shippingZones = ShippingZone::activeList();

        return view('product-detail', compact('product', 'flashSale', 'setting', 'paymentMethods', 'testimonials', 'soldCount', 'shippingZones'));
    }

    public function flashSale()
    {
        $setting = StoreSetting::current();
        $flashSales = FlashSale::where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->with(['product', 'variant'])
            ->get();

        return view('flash-sale', compact('flashSales', 'setting'));
    }

    public function cart()
    {
        $setting = StoreSetting::current();
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('sort_order')->get();
        $shippingZones = ShippingZone::activeList();
        return view('cart', compact('setting', 'paymentMethods', 'shippingZones'));
    }

    public function articles(Request $request)
    {
        $setting = StoreSetting::current();
        $articles = Article::published()
            ->orderBy('published_at', 'desc')
            ->paginate(12);

        return view('articles', compact('articles', 'setting'));
    }

    public function articleDetail(string $slug)
    {
        $setting = StoreSetting::current();
        $article = Article::published()
            ->where('slug', $slug)
            ->firstOrFail();

        $relatedArticles = Article::published()
            ->where('id', '!=', $article->id)
            ->latest('published_at')
            ->limit(3)
            ->get();

        return view('article-detail', compact('article', 'relatedArticles', 'setting'));
    }

    public function invoice(Request $request)
    {
        $setting = StoreSetting::current();
        $order = null;
        $searched = false;

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'order_code' => 'required|string|max:30',
                'pin' => 'required|digits:4',
            ]);
            $searched = true;

            // Sandi = 4 digit terakhir nomor HP saat memesan. Pesan gagal sengaja sama
            // untuk "kode salah" dan "sandi salah" agar kode pesanan tidak bisa ditebak.
            $candidate = Order::where('order_code', strtoupper(trim($data['order_code'])))
                ->with(['items', 'paymentMethod'])
                ->first();
            $last4 = $candidate ? substr(preg_replace('/\D/', '', (string) $candidate->customer_phone), -4) : '';
            if ($candidate && hash_equals($last4, $data['pin'])) {
                $order = $candidate;
            }
        }

        // Pop up sandi bertanya dulu lewat AJAX supaya sandi salah tidak menutup pop up
        if ($request->expectsJson()) {
            return $order
                ? response()->json(['ok' => true])
                : response()->json(['message' => 'Kode pesanan atau sandi salah'], 422);
        }

        return view('invoice', compact('setting', 'order', 'searched'));
    }

    /**
     * Daftar wilayah Indonesia (provinsi → kabupaten/kota → kecamatan → desa/kelurahan),
     * diteruskan dari wilayah.id lewat cache (lihat App\Support\Wilayah).
     */
    public function wilayah(string $level, ?string $id = null)
    {
        $parentLen = \App\Support\Wilayah::PARENT_LENGTH[$level];
        if ($parentLen === null ? $id !== null : ($id === null || strlen($id) !== $parentLen)) {
            abort(404);
        }

        $data = \App\Support\Wilayah::list($level, $id);

        return $data === null
            ? response()->json(['message' => 'Data wilayah tidak tersedia'], 503)
            : response()->json($data);
    }

    public function searchProducts(Request $request)
    {
        $products = Product::where('is_active', true)
            ->where('name', 'like', '%' . $request->q . '%')
            ->with('category')
            ->limit(8)
            ->get()
            ->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'image' => $p->image ? asset('storage/' . $p->image) : null,
                'base_price' => $p->base_price,
                'badge' => $p->badge,
            ]);

        return response()->json($products);
    }

    public function syncCart(Request $request)
    {
        $result = [];
        foreach ((array) $request->input('items', []) as $row) {
            $product = Product::find($row['id'] ?? null);
            if (!$product || !$product->is_active) {
                $result[] = ['key' => $row['key'] ?? null, 'available' => false];
                continue;
            }

            $variant = null;
            $price = (float) $product->base_price;
            if (!empty($row['variantId'])) {
                $variant = ProductVariant::where('product_id', $product->id)->find($row['variantId']);
                if (!$variant || !$variant->is_active) {
                    $result[] = ['key' => $row['key'] ?? null, 'available' => false];
                    continue;
                }
                $price = (float) $variant->price;
            }

            $fs = $product->activeFlashSale();
            if ($fs) {
                $fsVariantId = $fs->product_variant_id;
                if ((!$variant && !$fsVariantId) || ($variant && $fsVariantId && $fsVariantId == $variant->id)) {
                    $price = (float) $fs->flash_price;
                }
            }

            $result[] = [
                'key' => $row['key'] ?? null,
                'available' => true,
                'name' => $product->name,
                'variant' => $variant?->name,
                'price' => $price,
                'image' => $product->image ? asset('storage/' . $product->image) : '',
            ];
        }

        return response()->json($result);
    }

    public function getSettings()
    {
        $s = StoreSetting::current();
        return response()->json([
            'whatsapp_number' => $s->whatsapp_number,
            'message_template' => $s->message_template,
            'store_name' => $s->store_name,
        ]);
    }

    public function validateDiscount(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'amount' => 'required|numeric|min:0',
        ]);

        $code = DiscountCode::where('code', strtoupper($request->code))->first();

        if (!$code) {
            return response()->json(['valid' => false, 'message' => 'Kode diskon tidak ditemukan']);
        }

        if (!$code->isValid((float) $request->amount)) {
            if (!$code->is_active) {
                return response()->json(['valid' => false, 'message' => 'Kode diskon tidak aktif']);
            }
            if ($code->expired_at && $code->expired_at->isPast()) {
                return response()->json(['valid' => false, 'message' => 'Kode diskon sudah kadaluarsa']);
            }
            if ($code->max_uses !== null && $code->used_count >= $code->max_uses) {
                return response()->json(['valid' => false, 'message' => 'Kode diskon sudah habis penggunaannya']);
            }
            if ((float) $request->amount < $code->min_purchase) {
                return response()->json([
                    'valid' => false,
                    'message' => 'Minimal pembelian Rp ' . number_format($code->min_purchase, 0, ',', '.'),
                ]);
            }
            return response()->json(['valid' => false, 'message' => 'Kode diskon tidak valid']);
        }

        $discount = $code->calculateDiscount((float) $request->amount);

        return response()->json([
            'valid' => true,
            'discount_code_id' => $code->id,
            'discount' => $discount,
            'description' => $code->description,
            'message' => 'Diskon berhasil diterapkan',
        ]);
    }

    public function createOrder(Request $request)
    {
        // Tanpa pilihan, dianggap dikirim (perilaku lama)
        $request->merge(['delivery_method' => $request->input('delivery_method', 'delivery')]);

        $request->validate([
            'delivery_method' => 'required|in:delivery,pickup',
            'regency_code' => ['nullable', 'string', 'max:10', 'regex:/^[0-9.]+$/'],
            'district_code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9.]+$/'],
            'customer_name' => 'required|string|max:255',
            'customer_phone' => ['required', 'string', 'max:30', 'regex:/^(\+?62|0)8[0-9\s\-]{7,15}$/'],
            'customer_address' => 'required_if:delivery_method,delivery|nullable|string|min:10|max:500',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ], [
            'customer_address.required' => 'Alamat pengiriman wajib diisi.',
            'customer_address.min' => 'Alamat terlalu singkat. Tulis lengkap: jalan, nomor, kelurahan/desa, kota.',
            'customer_phone.regex' => 'Nomor HP/WhatsApp tidak valid. Contoh: 08123456789',
        ]);

        try {
            $order = DB::transaction(function () use ($request) {
                $paymentMethod = PaymentMethod::findOrFail($request->payment_method_id);
                $setting = StoreSetting::current();

                // Build items
                $subtotal = 0;
                $orderItems = [];

                // Urutkan per produk agar urutan penguncian baris konsisten (cegah deadlock)
                $items = collect($request->items)->sortBy('product_id')->values();

                foreach ($items as $item) {
                    // Kunci baris produk: pesanan bersamaan untuk produk yang sama antre di sini
                    $product = Product::lockForUpdate()->findOrFail($item['product_id']);
                    if (!$product->is_active) {
                        throw new \DomainException("{$product->name} sudah tidak dijual.");
                    }

                    $variant = null;
                    $price = (float) $product->base_price;

                    // Varian wajib valid: milik produk ini, aktif, dan dipilih jika produk punya varian
                    $hasVariants = $product->variants()->where('is_active', true)->exists();
                    if (!empty($item['variant_id'])) {
                        $variant = $product->variants()->where('is_active', true)->find($item['variant_id']);
                        if (!$variant) {
                            throw new \DomainException("Varian {$product->name} tidak tersedia, silakan pilih ulang.");
                        }
                        $price = (float) $variant->price;
                    } elseif ($hasVariants) {
                        throw new \DomainException("Pilih varian untuk {$product->name}.");
                    }

                    // Check flash sale — bisa untuk produk tanpa varian ATAU untuk varian spesifik
                    $flashSale = $product->flashSales()
                        ->where('is_active', true)
                        ->where('starts_at', '<=', now())
                        ->where('ends_at', '>=', now())
                        ->lockForUpdate()
                        ->first();
                    $flashSaleId = null;
                    $flashApplied = false;
                    if ($flashSale) {
                        // Flash sale berlaku jika:
                        // - FS tanpa varian spesifik (berlaku untuk semua / produk polos), ATAU
                        // - FS untuk varian yang dipilih
                        $fsVariantId = $flashSale->product_variant_id;
                        if (!$variant && !$fsVariantId) {
                            // produk tanpa varian
                            $price = (float) $flashSale->flash_price;
                            $flashApplied = true;
                        } elseif ($variant && $fsVariantId && $fsVariantId == $variant->id) {
                            // varian yang sama dengan flash sale
                            $price = (float) $flashSale->flash_price;
                            $flashApplied = true;
                        }
                    }

                    $qty = (int) $item['quantity'];
                    $weightKg = (float) ($variant?->weight_kg ?? 1) * $qty;

                    // Kuota flash sale (kg): habis = pesanan ditolak, bukan diam-diam harga normal
                    $flashKg = 0;
                    if ($flashApplied) {
                        if ((float) $flashSale->flash_stock < $weightKg) {
                            throw new \DomainException(
                                'Kuota flash sale ' . $product->name . ' tidak cukup. Sisa ' . rtrim(rtrim(number_format((float) $flashSale->flash_stock, 2, ',', '.'), '0'), ',') . ' kg.'
                            );
                        }
                        $flashSale->decrement('flash_stock', $weightKg);
                        $flashSaleId = $flashSale->id;
                        $flashKg = $weightKg;
                    }
                    $lineSubtotal = $price * $qty;
                    $subtotal += $lineSubtotal;

                    $orderItems[] = [
                        'product_id' => $product->id,
                        'product_variant_id' => $variant?->id,
                        'product_name' => $product->name,
                        'variant_name' => $variant?->name,
                        'price' => $price,
                        'quantity' => $qty,
                        'weight_kg' => $weightKg,
                        'flash_sale_id' => $flashSaleId,
                        'flash_kg' => $flashKg,
                        'is_preorder' => (bool) $product->is_preorder,
                        'subtotal' => $lineSubtotal,
                    ];
                }

                // Cek & kurangi stok (kg), dikunci agar aman saat pesanan bersamaan
                $isPreorder = collect($orderItems)->contains('is_preorder', true);
                foreach (collect($orderItems)->groupBy('product_id') as $productId => $lines) {
                    $need = (float) $lines->sum('weight_kg');
                    $locked = Product::whereKey($productId)->lockForUpdate()->first();
                    $column = $locked->is_preorder ? 'preorder_stock' : 'stock';
                    if ((float) $locked->{$column} < $need) {
                        throw new \DomainException(
                            "Stok {$locked->name} tidak cukup. Sisa " . rtrim(rtrim(number_format((float) $locked->{$column}, 2, ',', '.'), '0'), ',') . " kg."
                        );
                    }
                    $locked->decrement($column, $need);
                }

                // Admin fee
                $adminFee = $paymentMethod->calculateFee($subtotal);

                // Discount
                $discountAmount = 0;
                $discountCodeId = null;
                if ($request->filled('discount_code')) {
                    $discountCode = DiscountCode::where('code', strtoupper($request->discount_code))->lockForUpdate()->first();
                    if ($discountCode && $discountCode->isValid($subtotal)) {
                        $discountAmount = $discountCode->calculateDiscount($subtotal);
                        $discountCodeId = $discountCode->id;
                        $discountCode->increment('used_count');
                    }
                }

                // Ongkir: dicari di server dari kode wilayah (tarif flat per kota/kecamatan). Ambil di tempat = gratis.
                // Daerah tanpa tarif: pesanan tetap dibuat, ongkir ditentukan admin lalu invoice dikirim ke pembeli.
                $isPickup = $request->delivery_method === 'pickup';
                $zone = $isPickup ? null : ShippingZone::forRegion($request->regency_code, $request->district_code);
                $shippingFee = $zone ? (float) $zone->fee : 0;
                $shippingPending = !$isPickup && !$zone;

                // Unique code (1–999)
                $uniqueCode = rand(1, 999);

                // Total
                $total = $subtotal + $adminFee + $shippingFee - $discountAmount + $uniqueCode;

                // Create order
                $order = Order::create([
                    'order_code' => Order::generateOrderCode(),
                    'customer_name' => $request->customer_name,
                    'customer_phone' => $request->customer_phone,
                    'customer_address' => $isPickup ? null : trim((string) $request->customer_address),
                    'delivery_method' => $request->delivery_method,
                    'shipping_zone_id' => $zone?->id,
                    'shipping_zone_name' => $zone?->name,
                    'shipping_fee' => $shippingFee,
                    'shipping_pending' => $shippingPending,
                    'payment_due_at' => $isPreorder
                        ? now()->addDays(Order::PREORDER_WINDOW_DAYS)
                        : now()->addMinutes($shippingPending ? Order::SHIPPING_WAIT_HOURS * 60 : Order::PAYMENT_WINDOW_MINUTES),
                    'is_preorder' => $isPreorder,
                    'customer_note' => $request->customer_note,
                    'payment_method_id' => $paymentMethod->id,
                    'discount_code_id' => $discountCodeId,
                    'subtotal' => $subtotal,
                    'admin_fee' => $adminFee,
                    'discount_amount' => $discountAmount,
                    'unique_code' => $uniqueCode,
                    'total' => $total,
                    'status' => 'pending',
                    'ordered_at' => now(),
                ]);

                // Create order items
                foreach ($orderItems as $oi) {
                    $order->items()->create($oi);
                }

                // Build WhatsApp message
                $itemsText = collect($orderItems)->map(function ($oi) {
                    $line = "• {$oi['product_name']}";
                    if ($oi['variant_name'])
                        $line .= " ({$oi['variant_name']})";
                    $line .= " x{$oi['quantity']} = Rp " . number_format($oi['subtotal'], 0, ',', '.');
                    return $line;
                })->implode("\n");

                $template = $setting->message_template;
                $message = str_replace(
                    ['{items}', '{subtotal}', '{admin_fee}', '{discount}', '{unique_code}', '{total}', '{payment}', '{name}', '{phone}', '{note}', '{order_code}'],
                    [
                        $itemsText,
                        'Rp ' . number_format($subtotal, 0, ',', '.'),
                        'Rp ' . number_format($adminFee, 0, ',', '.'),
                        'Rp ' . number_format($discountAmount, 0, ',', '.'),
                        $uniqueCode,
                        'Rp ' . number_format($total, 0, ',', '.'),
                        $paymentMethod->name . ($paymentMethod->account_number ? ' (No. Rek ' . $paymentMethod->account_number . ($paymentMethod->account_name ? ' a.n. ' . $paymentMethod->account_name : '') . ')' : ''),
                        $request->customer_name,
                        $request->customer_phone,
                        $request->customer_note ?? '-',
                        $order->order_code,
                    ],
                    $template
                );

                // Info pengiriman. Template lama belum punya {address}: blok ini ditambahkan di akhir
                if ($isPickup) {
                    $deliveryText = "🏬 Ambil di tempat (tanpa ongkir)";
                } else {
                    $deliveryText = '';
                    if ($zone) {
                        $deliveryText .= "🚚 Ongkir {$zone->name}: Rp " . number_format($shippingFee, 0, ',', '.') . "\n";
                    } else {
                        $deliveryText .= "🚚 Ongkir: *menunggu konfirmasi admin* (belum termasuk di total)\n";
                    }
                    $deliveryText .= "📍 Alamat Pengiriman:\n" . trim((string) $request->customer_address);
                }
                // Kode pesanan selalu ada di awal pesan, meski template lama belum punya {order_code}
                if (!str_contains((string) $template, '{order_code}')) {
                    $message = "🧾 Kode Pesanan: *{$order->order_code}*\n\n" . $message;
                }
                $message = str_replace('{address}', $deliveryText, $message);
                if (!str_contains((string) $template, '{address}')) {
                    $message .= "\n\n" . $deliveryText;
                }

                $waNumber = preg_replace('/[^0-9]/', '', $setting->whatsapp_number);
                $whatsappLink = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($message);

                return [
                    'order' => $order,
                    'whatsapp_link' => $whatsappLink,
                ];
            });

            return response()->json([
                'success' => true,
                'order_code' => $order['order']->order_code,
                'whatsapp_link' => $order['whatsapp_link'],
            ]);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat pesanan: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function validateOrderCode(Request $request)
    {
        $request->validate([
            'order_code' => 'required|string',
        ]);

        $order = Order::where('order_code', strtoupper($request->order_code))
            ->with('items')
            ->first();

        if (!$order) {
            return response()->json(['valid' => false, 'message' => 'Kode pembelian tidak ditemukan']);
        }

        // Cek apakah sudah pernah testimonial dengan kode ini
        $exists = Testimonial::where('order_code', $order->order_code)->exists();
        if ($exists) {
            return response()->json(['valid' => false, 'message' => 'Kode pembelian ini sudah pernah digunakan untuk testimoni']);
        }

        // Ambil nama produk dari order items
        $productNames = $order->items->pluck('product_name')->implode(', ');

        return response()->json([
            'valid' => true,
            'customer_name' => $order->customer_name,
            'product_name' => $productNames,
            'order_code' => $order->order_code,
        ]);
    }

    public function submitTestimonial(Request $request)
    {
        $request->validate([
            'order_code' => 'required|string',
            'rating' => 'required|integer|min:1|max:5',
            'content' => 'required|string|max:500',
            'media' => 'nullable|array|max:3',
            'media.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,webm|max:10240',
        ], [
            'media.max' => 'Maksimal 3 foto atau video per ulasan.',
            'media.*.mimes' => 'Media harus berupa foto (JPG, PNG, WEBP) atau video (MP4, WEBM).',
            'media.*.max' => 'Ukuran setiap file maksimal 10 MB.',
        ]);

        $order = Order::where('order_code', strtoupper($request->order_code))
            ->with('items')
            ->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Kode pembelian tidak valid']);
        }

        $exists = Testimonial::where('order_code', $order->order_code)->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'Anda sudah pernah memberi testimoni']);
        }

        $productNames = $order->items->pluck('product_name')->implode(', ');

        $testimonial = Testimonial::create([
            'order_code' => $order->order_code,
            'customer_name' => $order->customer_name,
            'rating' => $request->rating,
            'content' => $request->input('content'),
            'product_name' => $productNames,
            'status' => 'pending',
        ]);

        $this->storeTestimonialMedia($testimonial, $request->file('media', []));

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih! Testimoni Anda akan ditampilkan setelah disetujui admin.',
        ]);
    }

    /** Foto/video ulasan disimpan di disk privat. Tampil publik hanya setelah ulasan disetujui. */
    private function storeTestimonialMedia(Testimonial $testimonial, array $files): void
    {
        foreach ($files as $file) {
            $testimonial->media()->create([
                'path' => $file->store('ulasan-media', 'local'),
                'type' => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image',
            ]);
        }
    }

    public function printNota(\App\Models\Order $order)
    {
        $setting = StoreSetting::current();
        $order->load(['items', 'paymentMethod']);
        return view('nota', compact('order', 'setting'));
    }

    public function printCustomerNota(string $order_code)
    {
        $setting = StoreSetting::current();
        $order = Order::where('order_code', strtoupper($order_code))
            ->with(['items', 'paymentMethod'])
            ->firstOrFail();

        return view('nota', compact('order', 'setting'));
    }

    public function printOrders(Request $request)
    {
        $setting = StoreSetting::current();

        $query = Order::with(['items', 'paymentMethod']);

        if ($request->filled('phone')) {
            $query->where('customer_phone', $request->phone);
        }

        $status = $request->get('status', 'semua');
        if ($status !== 'semua') {
            if ($status === 'proses') {
                $query->whereIn('status', ['pending', 'confirmed', 'processing', 'shipped']);
            } elseif ($status === 'selesai') {
                $query->where('status', 'completed');
            } elseif ($status === 'batal') {
                $query->where('status', 'cancelled');
            }
        }

        if ($request->filled('from')) {
            $query->whereDate('ordered_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('ordered_at', '<=', $request->to);
        }

        $orders = $query->orderBy('ordered_at', 'desc')->get();
        $totalRevenue = $orders->where('status', 'completed')->sum('total');

        return view('print-orders', compact('setting', 'orders', 'totalRevenue', 'request'));
    }
}
