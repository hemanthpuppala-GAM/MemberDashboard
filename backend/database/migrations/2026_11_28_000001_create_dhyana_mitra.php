<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dhyana Mitra: the talk library (videos → passages), every answer given, and the pass-it-on share chain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_videos', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // YouTube id
            $table->string('title', 250);
            $table->string('url', 120);
            $table->string('language', 8)->default('te'); // what is spoken
            $table->string('kind', 10)->default('auto'); // uploaded | auto captions
            $table->string('type', 12)->default('teaching'); // teaching | practice | experience | event | other
            $table->string('speaker', 10)->default('sir'); // sir | member | mixed | unknown
            $table->boolean('included')->default(true); // searched for answers
            $table->unsignedInteger('duration_s')->default(0);
            $table->unsignedInteger('segments')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('mitra_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained('mitra_videos')->cascadeOnDelete();
            $table->string('code', 20); // video code, denormalised for the answer card
            $table->string('source', 12)->default('transcript'); // transcript | qa
            $table->unsignedInteger('start_s');
            $table->unsignedInteger('end_s');
            $table->string('lang', 8)->default('te');
            $table->text('text'); // what was said, in the spoken language
            $table->text('text_en')->nullable();
            $table->text('question')->nullable(); // qa rows: the question as the team wrote it
            $table->text('answer')->nullable(); // qa rows: the team's one-line answer
            $table->text('search_text'); // lower-cased words searched with LIKE
            $table->index(['video_id', 'start_s']);
            $table->index('source');
        });

        Schema::create('mitra_answers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique(); // public id in links
            $table->text('question'); // as asked (typed or heard)
            $table->string('question_norm', 191); // cache key with lang + script
            $table->text('question_native')->nullable(); // restated cleanly in the asker's language
            $table->text('question_en')->nullable();
            $table->string('lang', 8)->default('en');
            $table->string('script', 8)->default('native'); // native | latin (Telugu typed in English letters)
            $table->boolean('found')->default(false);
            $table->string('reason', 20)->nullable(); // answered | not_in_talks | offtopic | crisis | unclear | cap
            $table->string('category', 12)->nullable(); // wisdom | practice | experience | health | personal
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->json('flags')->nullable(); // {health, personal, crisis}
            $table->text('summary_native')->nullable();
            $table->text('summary_latin')->nullable();
            $table->text('summary_en')->nullable();
            $table->json('captions')->nullable(); // [{t, text}] in the asker's language, t from clip start
            $table->string('clip_video', 20)->nullable();
            $table->unsignedInteger('clip_start')->nullable();
            $table->unsignedInteger('clip_end')->nullable();
            $table->string('clip_title', 250)->nullable();
            $table->string('clip_lang', 8)->nullable();
            $table->json('sources')->nullable(); // chunk ids the model saw
            $table->string('status', 12)->default('new'); // new | approved | hidden
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('up')->default(0);
            $table->unsignedInteger('down')->default(0);
            $table->unsignedInteger('asks')->default(1); // times this answer was served
            $table->unsignedTinyInteger('llm_calls')->default(0);
            $table->string('model', 60)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('ip_hash', 64)->nullable();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->timestamps();
            $table->index(['question_norm', 'lang', 'script']);
            $table->index(['status', 'found']);
            $table->index('created_at');
        });

        Schema::create('mitra_shares', function (Blueprint $table) {
            $table->id();
            $table->string('token', 12)->unique();
            $table->foreignId('answer_id')->constrained('mitra_answers')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('mitra_shares')->nullOnDelete(); // pass-it-on chain
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('sharer_name', 40)->nullable();
            $table->unsignedSmallInteger('hops')->default(1); // 1 = shared by the asker, 2 = passed on once…
            $table->string('channel', 12)->default('link'); // whatsapp | instagram | status | link | qr | native
            $table->string('lang', 8)->default('en');
            $table->unsignedInteger('opens')->default(0);
            $table->unsignedInteger('passes')->default(0);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamps();
            $table->index('member_id');
        });

        Schema::create('mitra_audio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('answer_id')->constrained('mitra_answers')->cascadeOnDelete();
            $table->string('lang', 8);
            $table->string('path', 190);
            $table->unsignedInteger('bytes')->default(0);
            $table->timestamps();
            $table->unique(['answer_id', 'lang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_audio');
        Schema::dropIfExists('mitra_shares');
        Schema::dropIfExists('mitra_answers');
        Schema::dropIfExists('mitra_chunks');
        Schema::dropIfExists('mitra_videos');
    }
};
