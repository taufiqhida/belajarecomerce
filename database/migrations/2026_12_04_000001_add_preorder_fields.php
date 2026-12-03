<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Produk PO: stok terpisah (preorder_stock, kg) dan tidak memakai stok biasa
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('is_active');
            $table->decimal('preorder_stock', 10, 2)->default(0)->after('stock');
        });

        // Pesanan PO: batas bayar lebih panjang dan tidak dibatalkan otomatis
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('shipping_pending');
        });

        // Item PO: pengembalian stok saat dibatalkan memakai preorder_stock
        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('flash_kg');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('is_preorder'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('is_preorder'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['is_preorder', 'preorder_stock']));
    }
};
