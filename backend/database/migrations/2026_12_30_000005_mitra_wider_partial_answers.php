<?php

use App\Models\Settings\Setting;
use Illuminate\Database\Migrations\Migration;

/** Partial answers now also cover a list or teaching Guruji only touches on: earlier "not in the talks" replies are asked afresh once. */
return new class extends Migration
{
    public function up(): void
    {
        Setting::updateOrCreate(['key' => 'mitra.partial_since'], ['value' => now()->toDateTimeString()]);
    }

    public function down(): void
    {
        Setting::where('key', 'mitra.partial_since')->delete();
    }
};
