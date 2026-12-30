<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a teacher leads a guided meditation inside a session (database/mitra/guided.json). It flows and explains
 * nothing, so it is not an answer; the talk before it and the questions after it in the same session are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_chunks', function (Blueprint $table) {
            $table->boolean('guided')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('mitra_chunks', function (Blueprint $table) {
            $table->dropIndex(['guided']);
            $table->dropColumn('guided');
        });
    }
};
