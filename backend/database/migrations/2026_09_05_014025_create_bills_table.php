<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // elektrik, su, dogalgaz, internet, diger
            $table->string('title');
            $table->decimal('amount', 15, 2);
            $table->date('due_date'); // son ödeme tarihi
            $table->boolean('is_paid')->default(false);
            $table->date('paid_at')->nullable(); // ödenilen tarih
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
