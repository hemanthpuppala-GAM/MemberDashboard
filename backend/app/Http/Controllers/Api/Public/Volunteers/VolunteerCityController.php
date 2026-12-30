<?php

namespace App\Http\Controllers\Api\Public\Volunteers;

use App\Http\Controllers\Controller;
use App\Models\People\Member;
use App\Models\Volunteers\VolunteerCity;

/** Open city pages (/city/{slug}) with the approved events still to come. */
class VolunteerCityController extends Controller
{
    public function index()
    {
        return response()->json(VolunteerCity::where('status', 'approved')->orderBy('name')->get()->map->only(['slug', 'name', 'country']));
    }

    public function show(string $slug)
    {
        $city = VolunteerCity::where('slug', $slug)->where('status', 'approved')->firstOrFail();
        $events = $city->events()->where('status', 'approved')->get()->reject->isOver()->map->toPublic()->sortBy('starts_at')->values();
        // The group shows every member's phone number, so its link is only for people who signed in.
        $member = auth('sanctum')->user() instanceof Member;

        return response()->json(['city' => $city->toPublic(), 'events' => $events, 'whatsapp_url' => $member ? $city->whatsapp_url : null]);
    }
}
