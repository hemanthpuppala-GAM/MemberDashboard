<?php

namespace App\Http\Controllers\Api\Public\Member;

use App\Http\Controllers\Controller;
use App\Models\Volunteers\VolunteerEvent;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;

/** The signed-in volunteer's own events: propose, correct, change the WhatsApp link, see who registered, cancel. */
class HostedEventController extends Controller
{
    public function index(Request $request)
    {
        $events = VolunteerEvent::where('member_id', $request->user()->id)->orderByDesc('starts_at')->get();

        return response()->json(['standing' => VolunteerEvents::standing($request->user()), 'events' => $events->map->toManage()]);
    }

    public function store(Request $request)
    {
        $this->mustBeApproved($request);
        $event = VolunteerEvents::propose($request->user(), $request->validate(VolunteerEvents::rules(), VolunteerEvents::messages()));

        return response()->json($event->toManage(), 201);
    }

    public function update(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);
        $this->mustBeApproved($request);

        return response()->json(VolunteerEvents::revise($event, $request->validate(VolunteerEvents::rules(), VolunteerEvents::messages()))->toManage());
    }

    public function whatsapp(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);
        $this->mustBeApproved($request);
        $data = $request->validate(VolunteerEvents::whatsappRules(), VolunteerEvents::messages());

        return response()->json(VolunteerEvents::setWhatsapp($event, $data['whatsapp_url'] ?? null, (bool) ($data['tell_everyone'] ?? false))->toManage());
    }

    public function cancel(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);

        return response()->json(VolunteerEvents::cancel($event, false)->toManage());
    }

    public function registrations(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);
        $this->mustBeApproved($request);

        return response()->json($event->registrations()->oldest()->get(['id', 'name', 'phone', 'email', 'city', 'people', 'created_at']));
    }

    private function own(Request $request, VolunteerEvent $event): void
    {
        abort_unless($event->member_id === $request->user()->id, 404);
    }

    private function mustBeApproved(Request $request): void
    {
        abort_unless(VolunteerEvents::standing($request->user()) === 'approved', 403, 'Only approved volunteers can hold events.');
    }
}
