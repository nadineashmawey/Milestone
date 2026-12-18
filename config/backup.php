<?php

// Daily database backups (App\Services\DatabaseBackup). See docs/operations.md.
return [
    'path' => env('BACKUP_PATH', storage_path('app/backups')),
    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
    'mysql' => env('MYSQL_PATH', 'mysql'),
];
