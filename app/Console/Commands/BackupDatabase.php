<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup';

    protected $description = 'Save a full copy of the database, keeping 7 daily and 4 weekly copies';

    public function handle(DatabaseBackup $backups): int
    {
        try {
            $this->info('Saved '.$backups->create());
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
