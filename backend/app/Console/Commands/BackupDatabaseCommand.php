<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * MySQL veritabanını mysqldump ile yedekler, gzip'ler ve son N yedeği tutar.
 *
 * Yedekler `storage/app/backups` altına yazılır. Canlıya çıkarken bu klasörün
 * sunucu dışına kopyası için Coolify'ın veritabanı yedeği (S3/R2) kullanılır, bkz. DEPLOY.md.
 *
 * Ayarlar (.env):
 *   BACKUP_MYSQLDUMP_PATH  mysqldump'ın tam yolu (PATH'te değilse)
 *   BACKUP_KEEP            Tutulacak yedek sayısı (varsayılan 14)
 */
class BackupDatabaseCommand extends Command
{
    protected $signature = 'hesap:backup {--keep= : Tutulacak yedek sayısı}';

    protected $description = 'Veritabanını yedekler (storage/app/backups)';

    public function handle(): int
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}");

        if (($db['driver'] ?? null) !== 'mysql' && ($db['driver'] ?? null) !== 'mariadb') {
            $this->error("Yedekleme sadece MySQL/MariaDB için destekleniyor (şu an: {$db['driver']}).");

            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        $file = $dir . DIRECTORY_SEPARATOR . $db['database'] . '-' . now()->format('Y-m-d_His') . '.sql';

        $command = [
            config('hesap.backup.mysqldump_path'),
            '--host=' . $db['host'],
            '--port=' . $db['port'],
            '--user=' . $db['username'],
            '--single-transaction',
            '--quick',
            // Ayrı (root olmayan) DB kullanıcısında PROCESS yetkisi yok; bu olmadan dump hata verir.
            '--no-tablespaces',
            '--routines',
            '--default-character-set=utf8mb4',
            '--result-file=' . $file,
            $db['database'],
        ];

        // Şifre komut satırında görünmesin diye ortam değişkeniyle verilir.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) ($db['password'] ?? '')]);
        $process->setTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            File::delete($file);
            $this->error('Yedek alınamadı: ' . trim($process->getErrorOutput() ?: $process->getOutput()));

            return self::FAILURE;
        }

        $gz = $file . '.gz';
        $in = fopen($file, 'rb');
        $out = gzopen($gz, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1024 * 512));
        }
        fclose($in);
        gzclose($out);
        File::delete($file);

        $this->info('Yedek alındı: ' . $gz . ' (' . number_format(filesize($gz) / 1024, 1, ',', '.') . ' KB)');

        $this->prune($dir, (int) ($this->option('keep') ?? config('hesap.backup.keep')));

        return self::SUCCESS;
    }

    private function prune(string $dir, int $keep): void
    {
        $files = collect(File::glob($dir . DIRECTORY_SEPARATOR . '*.sql.gz'))
            ->sortDesc()
            ->values();

        $files->slice(max($keep, 1))->each(function (string $old) {
            File::delete($old);
            $this->line('Eski yedek silindi: ' . basename($old));
        });
    }
}
