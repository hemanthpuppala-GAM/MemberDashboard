<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Word of mouth counts people, not page loads: each share link remembers which devices opened it (a one-way hash,
 * never the address itself), so reopening a link or a sharer checking their own does not count twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_shares', function (Blueprint $table) {
            $table->unsignedInteger('unique_opens')->default(0)->after('opens');
        });
        DB::table('mitra_shares')->update(['unique_opens' => DB::raw('opens')]); // best estimate for older links
        Schema::create('mitra_share_views', function (Blueprint $table) {
            $table->foreignId('share_id')->constrained('mitra_shares')->cascadeOnDelete();
            $table->char('visitor', 32);
            $table->timestamp('created_at')->nullable();
            $table->unique(['share_id', 'visitor']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_share_views');
        Schema::table('mitra_shares', function (Blueprint $table) {
            $table->dropColumn('unique_opens');
        });
    }
};
