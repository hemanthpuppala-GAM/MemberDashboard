<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dhyana Mitra's meaning search: one vector per passage text, keyed by a hash of the text (and the model), so a
 * re-ingest reuses every vector whose passage did not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_embeddings', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 40)->unique();
            $table->binary('vector');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_embeddings');
    }
};
