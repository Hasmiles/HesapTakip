<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Debt;
use Illuminate\Database\Seeder;

/**
 * Defterdeki veresiyeleri uygulamaya aktarır.
 *
 * Her satır bir müşteri: adı, telefonu (yoksa null) ve bugüne kadarki borcu.
 * Borç, "Defterden devir" açıklamalı tek bir adisyon olarak yazılır; müşteri
 * bakiyesi bu kayıttan otomatik hesaplanır. Aynı adda müşteri zaten varsa
 * atlanır, yani dosya iki kez çalışsa da borç iki kez yazılmaz.
 *
 * Canlıda: php artisan db:seed --class=VeresiyeSeeder --force
 */
class VeresiyeSeeder extends Seeder
{
    /** [ad, telefon, borç (TL)] */
    public const CUSTOMERS = [
        // ['Ahmet Yılmaz', '05551112233', 450],
    ];

    public function run(): void
    {
        foreach (self::CUSTOMERS as [$name, $phone, $amount]) {
            if (Customer::where('name', $name)->exists()) {
                $this->command?->warn("Atlandı (zaten var): {$name}");
                continue;
            }

            $customer = Customer::create(['name' => $name, 'phone' => $phone ?: null]);

            if ($amount > 0) {
                Debt::create([
                    'customer_id' => $customer->id,
                    'total_amount' => $amount,
                    'description' => 'Defterden devir',
                    'date' => now(),
                ]);
            }
        }
    }
}
