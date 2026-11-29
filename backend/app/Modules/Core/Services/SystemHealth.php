<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/** Operational checks for ICT: each reports ok, warn or fail with a plain explanation. */
class SystemHealth
{
    public const HEARTBEAT_KEY = 'usims:scheduler-heartbeat';

    /** @return array{status: string, checks: array<int, array{name: string, status: string, detail: string}>} */
    public function report(): array
    {
        $checks = [$this->database(), $this->queue(), $this->scheduler(), $this->storage(), $this->backups(), $this->mail(), $this->integrations()];
        $status = collect($checks)->contains('status', 'fail') ? 'fail' : (collect($checks)->contains('status', 'warn') ? 'warn' : 'ok');

        return ['status' => $status, 'checks' => $checks, 'checked_at' => now()->toIso8601String(), 'version' => config('app.version')];
    }

    public function databaseUp(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function database(): array
    {
        if (! $this->databaseUp()) {
            return $this->check('Database', 'fail', 'The database cannot be reached.');
        }
        $applied = DB::table('migrations')->count();

        return $this->check('Database', 'ok', "Connected ({$applied} migrations applied).");
    }

    private function queue(): array
    {
        if (config('queue.default') === 'sync') {
            return $this->check('Queue', 'warn', 'Jobs run inline (QUEUE_CONNECTION=sync). Use database or redis with a worker in production.');
        }
        $failed = DB::table('failed_jobs')->count();
        $waiting = config('queue.default') === 'database' ? DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->timestamp)->count() : 0;
        if ($waiting > 0) {
            return $this->check('Queue', 'fail', "{$waiting} job(s) have waited over 10 minutes. Is the queue worker running?");
        }

        return $this->check('Queue', $failed ? 'warn' : 'ok', $failed ? "{$failed} failed job(s); review with php artisan queue:failed." : 'Worker keeping up; no failed jobs.');
    }

    private function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        if (! $beat) {
            return $this->check('Scheduler', 'warn', 'No scheduler run recorded. Add the cron entry for php artisan schedule:run.');
        }
        $age = now()->diffInMinutes($beat, true);

        return $this->check('Scheduler', $age > 5 ? 'fail' : 'ok', $age > 5 ? sprintf('Last ran %d minutes ago.', $age) : 'Running every minute.');
    }

    private function storage(): array
    {
        $path = storage_path('app');

        return is_writable($path) ? $this->check('Storage', 'ok', 'Uploads directory is writable.') : $this->check('Storage', 'fail', "{$path} is not writable.");
    }

    private function backups(): array
    {
        $dir = config('usims.backup.path');
        $latest = is_dir($dir) ? collect(File::files($dir))->filter(fn ($f) => str_ends_with($f->getFilename(), '.dump'))->sortByDesc(fn ($f) => $f->getMTime())->first() : null;
        if (! $latest) {
            return $this->check('Backups', 'warn', 'No database backup found. Schedule php artisan usims:backup and copy backups off this server.');
        }
        $hours = (int) floor((time() - $latest->getMTime()) / 3600);

        return $this->check('Backups', $hours > 26 ? 'fail' : 'ok', sprintf('Latest %s, %d hour(s) old, %s MB.', $latest->getFilename(), $hours, number_format($latest->getSize() / 1048576, 1)));
    }

    private function mail(): array
    {
        $mailer = config('mail.default');

        return in_array($mailer, ['log', 'array'], true)
            ? $this->check('Email', 'warn', "Mail is written to the {$mailer} driver, not sent. Configure SMTP for production.")
            : $this->check('Email', 'ok', "Sending through {$mailer}.");
    }

    private function integrations(): array
    {
        $missing = [];
        if (! config('services.moodle.url') || ! config('services.moodle.token')) {
            $missing[] = 'Moodle';
        }
        if (! config('services.oidc.issuer')) {
            $missing[] = 'single sign-on';
        }

        return $missing ? $this->check('Integrations', 'warn', 'Not configured: '.implode(', ', $missing).'.') : $this->check('Integrations', 'ok', 'Moodle and single sign-on are configured.');
    }

    private function check(string $name, string $status, string $detail): array
    {
        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }
}
