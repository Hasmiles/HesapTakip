<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\DebtItem;
use App\Models\Payment;
use App\Models\Expense;
use Carbon\Carbon;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create Products
        $cay = Product::create(['name' => 'Çay', 'price' => 15.00, 'discount_price' => 10.00]);
        $su = Product::create(['name' => 'Su', 'price' => 15.00, 'discount_price' => 10.00]);
        $tost = Product::create(['name' => 'Tost', 'price' => 60.00]);
        $ayran = Product::create(['name' => 'Ayran', 'price' => 20.00]);
        $soda = Product::create(['name' => 'Soda', 'price' => 15.00]);
        $kahve = Product::create(['name' => 'Türk Kahvesi', 'price' => 40.00]);

        // 2. Create Customers
        $ahmet = Customer::create(['name' => 'Ahmet Yılmaz', 'phone' => '05551112233', 'has_discount' => false]);
        $mehmet = Customer::create(['name' => 'Mehmet Kaya', 'phone' => '05442223344', 'has_discount' => true]);
        $ayse = Customer::create(['name' => 'Ayşe Demir', 'phone' => '05333334455', 'has_discount' => false]);
        $fatma = Customer::create(['name' => 'Fatma Çelik', 'phone' => '05054445566', 'has_discount' => true]);

        // 3. Seed Transactions for Ahmet (2 days ago and yesterday)
        $debt1 = Debt::create([
            'customer_id' => $ahmet->id,
            'total_amount' => 90.00, // 2 Çay (30) + 1 Tost (60)
            'description' => 'Sabah kahvaltısı',
            'date' => Carbon::now()->subDays(2)->setTime(9, 30),
        ]);
        DebtItem::create([
            'debt_id' => $debt1->id,
            'product_id' => $cay->id,
            'quantity' => 2,
            'price_at_time' => 15.00,
            'total_price' => 30.00,
        ]);
        DebtItem::create([
            'debt_id' => $debt1->id,
            'product_id' => $tost->id,
            'quantity' => 1,
            'price_at_time' => 60.00,
            'total_price' => 60.00,
        ]);

        Payment::create([
            'customer_id' => $ahmet->id,
            'amount' => 50.00,
            'payment_method' => 'cash',
            'description' => 'Kısmi ödeme',
            'date' => Carbon::now()->subDays(1)->setTime(15, 00),
        ]);

        // Ahmet's current balance should be 40.00 (90 - 50)

        // 4. Seed Transactions for Mehmet (today)
        $debt2 = Debt::create([
            'customer_id' => $mehmet->id,
            'total_amount' => 65.00, // 3 Çay (45) + 1 Ayran (20)
            'description' => 'Öğle molası',
            'date' => Carbon::now()->setTime(12, 15),
        ]);
        DebtItem::create([
            'debt_id' => $debt2->id,
            'product_id' => $cay->id,
            'quantity' => 3,
            'price_at_time' => 15.00,
            'total_price' => 45.00,
        ]);
        DebtItem::create([
            'debt_id' => $debt2->id,
            'product_id' => $ayran->id,
            'quantity' => 1,
            'price_at_time' => 20.00,
            'total_price' => 20.00,
        ]);

        // Mehmet's balance should be 65.00

        // 5. Seed Transactions for Ayşe (today)
        $debt3 = Debt::create([
            'customer_id' => $ayse->id,
            'total_amount' => 100.00, // 1 Tost (60) + 1 Kahve (40)
            'description' => 'Kahve sohbeti',
            'date' => Carbon::now()->setTime(14, 45),
        ]);
        DebtItem::create([
            'debt_id' => $debt3->id,
            'product_id' => $tost->id,
            'quantity' => 1,
            'price_at_time' => 60.00,
            'total_price' => 60.00,
        ]);
        DebtItem::create([
            'debt_id' => $debt3->id,
            'product_id' => $kahve->id,
            'quantity' => 1,
            'price_at_time' => 40.00,
            'total_price' => 40.00,
        ]);

        // Ayşe's balance should be 100.00

        // 6. Seed Fatma (just a payment today, making her balance negative - meaning she has credit/prepaid)
        Payment::create([
            'customer_id' => $fatma->id,
            'amount' => 100.00,
            'payment_method' => 'credit_card',
            'description' => 'Avans ödeme',
            'date' => Carbon::now()->setTime(11, 00),
        ]);

        // 7. Seed Expenses
        Expense::create([
            'amount' => 300.00,
            'description' => '300 TL - Ekmek Alımı',
            'date' => Carbon::now()->subDays(1)->setTime(8, 00),
        ]);

        Expense::create([
            'amount' => 1000.00,
            'description' => '1000 TL - Su Faturası',
            'date' => Carbon::now()->setTime(10, 30),
        ]);
    }
}
