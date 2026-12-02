<?php

use App\Models\Engage\Broadcast;
use Illuminate\Database\Migrations\Migration;

/**
 * The live site's pop-up button spaces its letters apart, which breaks Telugu letters; until the next production
 * build carries the fix (site.css .gaw-bc-indic), the Tirupati pop-up's button reads in English only. The Telugu
 * line stays in the card's text. Only changes the row while it still has the original label (a team edit wins).
 */
return new class extends Migration
{
    public function up(): void
    {
        Broadcast::where('title', 'Tirupati Gathering · 20 Dec')->where('cta_label', 'Register free · ఉచిత రిజిస్ట్రేషన్')
            ->update(['cta_label' => 'Register free']);
    }

    public function down(): void {}
};
