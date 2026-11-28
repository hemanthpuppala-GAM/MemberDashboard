<?php

namespace App\Console\Commands;

use App\Services\Mitra\Ingest;
use Illuminate\Console\Command;

/** Builds Dhyana Mitra's talk library from the transcripts + Q&A sheet in database/mitra (or --path). */
class MitraIngest extends Command
{
    protected $signature = 'mitra:ingest {--path= : Folder with transcripts/*.json, qa.csv and videos.json (default: database/mitra)} {--quiet-videos : Only print the totals}';

    protected $description = 'Read the YouTube transcripts and the team\'s Q&A sheet into Dhyana Mitra\'s searchable passages';

    public function handle(): int
    {
        $path = rtrim((string) ($this->option('path') ?: config('mitra.library_path')), '/');
        if (! is_dir($path)) {
            $this->error("No such folder: {$path}");

            return self::FAILURE;
        }
        $this->info("Reading {$path} …");
        $stats = Ingest::run($path, $this->option('quiet-videos') ? null : fn (string $m) => $this->line('  '.$m));
        $this->info("Videos: {$stats['videos']} · transcript passages: {$stats['chunks']} · Q&A rows: {$stats['qa']}".($stats['skipped'] ? ' · skipped: '.implode(', ', $stats['skipped']) : ''));
        $this->line('Only videos marked "included" are searched (Admin → Dhyana Mitra → Talks, or database/mitra/videos.json).');

        return self::SUCCESS;
    }
}
