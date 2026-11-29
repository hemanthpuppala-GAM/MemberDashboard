<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dhyana Mitra reuses an answer when a new question means the same thing: each answer keeps its question's
 * meaning vector, and each other wording that was matched to it is kept as an alias (so it is served at once
 * next time, and the team can see every way a question was asked).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->binary('q_vector')->nullable();
        });
        Schema::create('mitra_answer_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('answer_id')->constrained('mitra_answers')->cascadeOnDelete();
            $table->string('question', 500);
            $table->string('question_norm', 190);
            $table->string('lang', 8);
            $table->string('script', 8);
            $table->float('similarity');
            $table->unsignedInteger('asks')->default(1);
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->timestamp('rejected_at')->nullable(); // the team said "not the same question": never matched again
            $table->timestamps();
            $table->unique(['question_norm', 'lang', 'script']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_answer_aliases');
        Schema::table('mitra_answers', function (Blueprint $table) {
            $table->dropColumn('q_vector');
        });
    }
};
