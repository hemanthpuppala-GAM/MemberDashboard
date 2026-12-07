<?php

use Illuminate\Database\Migrations\Migration;

/**
 * The "Also in Guruji's talks" rule now also counts a talk where Guruji explains the same thing briefly or as part
 * of a wider point. Moves the refresh mark, so unapproved answers are written again under it when next asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        $meta = (config('mitra.index_dir') ?: storage_path('app/mitra')).'/vectors.json';
        if (! is_file($meta)) {
            return;
        }
        $m = json_decode((string) file_get_contents($meta), true);
        if (is_array($m)) {
            $m['since'] = now()->toIso8601String();
            file_put_contents($meta, json_encode($m));
        }
    }

    public function down(): void {}
};
