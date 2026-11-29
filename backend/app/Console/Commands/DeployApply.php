<?php

namespace App\Console\Commands;

use App\Models\Mitra\MitraVideo;
use App\Models\Reports\ActivityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The server-side half of a deploy. The workflow uploads the files and a new deploy-stamp.json; this command
 * (run by the scheduler every minute, or by hand) notices the new stamp and does what used to be typed in the
 * cPanel terminal: back up the database, migrate, refresh the caches, build Dhyana Mitra's library once.
 */
class DeployApply extends Command
{
    protected $signature = 'deploy:apply {--force : Run the steps even if this deploy was already applied}';

    protected $description = 'Apply a freshly deployed build: database backup, pending migrations, caches, Dhyana Mitra library';

    public function handle(): int
    {
        $stampPath = (string) (config('deploy.stamp') ?: base_path('deploy-stamp.json'));
        $appliedPath = (string) (config('deploy.applied') ?: storage_path('app/private/deploy-applied.json'));
        if (! is_file($stampPath)) {
            $this->line('No deploy stamp found: nothing to apply.');

            return self::SUCCESS;
        }
        $raw = (string) file_get_contents($stampPath);
        $stamp = json_decode($raw, true);
        $sha = is_array($stamp) && ! empty($stamp['sha']) ? (string) $stamp['sha'] : md5($raw);
        $applied = is_file($appliedPath) ? json_decode((string) file_get_contents($appliedPath), true) : null;
        $libraryNow = is_dir((string) (config('mitra.library_path') ?: database_path('mitra'))) ? self::libraryHash((string) (config('mitra.library_path') ?: database_path('mitra'))) : null;
        if (! $this->option('force') && is_array($applied) && ($applied['sha'] ?? null) === $sha && ($applied['library'] ?? null) === $libraryNow) {
            $this->line("Deploy {$sha} is already applied.");

            return self::SUCCESS;
        }

        $this->info('Applying deploy '.substr($sha, 0, 12).' …');
        $steps = [];
        $ok = true;

        // 1. Backup first (mysqldump; skipped on other drivers), so a bad migration can be undone.
        $steps['backup'] = $this->artisan('db:backup', [], false);

        // 2. Pending migrations.
        $steps['migrate'] = $this->artisan('migrate', ['--force' => true]);
        if (! str_starts_with($steps['migrate'], 'ok')) {
            $ok = false;
        }

        // 3. Caches, so new routes and config are live.
        foreach ((array) (config('deploy.caches') ?? ['config:cache', 'route:cache', 'view:cache']) as $cmd) {
            $steps[$cmd] = $this->artisan($cmd);
            if (! str_starts_with($steps[$cmd], 'ok')) {
                $ok = false;
            }
        }

        // 4. Dhyana Mitra's library: built the first time, and rebuilt whenever the deployed library files changed.
        $library = (string) (config('mitra.library_path') ?: database_path('mitra'));
        $libraryHash = is_dir($library) ? self::libraryHash($library) : null;
        $libraryChanged = $libraryHash !== null && $libraryHash !== ($applied['library'] ?? null);
        if (Schema::hasTable('mitra_videos') && is_dir($library) && (MitraVideo::count() === 0 || $libraryChanged)) {
            $steps['mitra:ingest'] = $this->artisan('mitra:ingest', ['--path' => $library, '--quiet-videos' => true]);
        } else {
            $steps['mitra:ingest'] = 'skipped (library unchanged)';
        }

        $record = ['sha' => $sha, 'applied_at' => Carbon::now()->toIso8601String(), 'ok' => $ok, 'steps' => $steps, 'stamp' => is_array($stamp) ? $stamp : null, 'library' => $libraryHash];
        @mkdir(dirname($appliedPath), 0775, true);
        file_put_contents($appliedPath, json_encode($record, JSON_PRETTY_PRINT));

        try {
            ActivityLog::create(['user_id' => null, 'action' => $ok ? 'applied deploy' : 'deploy apply failed', 'target_type' => 'Deploy', 'target_id' => null, 'meta' => ['sha' => $sha, 'steps' => $steps], 'ip_address' => null]);
        } catch (\Throwable $e) {
            Log::warning('deploy:apply could not write the activity log: '.$e->getMessage());
        }
        Log::{$ok ? 'info' : 'error'}('deploy:apply '.($ok ? 'applied' : 'FAILED').' '.$sha, $steps);

        foreach ($steps as $name => $result) {
            $this->line("  {$name}: {$result}");
        }
        $this->{$ok ? 'info' : 'error'}($ok ? 'Deploy applied.' : 'Deploy applied with errors: see storage/logs/laravel.log.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Fingerprint of the library folder (file names and sizes): a new transcript or Q&A sheet changes it. */
    public static function libraryHash(string $dir): string
    {
        $parts = [];
        foreach (array_merge(glob("{$dir}/transcripts/*.json") ?: [], glob("{$dir}/*.csv") ?: [], glob("{$dir}/*.json") ?: []) as $f) {
            $parts[] = basename($f).':'.filesize($f);
        }
        sort($parts);

        return md5(implode('|', $parts));
    }

    /** Runs one artisan command and returns "ok: <last line>" or "failed: <output>" (never throws). */
    private function artisan(string $command, array $args = [], bool $required = true): string
    {
        try {
            $code = Artisan::call($command, $args);
            $out = trim(preg_replace('/\s+/', ' ', Artisan::output()) ?? '');
            $out = mb_substr($out, 0, 300);
            if ($code === 0) {
                return 'ok'.($out !== '' ? ': '.$out : '');
            }

            return ($required ? 'failed' : 'skipped').($out !== '' ? ': '.$out : " (exit {$code})");
        } catch (\Throwable $e) {
            return ($required ? 'failed' : 'skipped').': '.mb_substr($e->getMessage(), 0, 300);
        }
    }
}
