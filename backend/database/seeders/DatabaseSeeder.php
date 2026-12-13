<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Gerçek başlangıç verisi: fiyat listesi ve defterdeki veresiyeler.
 * İkisi de tekrar çalıştırılabilir (var olanı ezmez, iki kez yazmaz).
 * Örnek müşteri/hareket isteniyorsa ayrıca: --class=DemoSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ProductSeeder::class,
            VeresiyeSeeder::class,
        ]);
    }
}
