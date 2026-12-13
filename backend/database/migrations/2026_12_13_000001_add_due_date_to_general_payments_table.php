<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kira, vergi, muhasebe artık "ödenecek" olarak girilir: son ödeme günü var,
 * ödenene kadar bekler, istenirse her ay aynı gün kendini yeniler.
 * Eskiden girilen kayıtlar zaten ödenmişti; ödendi olarak kalırlar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('general_payments', function (Blueprint $table) {
            $table->date('due_date')->nullable()->after('amount');
            $table->boolean('is_paid')->default(true)->after('due_date');
            $table->boolean('repeat_monthly')->default(false)->after('is_paid');
            $table->date('paid_at')->nullable()->change();
        });

        DB::table('general_payments')->whereNull('due_date')->update(['due_date' => DB::raw('paid_at')]);
    }

    public function down(): void
    {
        DB::table('general_payments')->whereNull('paid_at')->delete();

        Schema::table('general_payments', function (Blueprint $table) {
            $table->dropColumn(['due_date', 'is_paid', 'repeat_monthly']);
            $table->date('paid_at')->nullable(false)->change();
        });
    }
};
