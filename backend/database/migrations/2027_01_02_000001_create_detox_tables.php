<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The 41-day detox journey. Encrypted columns are the member's own: no admin screen or API returns them. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('detox_groups')) {
            Schema::create('detox_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->date('starts_on');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('detox_journeys')) {
            Schema::create('detox_journeys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('member_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('group_id')->nullable()->constrained('detox_groups')->nullOnDelete();
                $table->date('starts_on'); // day 1 on the member's own calendar; moves forward after a pause
                $table->string('timezone', 60);
                $table->string('lang', 5)->default('en');
                $table->decimal('meal_hour', 3, 1)->default(11); // meal 1; meal 2 is always 8 hours later
                $table->boolean('doctor_advised')->default(false); // only that advice was needed, never why
                $table->timestamp('consented_at');
                $table->text('letter')->nullable(); // encrypted, sealed until day 41
                $table->date('paused_on')->nullable();
                $table->timestamp('unwell_at')->nullable();
                $table->unsignedTinyInteger('unwell_day')->nullable();
                $table->timestamp('contacted_at')->nullable(); // the team has reached out since unwell_at
                $table->date('jar_made_on')->nullable();
                $table->date('jar_stirred_on')->nullable();
                $table->boolean('jar_in_use')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('detox_days')) {
            Schema::create('detox_days', function (Blueprint $table) {
                $table->id();
                $table->foreignId('journey_id')->constrained('detox_journeys')->cascadeOnDelete();
                $table->unsignedTinyInteger('day');
                $table->json('ticks');   // kanji, m1, m2, fast
                $table->json('rules');   // five 0/1
                $table->json('colours');
                $table->boolean('grown')->default(false);
                $table->text('private')->nullable(); // encrypted: enema, feelings
                $table->timestamps();
                $table->unique(['journey_id', 'day']);
            });
        }

        if (! Schema::hasTable('detox_notes')) {
            Schema::create('detox_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('journey_id')->constrained('detox_journeys')->cascadeOnDelete();
                $table->unsignedTinyInteger('day');
                $table->text('body')->nullable(); // encrypted
                $table->boolean('shared')->default(false); // with the team: the words only, never the photo
                $table->string('photo', 120)->nullable(); // encrypted file on the private disk
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('detox_notes');
        Schema::dropIfExists('detox_days');
        Schema::dropIfExists('detox_journeys');
        Schema::dropIfExists('detox_groups');
    }
};
