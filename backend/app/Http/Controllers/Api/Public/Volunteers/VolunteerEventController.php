<?php

namespace App\Http\Controllers\Api\Public\Volunteers;

use App\Http\Controllers\Controller;
use App\Models\Volunteers\VolunteerEvent;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;

/** An approved volunteer event for anyone (/event/{slug}); private details only with a registration's token (?r=). */
class VolunteerEventController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $event = $this->find($slug);
        $token = (string) $request->query('r', '');
        $registered = $token !== '' && $event->registrations()->where('token', $token)->exists();

        return response()->json(['event' => $event->toPublic(), 'details' => $registered && $event->status === 'approved' ? $event->toRegistered() : null]);
    }

    public function register(Request $request, string $slug)
    {
        $event = $this->find($slug);
        $registration = VolunteerEvents::register($event, $request->validate(VolunteerEvents::registerRules(), VolunteerEvents::messages()));

        return response()->json(['event' => $event->toPublic(), 'details' => $event->toRegistered(), 'token' => $registration->token], 201);
    }

    /** A request that is not approved does not exist for the public. */
    private function find(string $slug): VolunteerEvent
    {
        return VolunteerEvent::where('slug', $slug)->whereIn('status', ['approved', 'cancelled'])->firstOrFail();
    }
}
