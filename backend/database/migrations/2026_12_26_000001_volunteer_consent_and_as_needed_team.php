<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Volunteer form: a consent tick (stored as the time it was given) and an "Anything else / as needed" team
 * for people who would help wherever they are needed.
 */
return new class extends Migration
{
    public const SLUG = 'as-needed';

    public function up(): void
    {
        if (! Schema::hasColumn('volunteer_applications', 'consented_at')) {
            Schema::table('volunteer_applications', function (Blueprint $table) {
                $table->timestamp('consented_at')->nullable()->after('notes');
            });
        }

        if (! DB::table('volunteer_categories')->where('slug', self::SLUG)->exists()) {
            DB::table('volunteer_categories')->insert([
                'name' => 'Anything else — as needed',
                'slug' => self::SLUG,
                'description' => 'Happy to help wherever a hand is needed. Tell us in the note what you are good at.',
                'is_active' => true,
                'sort_order' => (int) DB::table('volunteer_categories')->max('sort_order') + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('volunteer_categories')->where('slug', self::SLUG)->delete();
        if (Schema::hasColumn('volunteer_applications', 'consented_at')) {
            Schema::table('volunteer_applications', function (Blueprint $table) {
                $table->dropColumn('consented_at');
            });
        }
    }
};
