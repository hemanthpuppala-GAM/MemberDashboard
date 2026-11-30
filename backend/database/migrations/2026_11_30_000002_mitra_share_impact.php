<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Word of mouth without the "Pass it on" button:
 * - auto_parent: this share was linked to the link that brought the sharer to Mitra (any answer), not tapped.
 * - askers / plays / subscribes: people who came through this link and then asked their own question, played
 *   Guruji's clip, or tapped Subscribe: once per device per link (mitra_share_actions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra_shares', function (Blueprint $table) {
            $table->boolean('auto_parent')->default(false)->after('parent_id');
            $table->unsignedInteger('askers')->default(0)->after('passes');
            $table->unsignedInteger('plays')->default(0)->after('askers');
            $table->unsignedInteger('subscribes')->default(0)->after('plays');
        });
        Schema::create('mitra_share_actions', function (Blueprint $table) {
            $table->foreignId('share_id')->constrained('mitra_shares')->cascadeOnDelete();
            $table->char('visitor', 32);
            $table->string('action', 12); // ask | play | subscribe
            $table->timestamp('created_at')->nullable();
            $table->unique(['share_id', 'visitor', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_share_actions');
        Schema::table('mitra_shares', function (Blueprint $table) {
            $table->dropColumn(['auto_parent', 'askers', 'plays', 'subscribes']);
        });
    }
};
