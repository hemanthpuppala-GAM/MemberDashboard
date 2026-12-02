<?php

use App\Models\Cms\Event;
use App\Models\Engage\Broadcast;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;

/**
 * The Tirupati gathering (Sun 20 Dec 2026): one published event (Upcoming gatherings, with "Register free" to the
 * organisers' Google form) and one pop-up card on the site, active until the day. Content, added here so it goes
 * live with the deploy; from then on both are ordinary rows the team edits in Admin → Events / Broadcasts.
 * Registration is the Google form; no donation or bank details are shown.
 */
return new class extends Migration
{
    private const FORM = 'https://script.google.com/macros/s/AKfycbyNtB5CEpiVBYJcjzggi5C5IWky9oSvOmjfM7i4ODZQP9Z3mHJ8B-M4baq8tGNGpzhH/exec';

    private const TITLE = 'Tirupati Gathering with Dr. Harikrishna Garu';

    public function up(): void
    {
        if (app()->environment('testing')) {
            return; // content, not schema: test databases start empty
        }
        $starts = Carbon::parse('2026-12-20 10:00', 'Asia/Kolkata')->utc();
        if (! Event::where('title', self::TITLE)->exists()) {
            Event::create([
                'title' => self::TITLE,
                'description' => 'A special day of meditation, spiritual wisdom and inner transformation with Dr. Harikrishna Garu. Bring your family and friends. Entry is free. ప్రవేశం పూర్తిగా ఉచితం.',
                'starts_at' => $starts,
                'ends_at' => Carbon::parse('2026-12-20 18:00', 'Asia/Kolkata')->utc(),
                'recurrence' => 'none',
                'timezone' => 'Asia/Kolkata',
                'location' => 'RPR Convention Centre, Tirupati',
                'is_published' => true,
                'cta_label' => 'Register free',
                'cta_url' => self::FORM,
            ]);
        }

        if (! Broadcast::where('title', 'Tirupati Gathering · 20 Dec')->exists()) {
            Broadcast::create([
                'title' => 'Tirupati Gathering · 20 Dec',
                'type' => 'popup_card',
                'content_text' => "Sunday 20 December · 10:00 AM · RPR Convention Centre, Tirupati.\nMeditation and spiritual wisdom with Dr. Harikrishna Garu. Entry is free · ప్రవేశం పూర్తిగా ఉచితం. 🙏",
                'cta_label' => 'Register free · ఉచిత రిజిస్ట్రేషన్',
                'cta_url' => self::FORM,
                'target_pages' => [],
                'audience' => 'all',
                'show_after_seconds' => 4,
                'frequency' => 'once_per_day',
                'active_from' => '2026-12-02',
                'active_until' => '2026-12-20',
                'status' => 'active',
            ]);
        }
    }

    public function down(): void
    {
        Event::where('title', self::TITLE)->delete();
        Broadcast::where('title', 'Tirupati Gathering · 20 Dec')->delete();
    }
};
