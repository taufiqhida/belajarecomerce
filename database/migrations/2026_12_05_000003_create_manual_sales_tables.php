<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penjualan manual = transaksi langsung ke pembeli, di luar website
        Schema::create('manual_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_code', 30)->unique();
            $table->string('customer_name')->nullable();
            $table->dateTime('sold_at');
            $table->string('payment_method')->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('manual_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->decimal('weight_kg', 10, 2);
            $table->decimal('price_per_kg', 12, 2);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_sale_items');
        Schema::dropIfExists('manual_sales');
    }
};
