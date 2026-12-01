<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs via the cPanel cron `php artisan schedule:run` every minute (see DEPLOY.md).
// Back up first, then pull the live site's Supabase data (until go-live; SUPABASE_AUTO_SYNC=false stops it).
Schedule::command('db:backup')->dailyAt('02:45')->timezone('Asia/Kolkata');
Schedule::command('supabase:sync --write --scheduled')
    ->dailyAt('03:00')->timezone('Asia/Kolkata')
    ->withoutOverlapping()
    ->when(fn () => config('services.supabase.auto_sync') && \App\Services\People\SupabaseSync::configured() && ! \App\Services\Site\GoLive::isLive());

// After each deploy (the workflow uploads a new deploy-stamp.json): back up, migrate, refresh caches, build
// Dhyana Mitra's library the first time. DEPLOY_AUTO_APPLY=false returns to the manual cPanel commands.
Schedule::command('deploy:apply')->everyMinute()->withoutOverlapping()
    ->when(fn () => (bool) config('deploy.auto_apply', env('DEPLOY_AUTO_APPLY', true)));

// Dhyana Mitra's meaning search: give new passages their vectors and refresh the index (a few minutes after a
// library change; picks up where it stopped). Only with a Gemini key (Admin → Settings → Advanced).
Schedule::command('mitra:embed --budget=200')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => \App\Services\Mitra\Embeddings::configured());

Artisan::command('mitra:embed {--budget=600 : Stop after this many seconds (run again to continue)}', function () {
    if (! \App\Services\Mitra\Embeddings::configured()) {
        $this->warn('No Gemini API key (Admin → Settings → Advanced, or GEMINI_API_KEY): meaning search is off.');

        return 0;
    }
    $r = \App\Services\Mitra\Embeddings::build((int) $this->option('budget'), fn ($m) => $this->line('  '.$m));
    $this->info("Passages: {$r['passages']} · newly embedded: {$r['embedded']} · still to do: {$r['missing']}".($r['rebuilt'] ? ' · index rebuilt' : ''));

    return 0;
})->purpose("Build Dhyana Mitra's meaning-search index (Gemini embeddings)");

// Dhyana Mitra's automatic checker: reads each new answer against its passages in the background (see AnswerChecker).
Schedule::command('mitra:check')->everyMinute()->withoutOverlapping(10)
    ->when(fn () => (bool) config('mitra.auto_check') && config('mitra.llm') !== 'fake');

Artisan::command('mitra:check {--limit= : Answers to check this run}', function () {
    $r = \App\Services\Mitra\AnswerChecker::run($this->option('limit') !== null ? (int) $this->option('limit') : null);
    $this->info("Checked {$r['checked']}: {$r['good']} good, {$r['improved']} improved, {$r['partial']} flagged for the team, {$r['wrong']} hidden.");

    return 0;
})->purpose("Check Dhyana Mitra's new answers against Sir's passages (runs every minute)");

// Dhyana Mitra's nightly topic check (2:13 am India time): asks every topic in database/mitra/topics.txt and records
// the ones that got no answer, for Admin → Dhyana Mitra. Stored answers are reused, so most nights cost almost nothing.
Schedule::command('mitra:topics')->dailyAt('02:13')->timezone('Asia/Kolkata')->withoutOverlapping(120)
    ->when(fn () => \App\Services\Mitra\Mitra::enabled() && config('mitra.llm') !== 'fake');

Artisan::command('mitra:topics', function () {
    $r = \App\Services\Mitra\TopicCheck::run(fn ($m) => $this->line('  '.$m));
    $this->info("Topic check: {$r['answered']} of {$r['total']} answered.");

    return 0;
})->purpose('Ask Dhyana Mitra every topic in database/mitra/topics.txt and record the ones without an answer');

// Dhyana Mitra's word index: filled after a deploy or ingest (a no-op once complete).
Schedule::command('mitra:terms')->everyFiveMinutes()->withoutOverlapping(30)
    ->when(fn () => \Illuminate\Support\Facades\Schema::hasTable('mitra_terms') && ! \App\Services\Mitra\Terms::ready());

