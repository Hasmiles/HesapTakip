<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tek seferlik geçiş komutu.
 *
 * Uygulama eskiden UTC saat diliminde çalışıyordu; kayıt saatleri UTC olarak
 * yazıldı. Artık Europe/Istanbul kullanılıyor. Bu komut eski kayıtların
 * saatlerini 3 saat ileri alır ki örneğin 09:00'da yazılan adisyon 06:00
 * görünmesin ve gece yarısına yakın kayıtlar yanlış güne düşmesin.
 *
 * Sadece BİR KEZ çalıştırılmalı. Komut çalıştığını bir işaret dosyasına
 * yazar ve ikinci kez çalışmayı reddeder.
 */
class ShiftUtcToIstanbulCommand extends Command
{
    protected $signature = 'hesap:shift-utc-to-istanbul
        {--before= : Sadece bu tarih-saatten (UTC) önce yazılmış kayıtları kaydır, ör. "2026-11-16 00:00:00"}
        {--dry-run : Sadece kaç kayıt etkileneceğini göster}';

    protected $description = 'Eski UTC kayıt saatlerini İstanbul saatine çevirir (tek seferlik)';

    /** Tablo => kaydırılacak datetime kolonları */
    private const COLUMNS = [
        'debts' => ['date', 'created_at', 'updated_at'],
        'debt_items' => ['created_at', 'updated_at'],
        'payments' => ['date', 'created_at', 'updated_at'],
        'expenses' => ['date', 'created_at', 'updated_at'],
        'incomes' => ['date', 'created_at', 'updated_at'],
        'material_transactions' => ['date', 'created_at', 'updated_at'],
        'customers' => ['created_at', 'updated_at'],
        'products' => ['created_at', 'updated_at'],
        'bills' => ['created_at', 'updated_at'],
        'general_payments' => ['created_at', 'updated_at'],
        'material_accounts' => ['created_at', 'updated_at'],
        'daily_safes' => ['created_at', 'updated_at'],
    ];

    public function handle(): int
    {
        $marker = storage_path('app/.shifted-utc-to-istanbul');

        if (file_exists($marker)) {
            $this->error('Bu komut daha önce çalıştırılmış (' . trim(file_get_contents($marker)) . '). İkinci kez çalıştırılmaz.');

            return self::FAILURE;
        }

        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            $this->error('Bu komut MySQL içindir.');

            return self::FAILURE;
        }

        $before = $this->option('before');
        $dry = (bool) $this->option('dry-run');

        $rows = [];
        foreach (self::COLUMNS as $table => $columns) {
            $query = DB::table($table);
            if ($before) {
                $query->where('created_at', '<', $before);
            }
            $rows[] = [$table, $query->count(), implode(', ', $columns)];
        }

        $this->table(['Tablo', 'Kayıt', 'Kolonlar'], $rows);

        if ($dry) {
            $this->info('Deneme modu: hiçbir şey değiştirilmedi.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Yukarıdaki kayıtların saatleri 3 saat ileri alınacak. Önce yedek aldın mı? Devam edilsin mi?')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($before) {
            foreach (self::COLUMNS as $table => $columns) {
                $sets = implode(', ', array_map(
                    fn ($c) => "`{$c}` = CASE WHEN `{$c}` IS NULL THEN NULL ELSE DATE_ADD(`{$c}`, INTERVAL 3 HOUR) END",
                    $columns
                ));
                $sql = "UPDATE `{$table}` SET {$sets}";
                $bindings = [];
                if ($before) {
                    $sql .= ' WHERE `created_at` < ?';
                    $bindings[] = $before;
                }
                DB::update($sql, $bindings);
            }
        });

        file_put_contents($marker, now()->toDateTimeString());
        $this->info('Kayıt saatleri İstanbul saatine çevrildi.');

        return self::SUCCESS;
    }
}
