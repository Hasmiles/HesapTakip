<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_account_id')->constrained('material_accounts')->onDelete('cascade');
            $table->string('type'); // 'purchase' (alım / borç) or 'payment' (ödeme)
            $table->decimal('amount', 15, 2);
            $table->string('description')->nullable();
            $table->timestamp('date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_transactions');
    }
};
