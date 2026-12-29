<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who is speaking, passage by passage: one live session can have Guruji, Master Sreedhar, a guest and members in it.
 * Only the teachers' passages are searched, and every clip carries its speaker's name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_chunks', function (Blueprint $table) {
            $table->string('speaker', 10)->default('sir')->index(); // sir | sreedhar | other
        });
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->string('clip_speaker', 10)->default('sir')->after('clip_lang');
        });
    }

    public function down(): void
    {
        Schema::table('mitra_chunks', function (Blueprint $table) {
            $table->dropIndex(['speaker']);
            $table->dropColumn('speaker');
        });
        Schema::table('mitra_answers', fn (Blueprint $table) => $table->dropColumn('clip_speaker'));
    }
};
