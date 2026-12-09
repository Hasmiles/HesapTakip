<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adisyon ve tahsilatlar silinmez, iptal edilir. İptal edilen kayıt geçmişte
 * görünmeye devam eder ama bakiye ve toplamlara katılmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['debts', 'payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('cancelled_at')->nullable()->index();
                $table->string('cancel_reason', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['debts', 'payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['cancelled_at']);
                $table->dropColumn(['cancelled_at', 'cancel_reason']);
            });
        }
    }
};
