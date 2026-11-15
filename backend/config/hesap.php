<?php

return [
    'backup' => [
        // mysqldump PATH'te değilse tam yolu, ör. C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe
        'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),
        // Tutulacak yedek sayısı
        'keep' => (int) env('BACKUP_KEEP', 14),
    ],
];
