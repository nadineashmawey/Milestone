<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'db:restore {file? : The backup file; leave it out to pick from a list} {--force : Skip the question}';

    protected $description = 'Replace the whole database with a backup';

    public function handle(DatabaseBackup $backups): int
    {
        $files = array_column($backups->all(), 'file');
        $file = $this->argument('file');
        if (! $file && $files === []) {
            $this->error('There are no backups in '.$backups->folder());

            return self::FAILURE;
        }
        $file ??= $this->choice('Which backup?', $files, 0);
        $database = config('database.connections.'.config('database.default').'.database');
        if (! $this->option('force') && ! $this->confirm('This replaces everything in “'.$database.'” with '.basename($file).'. Continue?')) {
            return self::FAILURE;
        }

        try {
            $backups->restore($file);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Restored '.basename($file).'. Run “php artisan migrate” if the code is newer than the backup.');

        return self::SUCCESS;
    }
}