Artisan::command('mitra:terms', function () {
    $n = \App\Services\Mitra\Terms::sync(fn ($m) => $this->line('  '.$m));
    $this->info("Word index: {$n} passages indexed.");

    return 0;
})->purpose("Build Dhyana Mitra's word index (runs by itself after a deploy)");

// Send queued emails (bulk replies from the support desk) — shared hosting has no long-running worker.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();

// Go live at the time picked in Admin → Go live (checked every minute; also the scheduler heartbeat it shows).
Schedule::command('site:go-live --due')->everyMinute()->withoutOverlapping();

// Grievance cell: each morning, remind the grievance chief of grievances still open (nothing on days with none).
Schedule::command('grievances:remind')->dailyAt('08:40')->timezone('Asia/Kolkata');

Artisan::command('grievances:remind', function () {
    $n = \App\Services\Support\GrievanceDesk::remindChief();
    $this->info($n ? "Reminded the grievance chief of {$n} open grievance(s)." : 'No open grievances (or no chief email): nothing sent.');
})->purpose('Email the grievance chief a list of open grievances (runs daily)');

// The Meditation page's "Short clips" (and their topic playlists): read the YouTube channel once a day.
Schedule::command('youtube:refresh')->dailyAt('06:10')->timezone('Asia/Kolkata');

Artisan::command('youtube:refresh', function () {
    $feed = \App\Services\Content\YouTubeFeed::refresh();
    $this->info(count($feed['items']).' Shorts saved'.(isset($feed['fetched_at']) ? ' (read '.$feed['fetched_at'].')' : '').'.');
    foreach (\App\Services\Content\YouTubeFeed::topics(true) as $topic) {
        $this->info("Topic \"{$topic['title']}\": ".count($topic['items']).' videos.');
    }
})->purpose('Read the latest Shorts and the topic playlists from the YouTube channel (runs daily)');

// Video testimonials the team drops into the Google Drive folder → draft testimonials, once a day.
Schedule::command('testimonials:drive-import')->dailyAt('06:20')->timezone('Asia/Kolkata')
    ->withoutOverlapping()
    ->when(fn () => \App\Services\Content\DriveTestimonials::configured() && \App\Services\Content\DriveTestimonials::ready());

Artisan::command('testimonials:drive-import', function () {
    $report = \App\Services\Content\DriveTestimonials::import();
    foreach ($report['imported'] as $name) {
        $this->line('  + '.$name);
    }
    foreach ($report['skipped'] as $why) {
        $this->warn('  · skipped '.$why);
    }
    $this->info(count($report['imported']).' new video(s) added as draft testimonials.');
})->purpose('Copy new videos from the Google Drive testimonials folder (runs daily)');

