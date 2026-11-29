<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dhyana Mitra's word index: every word of every passage, so word search looks words up instead of reading all
 * passages for each search word (that scan took ~4 s on the shared host). Filled by Terms::sync().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_terms', function (Blueprint $table) {
            $table->foreignId('chunk_id')->constrained('mitra_chunks')->cascadeOnDelete();
            $table->string('term', 64);
            $table->index(['term', 'chunk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_terms');
    }
};
