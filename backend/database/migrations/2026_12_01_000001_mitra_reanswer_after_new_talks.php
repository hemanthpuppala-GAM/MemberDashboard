<?php

use Illuminate\Database\Migrations\Migration;

/**
 * 23 talks were added (incl. Guruji's karma and RAS talks): answers written before they were searchable, and not approved by
 * the team, are written again when next asked (and are not reused for other wordings). Moves the meaning-search
 * "since" mark that Mitra::ask uses for exactly this.
 */
return new class extends Migration
{
    public function up(): void
    {
        $meta = (config('mitra.index_dir') ?: storage_path('app/mitra')).'/vectors.json';
        if (! is_file($meta)) {
            return; // no meaning search yet: nothing stored under the old ranking to refresh
        }
        $m = json_decode((string) file_get_contents($meta), true);
        if (is_array($m)) {
            $m['since'] = now()->toIso8601String();
            file_put_contents($meta, json_encode($m));
        }
    }

    public function down(): void {}
};
