<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\MaterialAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Müşteri ve malzeme carisi bakiyelerini hareketlerden yeniden hesaplar.
 *
 * Varsayılan olarak sadece farkları gösterir; `--fix` ile düzeltir.
 */
class RecalcBalancesCommand extends Command
{
    protected $signature = 'hesap:recalc-balances {--fix : Farklı çıkan bakiyeleri düzelt}';

    protected $description = 'Müşteri ve malzeme carisi bakiyelerini hareketlerden yeniden hesaplar';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        $customerDiffs = $this->customerDiffs();
        $materialDiffs = $this->materialDiffs();

        $this->report('Müşteriler', $customerDiffs);
        $this->report('Malzeme carileri', $materialDiffs);

        $total = count($customerDiffs) + count($materialDiffs);

        if ($total === 0) {
            $this->info('Tüm bakiyeler doğru.');

            return self::SUCCESS;
        }

        if (! $fix) {
            $this->warn("{$total} bakiye farklı. Düzeltmek için: php artisan hesap:recalc-balances --fix");

            return self::FAILURE;
        }

        DB::transaction(function () use ($customerDiffs, $materialDiffs) {
            foreach ($customerDiffs as $d) {
                Customer::whereKey($d['id'])->update(['balance' => $d['expected']]);
            }
            foreach ($materialDiffs as $d) {
                MaterialAccount::whereKey($d['id'])->update(['balance' => $d['expected']]);
            }
        });

        $this->info("{$total} bakiye düzeltildi.");

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{id:int, name:string, stored:float, expected:float}>
     */
    private function customerDiffs(): array
    {
        $debts = DB::table('debts')->whereNull('cancelled_at')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as total')
            ->pluck('total', 'customer_id');
        $payments = DB::table('payments')->whereNull('cancelled_at')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(amount) as total')
            ->pluck('total', 'customer_id');

        return Customer::query()->get(['id', 'name', 'balance'])
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'stored' => round((float) $c->balance, 2),
                'expected' => round((float) ($debts[$c->id] ?? 0) - (float) ($payments[$c->id] ?? 0), 2),
            ])
            ->filter(fn ($d) => abs($d['stored'] - $d['expected']) >= 0.005)
            ->values()
            ->all();
    }

    private function materialDiffs(): array
    {
        $signed = DB::table('material_transactions')
            ->groupBy('material_account_id')
            ->selectRaw("material_account_id, SUM(CASE WHEN type = 'purchase' THEN amount WHEN type = 'payment' THEN -amount ELSE 0 END) as total")
            ->pluck('total', 'material_account_id');

        return MaterialAccount::query()->get(['id', 'name', 'balance'])
            ->map(fn (MaterialAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'stored' => round((float) $a->balance, 2),
                'expected' => round((float) ($signed[$a->id] ?? 0), 2),
            ])
            ->filter(fn ($d) => abs($d['stored'] - $d['expected']) >= 0.005)
            ->values()
            ->all();
    }

    private function report(string $title, array $diffs): void
    {
        if ($diffs === []) {
            return;
        }

        $this->line("<comment>{$title}</comment>");
        $this->table(
            ['ID', 'Ad', 'Kayıtlı', 'Olması gereken', 'Fark'],
            array_map(fn ($d) => [
                $d['id'],
                $d['name'],
                number_format($d['stored'], 2, ',', '.'),
                number_format($d['expected'], 2, ',', '.'),
                number_format($d['expected'] - $d['stored'], 2, ',', '.'),
            ], $diffs)
        );
    }
}
