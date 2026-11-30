<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 👎 → "What's wrong?": what members and the team report about an answer, until an admin looks at it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('answer_id')->constrained('mitra_answers')->cascadeOnDelete();
            $table->string('reason', 16); // wrong | missed_point | clip_time | other
            $table->string('note', 500)->nullable();
            $table->string('lang', 8)->nullable();
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->char('visitor', 32)->nullable(); // one-way hash: one report per reason per device
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['answer_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_reports');
    }
};
