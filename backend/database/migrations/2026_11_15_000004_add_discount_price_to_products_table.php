<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İndirimli müşteri fiyatı artık ürünün üzerinde tutuluyor. Eskiden kodda
 * "çay" ve "su" için 10 TL sabitti; mevcut davranış korunsun diye bu iki
 * ürüne 10 TL indirimli fiyat yazılıyor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('discount_price', 10, 2)->nullable()->after('price');
        });

        DB::table('products')->get(['id', 'name'])->each(function ($product) {
            $name = mb_strtolower(trim($product->name), 'UTF-8');
            if (in_array($name, ['çay', 'cay', 'su'], true)) {
                DB::table('products')->where('id', $product->id)->update(['discount_price' => 10.00]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('discount_price');
        });
    }
};
