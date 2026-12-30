<?php

namespace App\Http\Controllers\Api\Public\Member;

use App\Http\Controllers\Controller;
use App\Models\Volunteers\VolunteerCity;
use App\Models\Volunteers\VolunteerEvent;
use App\Services\Volunteers\VolunteerCities;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;

/** A signed-in member's own events (any member may ask; an admin approves each one): propose, correct, change the WhatsApp link, see who registered, cancel. */
class HostedEventController extends Controller
{
    public function index(Request $request)
    {
        $events = VolunteerEvent::where('member_id', $request->user()->id)->orderByDesc('starts_at')->get();

        return response()->json([
            'events' => $events->map->toManage(),
            'cities' => VolunteerCity::where('status', 'approved')->orderBy('name')->get(['id', 'name', 'country']),
            'my_cities' => VolunteerCity::where('member_id', $request->user()->id)->orderBy('name')->get()->map->toManage(),
        ]);
    }

    public function store(Request $request)
    {
        $event = VolunteerEvents::propose($request->user(), $request->validate(VolunteerEvents::rules(), VolunteerEvents::messages()));

        return response()->json($event->toManage(), 201);
    }

    public function update(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);

        return response()->json(VolunteerEvents::revise($event, $request->validate(VolunteerEvents::rules(), VolunteerEvents::messages()))->toManage());
    }

    public function whatsapp(Request $request, VolunteerEvent $event)
    {
        $this->own($request, $event);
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

        return response()->json($event->registrations()->oldest()->get(['id', 'name', 'phone', 'email', 'city', 'people', 'created_at']));
    }

    public function storeCity(Request $request)
    {
        return response()->json(VolunteerCities::propose($request->user(), $request->validate(VolunteerCities::rules(), VolunteerEvents::messages()))->toManage(), 201);
    }

    public function updateCity(Request $request, VolunteerCity $city)
    {
        $this->ownCity($request, $city);

        return response()->json(VolunteerCities::revise($city, $request->validate(VolunteerCities::rules(), VolunteerEvents::messages()))->toManage());
    }

    /** The city's group link, like an event's, changes without asking. */
    public function cityWhatsapp(Request $request, VolunteerCity $city)
    {
        $this->ownCity($request, $city);
        $city->update($request->validate(['whatsapp_url' => VolunteerEvents::WHATSAPP], VolunteerEvents::messages()));

        return response()->json($city->toManage());
    }

    private function ownCity(Request $request, VolunteerCity $city): void
    {
        abort_unless($city->member_id === $request->user()->id, 404);
    }

    private function own(Request $request, VolunteerEvent $event): void
    {
        abort_unless($event->member_id === $request->user()->id, 404);
    }
}
