<?php

use Illuminate\Database\Migrations\Migration;

/**
 * The first step now treats a bare word ("RAS", "vinayaka") as a question about it, and stored "no answer" replies
 * follow the refresh too: answers and refusals written before this, and not approved by the team, are written again
 * when next asked. Moves the meaning-search "since" mark that Mitra::ask uses for exactly this.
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
