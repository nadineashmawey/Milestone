<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * NFR-21 and NFR-22: a full copy of the database every day, kept for 7 days, and one a week kept for 4 weeks.
 * Uploaded files live in the database, so one file holds everything. BACKUP_PATH should point at another disk.
 */
class DatabaseBackup
{
    public function folder(): string
    {
        return rtrim((string) config('backup.path'), '/\\');
    }

    public function create(): string
    {
        $folder = $this->folder();
        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException('The backup folder could not be created.');
        }
        $sqlite = DB::getDriverName() === 'sqlite';
        $file = $folder.DIRECTORY_SEPARATOR.'milestone-'.now()->format('Y-m-d-His').($sqlite ? '.sqlite' : '.sql');
        $partial = $file.'.partial';

        try {
            if ($sqlite) {
                DB::statement('VACUUM INTO ?', [$partial]);
            } else {
                $db = DB::connection()->getConfig();
                $this->run([config('backup.mysqldump'), ...$this->connection($db), '--single-transaction', '--routines', '--hex-blob',
                    '--no-tablespaces', '--result-file='.$partial, $db['database']], $db);
            }
            clearstatcache();
            if (! is_file($partial) || filesize($partial) === 0) {
                throw new RuntimeException('The backup file is empty.');
            }
            rename($partial, $file);
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }
        $this->prune();

        return $file;
    }

    /** Replaces the whole database with a backup. The db:restore command asks first. */
    public function restore(string $file): void
    {
        if (! is_file($file)) {
            throw new RuntimeException('That backup file does not exist.');
        }
        $db = DB::connection()->getConfig();
        if (DB::getDriverName() === 'sqlite') {
            DB::disconnect();
            if (! copy($file, $db['database'])) {
                throw new RuntimeException('The backup could not be copied back.');
            }

            return;
        }
        $input = fopen($file, 'r');
        try {
            $this->run([config('backup.mysql'), ...$this->connection($db), $db['database']], $db, $input);
        } finally {
            fclose($input);
        }
    }

    /** @return list<array{file: string, at: CarbonImmutable, size: int}> newest first */
    public function all(): array
    {
        $files = array_filter(glob($this->folder().DIRECTORY_SEPARATOR.'milestone-*') ?: [],
            fn (string $file) => preg_match('/^milestone-\d{4}-\d\d-\d\d-\d{6}\.(sql|sqlite)$/', basename($file)));
        $rows = array_map(fn (string $file) => [
            'file' => $file,
            'at' => CarbonImmutable::createFromFormat('Y-m-d-His', substr(basename($file), 10, 17)),
            'size' => (int) filesize($file),
        ], array_values($files));
        usort($rows, fn ($a, $b) => $b['at'] <=> $a['at']);

        return $rows;
    }

    /** @return array{file: string, at: CarbonImmutable, size: int}|null */
    public function latest(): ?array
    {
        return $this->all()[0] ?? null;
    }

    /** Keeps the newest backup of each of the last 7 days that have one, and the newest of each of the last 4 weeks. */
    public function prune(): void
    {
        $days = $weeks = [];
        foreach ($this->all() as $backup) {
            $day = $backup['at']->format('Y-m-d');
            $week = $backup['at']->format('o-W');
            $keep = (! isset($days[$day]) && count($days) < 7) || (! isset($weeks[$week]) && count($weeks) < 4);
            $days[$day] = $weeks[$week] = true;
            if (! $keep) {
                unlink($backup['file']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $db
     * @return list<string>
     */
    private function connection(array $db): array
    {
        return ['--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--default-character-set=utf8mb4'];
    }

    /**
     * The password goes through the environment, so it never shows in the process list.
     *
     * @param  list<string>  $command
     * @param  array<string, mixed>  $db
     */
    private function run(array $command, array $db, mixed $input = null): void
    {
        $process = new Process($command, env: ['MYSQL_PWD' => (string) $db['password']], input: $input, timeout: 3600);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('The database tool failed: '.trim($process->getErrorOutput()));
        }
    }
}
