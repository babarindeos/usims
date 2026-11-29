<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/** PostgreSQL custom-format dumps with a restore listing check and age-based pruning. */
class DatabaseBackup
{
    /** @return array{file: string, size: int, tables: int, pruned: int} */
    public function run(): array
    {
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? '') !== 'pgsql') {
            throw new RuntimeException('Backups are supported for PostgreSQL only.');
        }
        $dir = config('usims.backup.path');
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir.'/usims-'.now()->format('Ymd-His').'.dump';
        $env = ['PGPASSWORD' => (string) ($db['password'] ?? '')];
        $dump = new Process(['pg_dump', '--format=custom', '--no-owner', '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'], '--file='.$file, $db['database']], null, $env, null, 3600);
        $dump->mustRun();
        chmod($file, 0600);

        // A dump that pg_restore cannot list is not a backup.
        $list = new Process(['pg_restore', '--list', $file], null, null, null, 600);
        $list->mustRun();
        $tables = substr_count($list->getOutput(), ' TABLE DATA ');
        if ($tables === 0) {
            throw new RuntimeException("The backup {$file} contains no table data.");
        }

        return ['file' => $file, 'size' => filesize($file), 'tables' => $tables, 'pruned' => $this->prune($dir)];
    }

    private function prune(string $dir): int
    {
        $cutoff = now()->subDays(max(1, (int) config('usims.backup.keep_days')))->getTimestamp();
        $old = collect(File::files($dir))->filter(fn ($f) => str_ends_with($f->getFilename(), '.dump') && $f->getMTime() < $cutoff);
        $old->each(fn ($f) => File::delete($f->getPathname()));

        return $old->count();
    }
}
