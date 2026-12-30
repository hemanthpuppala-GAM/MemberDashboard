<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cities and events proposed by approved volunteers (admin approves each one), and the people who register. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('volunteer_cities')) {
            Schema::create('volunteer_cities', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 120)->unique();
                $table->string('name', 80);
                $table->string('country', 80);
                $table->text('about')->nullable();
                $table->string('whatsapp_url', 300)->nullable(); // the city's group: shown to signed-in members
                $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete(); // who opened it (null = the team)
                $table->string('note', 1000)->nullable();
                $table->string('admin_note', 1000)->nullable();
                $table->string('status', 20)->default('pending'); // pending | approved | declined
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('volunteer_events')) {
            Schema::create('volunteer_events', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete(); // the volunteer who hosts it
                $table->string('host_name', 120);
                $table->string('title', 140);
                $table->string('type', 20); // meditation | gathering | workshop | other
                $table->string('mode', 20); // online | in_person | both
                $table->text('description');
                $table->dateTime('starts_at'); // UTC
                $table->dateTime('ends_at');
                $table->date('repeat_until')->nullable(); // set = the same weekday and time every week, up to this date
                $table->string('timezone', 60);
                $table->string('language', 80)->nullable();
                $table->string('venue', 160)->nullable();   // public
                $table->foreignId('city_id')->nullable()->constrained('volunteer_cities')->nullOnDelete();
                $table->string('city', 100)->nullable();    // public (the city's name)
                $table->string('address', 300)->nullable(); // only for people who registered
                $table->string('map_url', 500)->nullable();
                $table->string('join_url', 500)->nullable();
                $table->string('bring', 300)->nullable();
                $table->unsignedInteger('capacity')->nullable(); // null = no limit
                $table->string('contact_phone', 30);
                $table->string('whatsapp_url', 300)->nullable();
                $table->string('note', 1000)->nullable();       // volunteer → admin
                $table->string('admin_note', 1000)->nullable(); // admin → volunteer
                $table->string('status', 20)->default('pending'); // pending | changes | approved | declined | cancelled
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'starts_at']);
            });
        }

        if (! Schema::hasTable('volunteer_event_registrations')) {
            Schema::create('volunteer_event_registrations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('volunteer_event_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('email', 190);
                $table->string('phone', 30);
                $table->string('city', 100)->nullable();
                $table->unsignedTinyInteger('people')->default(1);
                $table->string('token', 40)->unique(); // opens the join details from their email
                $table->timestamps();
                $table->unique(['volunteer_event_id', 'email'], 'volunteer_event_email_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('volunteer_event_registrations');
        Schema::dropIfExists('volunteer_events');
        Schema::dropIfExists('volunteer_cities');
    }
};
