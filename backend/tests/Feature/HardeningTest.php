<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Support\AdminGuardState;
use App\Support\ProductionEnv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Canlıya hazırlık: hata biçimi, istek sınırı, sağlık, admin imzası,
 * özellik anahtarları, güvenlik başlıkları, ayar kontrolü.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-0123456789abcdef0123456789abcdef';

    protected function tearDown(): void
    {
        AdminGuardState::forget();
        parent::tearDown();
    }

    public function test_login_rate_limit_returns_json_429_with_retry_after(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['username' => 'yok', 'password' => 'yanlis'])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['username' => 'yok', 'password' => 'yanlis'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message']);
    }

    public function test_login_is_also_limited_per_ip_across_usernames(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/auth/login', ['username' => "kisi{$i}", 'password' => 'yanlis'])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['username' => 'baska', 'password' => 'yanlis'])->assertStatus(429);
    }

    public function test_general_api_rate_limit_returns_json_429(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/features')->assertOk();
        }

        $this->getJson('/api/features')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertExactJson(['message' => 'Çok fazla istek gönderildi. Biraz bekleyip tekrar deneyin.']);
    }

    public function test_error_responses_use_json_message_shape(): void
    {
        $this->getJson('/api/customers')->assertStatus(401)->assertExactJson([
            'message' => 'Oturum süresi doldu. Lütfen tekrar giriş yapın.',
        ]);

        $this->getJson('/api/olmayan-adres')->assertStatus(404)->assertExactJson([
            'message' => 'İstenen kayıt ya da adres bulunamadı.',
        ]);

        // Tarayıcıdan (Accept: json olmadan) gelse de api/* JSON döner.
        $this->get('/api/olmayan-adres')->assertStatus(404)->assertJsonStructure(['message']);

        $this->getJson('/api/auth/login')->assertStatus(405)->assertJsonStructure(['message']);
    }

    public function test_server_error_hides_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/boom', fn () => throw new RuntimeException('SQLSTATE[42S02] gizli tablo'));

        $response = $this->getJson('/api/_test/boom', ['X-Request-Id' => 'test-request-123'])
            ->assertStatus(500)
            ->assertExactJson([
                'message' => 'Sunucuda bir hata oluştu. Lütfen tekrar deneyin.',
                'request_id' => 'test-request-123',
            ]);

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }

    public function test_request_id_and_security_headers(): void
    {
        $this->getJson('/api/features', ['X-Request-Id' => 'abc-12345678'])
            ->assertHeader('X-Request-Id', 'abc-12345678')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderMissing('Strict-Transport-Security'); // sadece canlıda

        // Geçersiz kimlik yerine yenisi üretilir
        $id = $this->getJson('/api/features', ['X-Request-Id' => "kötü\nid"])->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
    }

    public function test_health_endpoint(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.cache', true);

        $this->get('/up')->assertOk();
    }

    public function test_admin_routes_reject_unsigned_requests(): void
    {
        config(['admin_api.secret' => null]);
        $this->getJson('/api/internal/admin/health')->assertStatus(503);

        config(['admin_api.secret' => self::SECRET]);
        $this->getJson('/api/internal/admin/health')->assertStatus(401);
        $this->getJson('/api/internal/admin/stats', [
            'X-Admin-Timestamp' => (string) time(),
            'X-Admin-Nonce' => str_repeat('a', 32),
            'X-Admin-Signature' => 'yanlis',
        ])->assertStatus(401);
    }

    public function test_signed_admin_request_returns_stats_cards(): void
    {
        config(['admin_api.secret' => self::SECRET]);
        Customer::create(['name' => 'Ahmet', 'balance' => 0]);

        // get(): gövdesiz istek (getJson gövdeye "[]" yazar, imza gövdeyi de kapsar)
        $this->withHeaders($this->adminHeaders('GET', '/api/internal/admin/stats'))->get('/api/internal/admin/stats')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.cards.5.key', 'customers')
            ->assertJsonPath('data.cards.5.value', 1)
            ->assertJsonCount(7, 'data.series.points');

        // Aynı imza ikinci kez kullanılamaz (replay)
        $headers = $this->adminHeaders('GET', '/api/internal/admin/health');
        $this->withHeaders($headers)->get('/api/internal/admin/health')->assertOk();
        $this->withHeaders($headers)->get('/api/internal/admin/health')->assertStatus(401);
    }

    public function test_admin_maintenance_mode_blocks_public_api(): void
    {
        AdminGuardState::put([], true, 'Bakımdayız');

        $this->getJson('/api/features')->assertStatus(503)->assertJsonPath('maintenance', true);
    }

    public function test_feature_flags_can_be_toggled_and_are_enforced(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/features')->assertOk()->assertJson([
            'reports' => true,
            'cancellations' => true,
            'material_transactions' => true,
        ]);

        $this->artisan('feature:off', ['name' => 'reports'])->assertSuccessful();
        $this->getJson('/api/features')->assertJsonPath('reports', false);
        $this->getJson('/api/reports/monthly')->assertStatus(503)->assertJsonPath('feature', 'reports');

        $this->artisan('feature:on', ['name' => 'reports'])->assertSuccessful();
        $this->getJson('/api/reports/monthly')->assertOk();

        $this->artisan('feature:off', ['name' => 'olmayan'])->assertFailed();
        $this->artisan('feature:list')->assertSuccessful();
    }

    public function test_cancellation_kill_switch_keeps_balance(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'Ahmet', 'balance' => 0]);
        $cay = Product::create(['name' => 'Çay', 'price' => 15]);
        $debt = $this->postJson("/api/customers/{$customer->id}/debts", [
            'items' => [['product_id' => $cay->id, 'quantity' => 2]],
        ])->assertCreated()->json();

        $this->artisan('feature:off', ['name' => 'cancellations']);
        $this->postJson("/api/customers/{$customer->id}/debts/{$debt['id']}/cancel")->assertStatus(503);
        $this->assertSame(30.0, (float) $customer->fresh()->balance);

        $this->artisan('feature:reset', ['name' => 'cancellations']);
        $this->postJson("/api/customers/{$customer->id}/debts/{$debt['id']}/cancel")->assertOk();
        $this->postJson("/api/customers/{$customer->id}/debts/{$debt['id']}/cancel")->assertStatus(422);
        $this->assertSame(0.0, (float) $customer->fresh()->balance);
    }

    public function test_invalid_dates_and_huge_amounts_are_rejected_not_500(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/safe/status?date=bozuk')->assertStatus(422);
        $this->getJson('/api/incomes?date=bozuk')->assertStatus(422);
        $this->getJson('/api/expenses?start_date=bozuk&end_date=x')->assertStatus(422);
        $this->postJson('/api/expenses', ['amount' => 1e15, 'description' => 'x'])->assertStatus(422);

        $bill = $this->postJson('/api/bills', [
            'type' => 'su', 'title' => 'Su', 'amount' => 100, 'due_date' => '2026-12-01',
        ])->assertCreated()->json();
        $this->putJson("/api/bills/{$bill['id']}/pay", ['paid_at' => 'bozuk'])->assertStatus(422);
    }

    public function test_production_env_check(): void
    {
        $testConnection = config('database.default');

        config([
            'app.key' => '',
            'app.debug' => true,
            'app.url' => 'http://localhost',
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'admin_api.secret' => '',
        ]);

        $problems = implode(' ', ProductionEnv::problems());
        foreach (['APP_KEY', 'APP_DEBUG', 'APP_URL', 'DB_PASSWORD', 'DB_USERNAME', 'ADMIN_API_SECRET'] as $key) {
            $this->assertStringContainsString($key, $problems);
        }

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.debug' => false,
            'app.url' => 'https://api.hesap.example.com',
            'app.timezone' => 'Europe/Istanbul',
            'database.connections.mysql.host' => 'mysql',
            'database.connections.mysql.database' => 'hesap',
            'database.connections.mysql.username' => 'hesap',
            'database.connections.mysql.password' => 'guclu-sifre',
            'admin_api.secret' => self::SECRET,
        ]);

        $this->assertSame([], ProductionEnv::problems());
        $this->artisan('hesap:check-env')->assertSuccessful();

        config(['database.default' => $testConnection]); // RefreshDatabase geri alımı için
    }

    private function adminHeaders(string $method, string $uri, string $body = ''): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $payload = implode("\n", [$timestamp, $nonce, $method, $uri, hash('sha256', $body)]);

        return [
            'X-Admin-Timestamp' => $timestamp,
            'X-Admin-Nonce' => $nonce,
            'X-Admin-Signature' => hash_hmac('sha256', $payload, self::SECRET),
        ];
    }
}