Artisan::command('site:go-live {--now : Switch to the new site now} {--due : Switch only if the scheduled time has come} {--rollback : Put the old site back} {--check : Only show the checklist}', function () {
    $live = \App\Services\Site\GoLive::class;
    try {
        if ($this->option('due')) {
            foreach ($live::runIfDue() ?? [] as $step) {
                $this->line($step);
            }

            return 0;
        }
        if ($this->option('rollback')) {
            $live::rollback('artisan');
            $this->info('Rolled back — the old site is live again.');

            return 0;
        }
        if ($this->option('now')) {
            foreach ($live::goLive('artisan') as $step) {
                $this->line($step);
            }
            $this->info('The new site is live.');

            return 0;
        }
    } catch (\Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->line('Status: '.$live::state()['status']);
    foreach ($live::checks() as $c) {
        $this->line(($c['ok'] ? '  ✓ ' : ($c['blocking'] ? '  ✗ ' : '  ! ')).$c['label'].' — '.$c['detail']);
    }
    $this->line('Run with --now to switch, --rollback to undo.');

    return 0;
})->purpose('Make the new app the main goldenagewisdom.org site (or roll back)');

// Store every page's full copy (defaults + any admin edits) in the database, so the DB alone
// holds the site's content. Never overwrites an admin edit; only fills keys the DB lacks.
Artisan::command('site-content:sync', function () {
    foreach (\App\Models\Site\SiteContent::PAGES as $page) {
        $row = \App\Models\Site\SiteContent::firstOrNew(['page' => $page]);
        $before = $row->data ?? [];
        $merged = \App\Models\Site\SiteContent::merged($page, $row->exists ? $row : null);
        if ($row->exists && $merged == $before) {
            $this->line("{$page}: up to date");
            continue;
        }
        $row->data = $merged;
        $row->save();
        $added = count(array_diff_key($merged, $before));
        $this->info("{$page}: stored ({$added} default keys added)");
    }
})->purpose('Copy all site page copy into the database (fills missing keys, keeps admin edits)');

// Remove what the previous public site left in the database: CMS sections seeded for it on the
// built-in pages (shown in admin as "Old site only") and the unused `page_contents` table.
// Dry run by default; pass --force to delete. Cannot be undone — take a backup first (db:backup).
Artisan::command('cms:delete-old-site {--force : Actually delete}', function () {
    $old = \App\Models\Cms\PageSection::query()
        ->whereHas('page', fn ($q) => $q->where('is_builtin', true))
        ->where('created_at', '<', \App\Models\Cms\Page::SITE_SECTIONS_SINCE);
    $sections = (clone $old)->count();
    $legacyRows = \Illuminate\Support\Facades\Schema::hasTable('page_contents')
        ? \Illuminate\Support\Facades\DB::table('page_contents')->count() : null;

    $this->line("Old-site CMS sections on built-in pages: {$sections}");
    $this->line('Legacy page_contents table: '.($legacyRows === null ? 'already gone' : "{$legacyRows} rows"));

    if (! $this->option('force')) {
        $this->warn('Dry run — nothing deleted. Run again with --force to delete (take a backup first: php artisan db:backup).');

        return;
    }

    $old->get()->each->delete(); // section content goes with it (cascade)
    \Illuminate\Support\Facades\Schema::dropIfExists('page_contents');
    $this->info("Deleted {$sections} old-site sections and the page_contents table.");
})->purpose('Delete the previous site\'s CMS sections and legacy content table (dry run unless --force)');

Artisan::command('supabase:sync {--write : Save the changes (default is a dry run)} {--from= : Folder of exported members.json/.csv, volunteers…, instead of the Supabase API} {--only=* : Only these tables} {--scheduled : Run by the daily schedule}', function () {
    $from = $this->option('from');
    if (! $from && ! \App\Services\People\SupabaseSync::configured()) {
        $this->error('Set SUPABASE_URL and SUPABASE_SERVICE_KEY in .env, or pass --from=<folder of exports>.');

        return 1;
    }
    $cache = \Illuminate\Support\Facades\Cache::store();
    try {
        $report = (new \App\Services\People\SupabaseSync($from ?: null))->run(! $this->option('write'), $this->option('only') ?: null);
    } catch (\Throwable $e) {
        report($e);
        // Shown on Admin → People → Data sync so a failed nightly run doesn't go unnoticed.
        $cache->forever(\App\Http\Controllers\Api\Admin\People\DataSyncController::ERROR_KEY, [
            'at' => now()->toIso8601String(),
            'message' => \Illuminate\Support\Str::limit(strtok($e->getMessage(), "\n"), 240),
        ]);
        $this->error('Sync failed — nothing was saved. '.$e->getMessage());

        return 1;
    }

    $this->table(['Table', 'Rows', 'Created', 'Updated', 'Unchanged', 'Skipped'], collect($report['counts'])
        ->map(fn ($c, $t) => [$t, $c['rows'], $c['created'], $c['updated'], $c['unchanged'], $c['skipped']])->values()->all());
    foreach ($report['notes'] as $note) {
        $this->line('  · '.$note);
    }
    if ($report['dry_run']) {
        $this->warn('Dry run — nothing saved. Run again with --write to apply.');
    } else {
        $cache->forever(\App\Http\Controllers\Api\Admin\People\DataSyncController::CACHE_KEY, $report + ['by' => $this->option('scheduled') ? 'daily schedule' : 'artisan']);
        $cache->forget(\App\Http\Controllers\Api\Admin\People\DataSyncController::ERROR_KEY);
        $this->info('Saved. Safe to run again any time — nothing is duplicated.');
    }

    return 0;
})->purpose('Copy members, volunteers, practice, journal and support-desk data from the live Supabase');
