<?php

namespace App\Http\Controllers\Api\Public\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\Event;
use App\Models\Settings\Setting;
use App\Models\Volunteers\VolunteerEvent;
use Illuminate\Support\Facades\Schema;

/**
 * Admin "Live Sessions" for the public site. Daily sessions are the recurring sits
 * ("Sits around the world"); one-off sessions are listed as upcoming / past events.
 * Every session carries its next sitting and a join link (its own, else the Zoom room in Settings).
 */
class EventController extends Controller
{
    public function index()
    {
        $zoom = Setting::zoomUrl();
        $now = now();

        $events = Event::where('is_published', true)
            ->orderBy('starts_at')
            ->get()
            ->map(function (Event $e) use ($zoom, $now) {
                $row = $e->toSchedule($zoom);
                $row['is_past'] = ! $e->isDaily() && ($e->ends_at ?? $e->starts_at->copy()->addHour())->lt($now);

                return $row;
            });

        // Approved events held by volunteers, beside the team's own.
        $volunteer = Schema::hasTable('volunteer_events')
            ? VolunteerEvent::where('status', 'approved')->orderBy('starts_at')->get()->map->toSchedule()
            : collect();

        return response()->json($events->concat($volunteer)->values());
    }
}
