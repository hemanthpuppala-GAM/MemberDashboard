<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Also in Guruji's talks": an answer can point to a second talk (another video) where Guruji also speaks to the
 * question, shown as a link under the clip. Answers written before this have none and are not refreshed for it alone:
 * the refresh mark moves, so unapproved answers are written again (with their "also") when next asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->json('also')->nullable()->after('clip_lang');
        });
        $meta = (config('mitra.index_dir') ?: storage_path('app/mitra')).'/vectors.json';
        if (is_file($meta)) {
            $m = json_decode((string) file_get_contents($meta), true);
            if (is_array($m)) {
                $m['since'] = now()->toIso8601String();
                file_put_contents($meta, json_encode($m));
            }
        }
    }

    public function down(): void
    {
        Schema::table('mitra_answers', fn (Blueprint $table) => $table->dropColumn('also'));
    }
};
