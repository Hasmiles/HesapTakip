<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Debt;
use App\Models\MaterialAccount;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BalanceTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $cay;

    private Product $tost;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());

        $this->customer = Customer::create(['name' => 'Ahmet', 'balance' => 0]);
        $this->cay = Product::create(['name' => 'Çay', 'price' => 15, 'discount_price' => 10]);
        $this->tost = Product::create(['name' => 'Tost', 'price' => 80]);
    }

    private function debt(Customer $customer, array $lines): array
    {
        return $this->postJson("/api/customers/{$customer->id}/debts", [
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1]], $lines),
        ])->assertCreated()->json();
    }

    private function balance(?Customer $customer = null): float
    {
        return (float) ($customer ?? $this->customer)->fresh()->balance;
    }

    public function test_debt_and_payment_update_balance(): void
    {
        $this->debt($this->customer, [[$this->cay, 4], [$this->tost, 1]]);
        $this->assertSame(140.0, $this->balance());

        $this->postJson("/api/customers/{$this->customer->id}/payments", ['amount' => 100])->assertCreated();
        $this->assertSame(40.0, $this->balance());
    }

    public function test_discount_price_comes_from_product(): void
    {
        $vip = Customer::create(['name' => 'Mehmet', 'balance' => 0, 'has_discount' => true]);

        $debt = $this->debt($vip, [[$this->cay, 3], [$this->tost, 1]]);

        // Çay indirimli (10), tostun indirimli fiyatı yok (80).
        $this->assertEquals(110, $debt['total_amount']);
        $this->assertSame(110.0, $this->balance($vip));
    }

    public function test_cancelling_debt_reverses_balance_and_keeps_record(): void
    {
        $debt = $this->debt($this->customer, [[$this->cay, 2]]);
        $this->assertSame(30.0, $this->balance());

        $this->postJson("/api/customers/{$this->customer->id}/debts/{$debt['id']}/cancel", ['reason' => 'Yanlış müşteri'])
            ->assertOk()
            ->assertJsonPath('customer.balance', '0.00');

        $this->assertSame(0.0, $this->balance());
        $this->assertDatabaseHas('debts', ['id' => $debt['id'], 'cancel_reason' => 'Yanlış müşteri']);

        $history = $this->getJson("/api/customers/{$this->customer->id}/history")->assertOk()->json();
        $this->assertCount(1, $history);
        $this->assertTrue($history[0]['cancelled']);

        // İkinci iptal reddedilir, bakiye değişmez.
        $this->postJson("/api/customers/{$this->customer->id}/debts/{$debt['id']}/cancel")->assertStatus(422);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_cancelling_payment_restores_debt(): void
    {
        $this->debt($this->customer, [[$this->tost, 1]]);
        $payment = $this->postJson("/api/customers/{$this->customer->id}/payments", ['amount' => 80])->json();
        $this->assertSame(0.0, $this->balance());

        $this->postJson("/api/customers/{$this->customer->id}/payments/{$payment['id']}/cancel")->assertOk();

        $this->assertSame(80.0, $this->balance());
    }

    public function test_cannot_cancel_other_customers_debt(): void
    {
        $other = Customer::create(['name' => 'Başkası', 'balance' => 0]);
        $debt = $this->debt($other, [[$this->cay, 1]]);

        $this->postJson("/api/customers/{$this->customer->id}/debts/{$debt['id']}/cancel")->assertNotFound();
        $this->assertSame(15.0, $this->balance($other));
    }

    public function test_cancelled_records_are_excluded_from_dashboard(): void
    {
        $keep = $this->debt($this->customer, [[$this->cay, 1]]);
        $drop = $this->debt($this->customer, [[$this->tost, 1]]);
        $this->postJson("/api/customers/{$this->customer->id}/debts/{$drop['id']}/cancel")->assertOk();

        $stats = $this->getJson('/api/dashboard/stats?period=today')->assertOk()->json();

        $this->assertEquals(15, $stats['debts_issued']);
        $this->assertEquals(15, $stats['total_customer_debt']);
    }

    public function test_recalc_command_detects_and_fixes_drift(): void
    {
        $this->debt($this->customer, [[$this->cay, 2]]);
        Customer::whereKey($this->customer->id)->update(['balance' => 999]);

        $this->artisan('hesap:recalc-balances')->assertFailed();
        $this->assertSame(999.0, $this->balance());

        $this->artisan('hesap:recalc-balances', ['--fix' => true])->assertSuccessful();
        $this->assertSame(30.0, $this->balance());

        $this->artisan('hesap:recalc-balances')->assertSuccessful();
    }

    public function test_material_balance_and_safe_delete(): void
    {
        $account = MaterialAccount::create(['name' => 'Toptancı', 'balance' => 0]);

        $this->postJson("/api/materials/{$account->id}/transactions", ['type' => 'purchase', 'amount' => 500])->assertCreated();
        $this->postJson("/api/materials/{$account->id}/transactions", ['type' => 'payment', 'amount' => 200])->assertCreated();
        $this->assertEquals(300, $account->fresh()->balance);

        // Hareketi olan hesap silinmez, arşive kalkar.
        $this->deleteJson("/api/materials/{$account->id}")->assertOk()->assertJsonPath('archived', true);
        $this->assertDatabaseHas('material_accounts', ['id' => $account->id]);
        $this->assertDatabaseCount('material_transactions', 2);
        $this->assertCount(0, $this->getJson('/api/materials')->json());
        $this->assertCount(1, $this->getJson('/api/materials?archived=1')->json());

        // Hareketi olmayan hesap gerçekten silinir.
        $empty = MaterialAccount::create(['name' => 'Boş', 'balance' => 0]);
        $this->deleteJson("/api/materials/{$empty->id}")->assertOk()->assertJsonPath('archived', false);
        $this->assertDatabaseMissing('material_accounts', ['id' => $empty->id]);
    }

    public function test_customer_archive_hides_from_list(): void
    {
        $this->postJson("/api/customers/{$this->customer->id}/archive")->assertOk();

        $this->assertCount(0, $this->getJson('/api/customers')->json());
        $this->assertCount(1, $this->getJson('/api/customers?archived=1')->json());

        $this->postJson("/api/customers/{$this->customer->id}/unarchive")->assertOk();
        $this->assertCount(1, $this->getJson('/api/customers')->json());
    }

    public function test_products_include_usage_and_popular_sort(): void
    {
        $this->debt($this->customer, [[$this->tost, 5], [$this->cay, 2]]);
        $cancelled = $this->debt($this->customer, [[$this->cay, 10]]);
        $this->postJson("/api/customers/{$this->customer->id}/debts/{$cancelled['id']}/cancel")->assertOk();

        $products = $this->getJson('/api/products?sort=popular')->assertOk()->json();

        $this->assertSame('Tost', $products[0]['name']);
        $this->assertSame(5, $products[0]['usage_count']);
        $this->assertSame(2, $products[1]['usage_count']); // iptal edilen 10 çay sayılmaz
    }

    public function test_validation_messages_are_turkish(): void
    {
        $this->postJson('/api/customers', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'ad alanı zorunludur.');

        $this->getJson('/api/customers/999')->assertNotFound()->assertJsonPath('message', 'Müşteri bulunamadı.');
    }
}
