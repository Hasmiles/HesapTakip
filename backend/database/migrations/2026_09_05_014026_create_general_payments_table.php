<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('general_payments', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // kira, vergi, muhasebe, diger
            $table->string('title');
            $table->decimal('amount', 15, 2);
            $table->date('paid_at');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('general_payments');
    }
};
