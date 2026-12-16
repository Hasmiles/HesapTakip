<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peşin satışın ürünleri, günü kapatma ve ödeme geri alma.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Peşin satış bir gelir kaydıdır; hangi üründen kaç tane satıldığı burada durur.
        Schema::create('income_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('income_id')->constrained()->onDelete('cascade');
            $table->foreignId('product_id')->nullable()->constrained()->onDelete('set null');
            $table->integer('quantity');
            $table->decimal('price_at_time', 10, 2);
            $table->decimal('total_price', 15, 2);
            $table->timestamps();
        });

        Schema::table('daily_safes', function (Blueprint $table) {
            $table->decimal('expected_amount', 15, 2)->nullable();
            $table->decimal('counted_amount', 15, 2)->nullable();
            $table->timestamp('closed_at')->nullable();
        });

        // "Ödedim" geri alınınca kasadan düşülen gider ve açılan sonraki ay da geri alınır.
        Schema::table('bills', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_id')->nullable();
        });
        Schema::table('general_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_id')->nullable();
            $table->unsignedBigInteger('next_payment_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('general_payments', fn (Blueprint $table) => $table->dropColumn(['expense_id', 'next_payment_id']));
        Schema::table('bills', fn (Blueprint $table) => $table->dropColumn('expense_id'));
        Schema::table('daily_safes', fn (Blueprint $table) => $table->dropColumn(['expected_amount', 'counted_amount', 'closed_at']));
        Schema::dropIfExists('income_items');
    }
};
