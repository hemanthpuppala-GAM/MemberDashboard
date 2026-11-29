<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dhyana Mitra's automatic checker: its verdict on each answer (status "checked" when it passes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->string('check_verdict', 12)->nullable(); // good | improved | partial | wrong
            $table->text('check_note')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->index(['checked_at', 'found']);
        });
    }

    public function down(): void
    {
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->dropIndex(['checked_at', 'found']);
            $table->dropColumn(['check_verdict', 'check_note', 'checked_at']);
        });
    }
};
