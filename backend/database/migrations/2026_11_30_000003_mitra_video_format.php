<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a talk sits on the channel: video (edited upload) | stream (past live stream, rawer) | short. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_videos', function (Blueprint $table) {
            $table->string('format', 8)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('mitra_videos', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
