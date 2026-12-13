<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Çay ocağının fiyat listesi.
 *
 * Fiyatlar sonradan uygulamadaki Ürünler ekranından değiştirilir. Bu dosya
 * tekrar çalışırsa var olan ürüne (aynı ad) dokunmaz, sadece eksikleri ekler;
 * böylece uygulamada yapılan fiyat değişiklikleri ezilmez.
 *
 * Canlıda: php artisan db:seed --class=ProductSeeder --force
 */
class ProductSeeder extends Seeder
{
    /** Ad => fiyat (TL) */
    public const PRODUCTS = [
        'Çay' => 15,
        'Türk kahvesi' => 50,
        'Kaşarlı tost' => 80,
        'Karışık tost' => 85,
        'Sucuklu tost' => 80,
        'Ayran' => 15,
        'Sade soda' => 15,
        'Meyveli soda' => 25,
        'Su' => 15,
        'Gazoz' => 35,
        'Kola' => 35,
        'Simit' => 25,
        'Poğaça' => 30,
    ];

    public function run(): void
    {
        foreach (self::PRODUCTS as $name => $price) {
            Product::firstOrCreate(['name' => $name], ['price' => $price, 'is_active' => true]);
        }
    }
}
