<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 12:00:00');
        Sanctum::actingAs(User::factory()->create());

        $customer = Customer::create(['name' => 'Ahmet Yılmaz', 'phone' => '05551112233', 'balance' => 0]);
        $cay = Product::create(['name' => 'Çay', 'price' => 15]);

        $this->postJson("/api/customers/{$customer->id}/debts", ['items' => [['product_id' => $cay->id, 'quantity' => 10]]])->assertCreated();
        $this->postJson("/api/customers/{$customer->id}/payments", ['amount' => 50, 'payment_method' => 'credit_card'])->assertCreated();
        Expense::create(['amount' => 20, 'description' => 'Şeker', 'date' => now()]);

        // Önceki ay: rapora girmemeli.
        $this->postJson("/api/customers/{$customer->id}/payments", ['amount' => 9, 'date' => '2026-10-20'])->assertCreated();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_monthly_report_json(): void
    {
        $r = $this->getJson('/api/reports/monthly?month=2026-11')->assertOk()->json();

        $this->assertSame('Kasım 2026', $r['label']);
        $this->assertEquals(50, $r['income']['customer_payments']);
        $this->assertEquals(20, $r['expenses']);
        $this->assertEquals(30, $r['net_cash']);
        $this->assertEquals(150, $r['debts_issued']);
        $this->assertSame('Çay', $r['top_products'][0]['name']);
        $this->assertSame(10, $r['top_products'][0]['quantity']);
        $this->assertSame('Kredi Kartı', $r['income']['by_method'][0]['label']);
        $this->assertCount(30, $r['daily']);
        $this->assertEquals(91, $r['total_receivable']);
        $this->assertSame('Ahmet Yılmaz', $r['top_debtors'][0]['name']);
    }

    public function test_download_requires_valid_signature(): void
    {
        $this->get('/api/reports/monthly/download?month=2026-11&format=csv')->assertForbidden();
    }

    public function test_signed_link_downloads_csv_and_pdf(): void
    {
        $csvUrl = $this->getJson('/api/reports/monthly/link?month=2026-11&format=csv')->assertOk()->json('url');
        $csv = $this->get($csvUrl)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $body = $csv->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('Kasım 2026', $body);
        $this->assertStringContainsString('Ahmet Yılmaz', $body);

        $pdfUrl = $this->getJson('/api/reports/monthly/link?month=2026-11&format=pdf')->json('url');
        $pdf = $this->get($pdfUrl)->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_link_expires(): void
    {
        $url = $this->getJson('/api/reports/monthly/link?format=csv')->json('url');

        Carbon::setTestNow(now()->addMinutes(11));

        $this->get($url)->assertForbidden();
    }
}
