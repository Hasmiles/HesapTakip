<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\GeneralPayment;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Peşin satış, günün özeti, günü kapatma ve ödemeyi geri alma. */
class DayTest extends TestCase
{
    use RefreshDatabase;

    private Product $cay;

    private Product $tost;

    private Customer $berber;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 12:00:00');
        Sanctum::actingAs(User::factory()->create());
        $this->cay = Product::create(['name' => 'Çay', 'price' => 15]);
        $this->tost = Product::create(['name' => 'Kaşarlı tost', 'price' => 80]);
        $this->berber = Customer::create(['name' => 'Berber Hüseyin', 'balance' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function items(int $cay, int $tost = 0): array
    {
        return ['items' => array_values(array_filter([
            $cay ? ['product_id' => $this->cay->id, 'quantity' => $cay] : null,
            $tost ? ['product_id' => $this->tost->id, 'quantity' => $tost] : null,
        ]))];
    }

    private function writeDebt(array $payload): void
    {
        $this->postJson("/api/customers/{$this->berber->id}/debts", $payload)->assertCreated();
    }

    private function berber(): array
    {
        return $this->getJson("/api/customers/{$this->berber->id}")->assertOk()->json();
    }

    public function test_cash_sale_enters_the_safe_and_can_be_undone(): void
    {
        $sale = $this->postJson('/api/sales', $this->items(4, 1))->assertCreated()
            ->assertJsonPath('amount', '140.00')
            ->assertJsonPath('description', '4 çay, 1 kaşarlı tost')->json();

        $this->getJson('/api/day')->assertOk()
            ->assertJsonPath('cash_sales', 140)
            ->assertJsonPath('expected_cash', 140)
            ->assertJsonPath('entries.0.kind', 'sale');
        $this->getJson('/api/safe/status')
            ->assertJsonPath('sold_products.0.name', 'Çay')
            ->assertJsonPath('sold_products.0.quantity', 4);
        $this->assertSame(4, collect($this->getJson('/api/products')->json())->firstWhere('name', 'Çay')['usage_count']);
        $this->assertSame(4, $this->getJson('/api/reports/weekly')->json('top_products.0.quantity'));

        $this->deleteJson("/api/incomes/{$sale['id']}")->assertOk();
        $this->getJson('/api/day')->assertJsonPath('expected_cash', 0)->assertJsonCount(0, 'entries');
        $this->assertDatabaseCount('income_items', 0);
    }

    public function test_empty_sale_is_rejected(): void
    {
        $this->postJson('/api/sales', ['items' => []])->assertStatus(422);
        $this->assertDatabaseCount('incomes', 0);
    }

    public function test_closing_moves_todays_credit_to_general_debt_and_carries_counted_cash(): void
    {
        $this->postJson('/api/safe/opening', ['opening_balance' => 400])->assertOk();
        $this->postJson('/api/safe/opening', ['opening_balance' => 500])->assertOk(); // ikinci kez yazılabilir

        $this->writeDebt($this->items(0, 1) + ['date' => '2026-12-15 10:00']); // dünden kalan 80
        $this->writeDebt($this->items(4));
        $this->postJson('/api/sales', $this->items(10))->assertCreated();
        $this->postJson('/api/expenses', ['amount' => 50, 'description' => 'Ekmek'])->assertCreated();

        $row = $this->getJson('/api/customers')->json('0');
        $this->assertEquals([80, 60], [$row['general_debt'], $row['today_debt']]);

        $this->postJson('/api/day/close', [])->assertStatus(422);
        $this->postJson('/api/day/close', ['counted_amount' => 590])->assertOk()
            ->assertJsonPath('expected_cash', 600)
            ->assertJsonPath('difference', -10)
            ->assertJsonPath('sales', 210)
            ->assertJsonPath('credit_added', 60)
            ->assertJsonPath('credit_people', 1);

        $row = $this->berber();
        $this->assertEquals([140, 0, 140], [$row['general_debt'], $row['today_debt'], $row['balance']]);

        // Kapandıktan sonra yazılan yine "bugün" sayılır, gün yeniden kapatılabilir.
        Carbon::setTestNow('2026-12-16 19:00:00');
        $this->writeDebt($this->items(1));
        $this->assertEquals(15, $this->berber()['today_debt']);
        $this->postJson('/api/day/close', ['counted_amount' => 600])->assertOk()->assertJsonPath('difference', 0);

        // Ertesi gün dükkan kapalı olsa da sayılan para devreder.
        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->getJson('/api/day')
            ->assertJsonPath('opening', 600)
            ->assertJsonPath('opening_explicit', false)
            ->assertJsonPath('closed_at', null);
    }

    public function test_forgetting_to_close_loses_nothing(): void
    {
        $this->postJson('/api/safe/opening', ['opening_balance' => 200])->assertOk();
        $this->writeDebt($this->items(2));
        $this->postJson('/api/sales', $this->items(2))->assertCreated();

        Carbon::setTestNow('2026-12-17 08:00:00');
        $row = $this->berber();
        $this->assertEquals([30, 0], [$row['general_debt'], $row['today_debt']]);
        $this->getJson('/api/day')->assertJsonPath('opening', 230);
    }

    public function test_card_payment_is_not_expected_in_the_safe_and_payment_covers_today(): void
    {
        $this->writeDebt($this->items(4));
        $url = "/api/customers/{$this->berber->id}/payments";
        $this->postJson($url, ['amount' => 40, 'payment_method' => 'credit_card'])->assertCreated();
        $this->postJson($url, ['amount' => 20])->assertCreated();

        $this->getJson('/api/day')->assertJsonPath('payments', 60)->assertJsonPath('expected_cash', 20);
        $row = $this->berber();
        $this->assertEquals([0, 0], [$row['general_debt'], $row['today_debt']]);
    }

    public function test_undoing_a_paid_bill_and_rent(): void
    {
        $bill = Bill::create(['type' => 'elektrik', 'title' => 'Elektrik', 'amount' => 1140, 'due_date' => '2026-12-18']);
        $this->putJson("/api/bills/{$bill->id}/pay", ['from_safe' => true])->assertOk();
        $this->putJson("/api/bills/{$bill->id}/unpay")->assertOk()->assertJsonPath('is_paid', false);
        $this->assertSame(0, Expense::count());
        $this->putJson("/api/bills/{$bill->id}/unpay")->assertNotFound();

        $rent = GeneralPayment::create([
            'type' => 'kira', 'title' => 'Kira', 'amount' => 12000, 'due_date' => '2027-01-05',
            'is_paid' => false, 'repeat_monthly' => true,
        ]);
        $this->putJson("/api/general-payments/{$rent->id}/pay", ['from_safe' => true])->assertOk();
        $this->assertSame([2, 1], [GeneralPayment::count(), Expense::count()]);
        $this->putJson("/api/general-payments/{$rent->id}/unpay")->assertOk();
        $this->assertSame([1, 0], [GeneralPayment::count(), Expense::count()]);
    }
}
