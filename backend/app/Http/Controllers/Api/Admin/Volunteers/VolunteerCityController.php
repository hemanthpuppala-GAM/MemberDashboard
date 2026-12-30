<?php

namespace App\Http\Controllers\Api\Admin\Volunteers;

use App\Http\Controllers\Controller;
use App\Models\Volunteers\VolunteerCity;
use App\Services\Volunteers\VolunteerCities;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → Volunteers → Event requests → Cities. */
class VolunteerCityController extends Controller
{
    public function index()
    {
        $cities = VolunteerCity::with('member')->withCount(['events' => fn ($q) => $q->where('status', 'approved')])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")->orderBy('name')->get();

        return response()->json($cities->map(fn (VolunteerCity $c) => $this->row($c)));
    }

    public function store(Request $request)
    {
        return response()->json($this->row(VolunteerCities::adminSave(null, $this->data($request), $request->user())), 201);
    }

    public function update(Request $request, VolunteerCity $city)
    {
        return response()->json($this->row(VolunteerCities::adminSave($city, $this->data($request), $request->user())));
    }

    public function decide(Request $request, VolunteerCity $city)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'declined'])], 'note' => ['nullable', 'string', 'max:1000']]);

        return response()->json($this->row(VolunteerCities::decide($city, $data['status'], $data['note'] ?? null, $request->user())));
    }

    private function data(Request $request): array
    {
        return $request->validate(VolunteerCities::rules(), VolunteerEvents::messages());
    }

    private function row(VolunteerCity $city): array
    {
        return $city->toManage() + ['events' => $city->events_count ?? 0, 'host' => $city->member?->only(['name', 'email', 'phone', 'member_code'])];
    }
}
