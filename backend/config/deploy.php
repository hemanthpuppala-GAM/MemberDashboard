<?php

/*
 * Auto-apply after a deploy. The deploy workflow writes deploy-stamp.json next to artisan; the scheduler
 * (cPanel cron, every minute) runs `deploy:apply` which, when the stamp changes, backs up the database, runs
 * the pending migrations, refreshes the caches and builds Dhyana Mitra's library if it is empty.
 * DEPLOY_AUTO_APPLY=false in .env goes back to running those commands by hand in the cPanel terminal.
 */
return [
    'auto_apply' => (bool) env('DEPLOY_AUTO_APPLY', true),
    'stamp' => base_path('deploy-stamp.json'),
    'applied' => storage_path('app/private/deploy-applied.json'),
    // Artisan commands run after the migrations (set to [] in tests: they write bootstrap/cache files).
    'caches' => ['config:cache', 'route:cache', 'view:cache'],
];
