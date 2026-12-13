<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\GeneralPayment;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Kira/vergi bekleyen ödeme olarak girilir, fatura ve kira "ödendi" ile kapanır,
 * yaklaşan ödemeler listelenir, gün sonu ve haftalık rapor çalışır, seed tekrar çalışınca ezmez.
 */
class PaymentsDueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-13 12:00:00');
        Sanctum::actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_rent_is_not_paid_on_creation_and_renews_monthly_when_paid(): void
    {
        $id = $this->postJson('/api/general-payments', [
            'type' => 'kira', 'title' => 'Dükkan kirası', 'amount' => 10000,
            'due_date' => '2027-01-05', 'repeat_monthly' => true,
        ])->assertCreated()
            ->assertJsonPath('is_paid', false)
            ->assertJsonPath('paid_at', null)
            ->assertJsonPath('due_date', '2027-01-05')
            ->json('id');

        $this->assertSame(0.0, (float) Expense::sum('amount'), 'Girmek kasadan para düşmemeli');

        $res = $this->putJson("/api/general-payments/{$id}/pay", ['from_safe' => false])->assertOk();
        $res->assertJsonPath('payment.is_paid', true)
            ->assertJsonPath('next.due_date', '2027-02-05')
            ->assertJsonPath('next.is_paid', false);

        $this->assertSame(0.0, (float) Expense::sum('amount'));
        $this->putJson("/api/general-payments/{$id}/pay")->assertStatus(422);
    }

    public function test_paying_from_safe_writes_an_expense(): void
    {
        $bill = Bill::create(['type' => 'elektrik', 'title' => 'Aralık elektrik', 'amount' => 750, 'due_date' => '2026-12-15']);

        $this->putJson("/api/bills/{$bill->id}/pay", ['from_safe' => true])->assertOk();

        $this->assertTrue($bill->fresh()->is_paid);
        $this->assertSame(750.0, (float) Expense::sum('amount'));
        $this->getJson('/api/safe/status')->assertJsonPath('daily_outcome', 750);
    }

    public function test_bill_dates_are_sent_as_plain_days(): void
    {
        Bill::create(['type' => 'su', 'title' => 'Su', 'amount' => 100, 'due_date' => '2026-12-20']);

        $this->getJson('/api/bills')->assertJsonPath('0.due_date', '2026-12-20');
    }

    public function test_upcoming_payments_lists_unpaid_bills_and_rent(): void
    {
        Bill::create(['type' => 'su', 'title' => 'Su', 'amount' => 100, 'due_date' => '2026-12-20']);
        Bill::create(['type' => 'su', 'title' => 'Eski su', 'amount' => 90, 'due_date' => '2026-11-20', 'is_paid' => true, 'paid_at' => '2026-11-19']);
        GeneralPayment::create(['type' => 'kira', 'title' => 'Kira', 'amount' => 10000, 'due_date' => '2026-12-15', 'is_paid' => false]);

        $this->getJson('/api/upcoming-payments')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.title', 'Kira')
            ->assertJsonPath('0.kind', 'general')
            ->assertJsonPath('1.kind', 'bill');

        $this->getJson('/api/dashboard/stats')->assertJsonPath('pending_general', 10000);
    }

    public function test_day_end_shows_sales_on_credit_and_sold_products(): void
    {
        $customer = Customer::create(['name' => 'Ali', 'balance' => 0]);
        $cay = Product::create(['name' => 'Çay', 'price' => 15]);
        $this->postJson("/api/customers/{$customer->id}/debts", ['items' => [['product_id' => $cay->id, 'quantity' => 4]]])->assertCreated();
        $this->postJson("/api/customers/{$customer->id}/payments", ['amount' => 30, 'payment_method' => 'cash'])->assertCreated();

        $this->getJson('/api/safe/status')
            ->assertJsonPath('debts_issued', 60)
            ->assertJsonPath('debt_count', 1)
            ->assertJsonPath('sold_products.0.name', 'Çay')
            ->assertJsonPath('sold_products.0.quantity', 4)
            ->assertJsonPath('payments_by_method.cash', 30);
    }

    public function test_weekly_report_covers_monday_to_sunday(): void
    {
        $this->getJson('/api/reports/weekly?week=2026-12-10')
            ->assertOk()
            ->assertJsonPath('week_start', '2026-12-07')
            ->assertJsonPath('label', '7 – 13 Aralık 2026')
            ->assertJsonCount(7, 'daily');
    }

    public function test_seeders_add_price_list_and_do_not_overwrite_edits(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(count(ProductSeeder::PRODUCTS), Product::count());
        $this->assertSame(85.0, (float) Product::where('name', 'Karışık tost')->value('price'));

        Product::where('name', 'Çay')->update(['price' => 20]);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(ProductSeeder::PRODUCTS), Product::count());
        $this->assertSame(20.0, (float) Product::where('name', 'Çay')->value('price'));
    }
}
