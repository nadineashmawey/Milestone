<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** NFR-47 and NFR-49: what the Admin needs to see that the system is running. Shows only the first line of an error. */
final class SystemHealth
{
    public const HEARTBEAT = 'scheduler:last-run';

    /** @return list<array{label: string, ok: bool, value: string, help: string|null}> */
    public function checks(): array
    {
        return [$this->database(), $this->scheduler(), $this->queue(), $this->backup(), $this->storage(), $this->mail(), $this->assistant()];
    }

    /** @return array{label: string, ok: bool, value: string, help: string|null} */
    private function row(string $label, bool $ok, string $value, ?string $help = null): array
    {
        return ['label' => $label, 'ok' => $ok, 'value' => $value, 'help' => $ok ? null : $help];
    }

    private function database(): array
    {
        try {
            $start = microtime(true);
            DB::select('select 1');

            return $this->row('Database', true, 'Connected, '.max(1, (int) round((microtime(true) - $start) * 1000)).' ms');
        } catch (Throwable $exception) {
            report($exception);

            return $this->row('Database', false, 'Not reachable', 'Check that MySQL is running.');
        }
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT);
        $at = $last ? CarbonImmutable::parse($last) : null;

        return $this->row('Scheduled jobs', $at !== null && $at->greaterThan(now()->subMinutes(5)), $at ? 'Last ran '.$at->diffForHumans() : 'Never ran',
            'Reminders, overdue tasks and backups need “php artisan schedule:run” every minute. See docs/operations.md.');
    }

    private function queue(): array
    {
        $failed = DB::table('failed_jobs')->count();
        $waiting = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $late = $oldest !== null && $oldest < now()->subMinutes(10)->timestamp;

        return $this->row('Background work', $failed === 0 && ! $late, "{$waiting} waiting, {$failed} failed", $late
            ? 'Jobs have waited over 10 minutes. Check that “php artisan queue:work” is running.'
            : 'See them with “php artisan queue:failed” and retry with “php artisan queue:retry all”.');
    }

    private function backup(): array
    {
        $latest = app(DatabaseBackup::class)->latest();

        return $this->row('Database backup', $latest !== null && $latest['at']->greaterThan(now()->subHours(26)), $latest
            ? 'Last one '.$latest['at']->diffForHumans().', '.number_format($latest['size'] / 1048576, 1).' MB'
            : 'No backup yet', 'Run “php artisan db:backup”, then check the scheduled jobs.');
    }

    private function storage(): array
    {
        $free = @disk_free_space(storage_path()) ?: 0;

        return $this->row('Disk space', $free > 2 * 1024 ** 3, number_format($free / 1024 ** 3, 1).' GB free', 'Less than 2 GB left. Uploads and backups may fail.');
    }

    private function assistant(): array
    {
        if (! config('assistant.enabled')) {
            return $this->row('Course assistant', true, 'Turned off');
        }
        $states = DB::table('assistant_sources')->whereNotNull('approved_at')->selectRaw('state, COUNT(*) AS total')->groupBy('state')->pluck('total', 'state');
        $failed = (int) ($states['failed'] ?? 0);

        return $this->row('Course assistant', $failed === 0, (int) ($states['ready'] ?? 0).' documents ready, '.(int) ($states['pending'] ?? 0)." waiting, {$failed} failed",
            'Check that Ollama and Chroma are running. Everything else works without them. See docs/assistant.md.');
    }

    private function mail(): array
    {
        $simulated = in_array(config('mail.default'), ['log', 'array'], true);

        return $this->row('Email', ! $simulated, $simulated ? 'Simulated, nothing is sent' : 'Set up', 'Set MAIL_MAILER to a real mail service before launch.');
    }

    /**
     * The newest errors from the log files: when, how serious and the first line only.
     *
     * @return list<array{at: string, level: string, message: string}>
     */
    public function errors(int $limit = 20): array
    {
        $found = [];
        foreach (array_slice(array_reverse(glob(storage_path('logs/laravel*.log')) ?: []), 0, 3) as $file) {
            $size = (int) filesize($file);
            $text = $size ? (string) file_get_contents($file, offset: max(0, $size - 400_000)) : '';
            preg_match_all('/^\[([^\]]+)\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $text, $lines, PREG_SET_ORDER);
            foreach ($lines as [, $at, $level, $message]) {
                // Query errors repeat the values that were being saved, so everything from the SQL on is dropped.
                $message = (string) preg_replace(['/ \{".*$/', '/ \((Connection|SQL):.*$/'], '', $message);
                $found[] = ['at' => $at, 'level' => ucfirst(strtolower($level)), 'message' => mb_strimwidth($message, 0, 200, '…')];
            }
        }
        usort($found, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return array_slice($found, 0, $limit);
    }
}
