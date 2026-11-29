<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dhyana Mitra's search got better: marking the library as changed lets earlier "not in the talks" answers be asked again. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mitra_videos')) {
            DB::table('mitra_videos')->update(['updated_at' => now()]);
        }
    }

    public function down(): void {}
};
