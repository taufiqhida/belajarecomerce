<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kapasitas gudang per produk (kg), dipakai untuk menghitung persen isi gudang
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('warehouse_capacity_kg', 10, 2)->nullable()->after('stock');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('warehouse_capacity_kg'));
    }
};
