<?php

namespace App\Http\Controllers\Api\Public\Volunteers;

use App\Http\Controllers\Controller;
use App\Models\People\Member;
use App\Models\Volunteers\VolunteerEvent;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;

/**
 * An approved volunteer event for anyone (/event/{slug}); registering is for signed-in members.
 * Private details only for a member who registered, or with a registration's token (?r=) from the email.
 */
class VolunteerEventController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $event = $this->find($slug);
        $token = (string) $request->query('r', '');
        $email = strtolower(trim((string) $this->member()?->email));
        $registered = ($token !== '' && $event->registrations()->where('token', $token)->exists())
            || ($email !== '' && $event->registrations()->where('email', $email)->exists());

        return response()->json(['event' => $event->toPublic(), 'details' => $registered && $event->status === 'approved' ? $event->toRegistered() : null]);
    }

    public function register(Request $request, string $slug)
    {
        $event = $this->find($slug);
        $member = $this->member();
        abort_unless($member, 401, 'Please sign in as a member first, then register. If you do not see the sign-in button, refresh this page.');
        $data = $request->validate(VolunteerEvents::registerRules($member), VolunteerEvents::messages());
        $registration = VolunteerEvents::register($event, ['email' => $member->email ?: $data['email']] + $data);

        return response()->json(['event' => $event->toPublic(), 'details' => $event->toRegistered(), 'token' => $registration->token], 201);
    }

    private function member(): ?Member
    {
        $user = auth('sanctum')->user();

        return $user instanceof Member ? $user : null;
    }

    /** A request that is not approved does not exist for the public. */
    private function find(string $slug): VolunteerEvent
    {
        return VolunteerEvent::where('slug', $slug)->whereIn('status', ['approved', 'cancelled'])->firstOrFail();
    }
}
