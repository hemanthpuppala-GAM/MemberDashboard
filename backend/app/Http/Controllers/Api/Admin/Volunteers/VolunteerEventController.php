<?php

namespace App\Http\Controllers\Api\Admin\Volunteers;

use App\Http\Controllers\Controller;
use App\Models\Volunteers\VolunteerEvent;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → Volunteers → Event requests. */
class VolunteerEventController extends Controller
{
    public function index()
    {
        // Waiting requests first, then the newest dates.
        $events = VolunteerEvent::with('member')->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('starts_at')->get();

        return response()->json($events->map(fn (VolunteerEvent $e) => $this->row($e)));
    }

    public function update(Request $request, VolunteerEvent $event)
    {
        return response()->json($this->row(VolunteerEvents::adminEdit($event, $request->validate(VolunteerEvents::rules(), VolunteerEvents::messages()))));
    }

    public function decide(Request $request, VolunteerEvent $event)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'changes', 'declined'])],
            'note' => ['nullable', 'required_if:status,changes', 'string', 'max:1000'],
        ], ['note.required_if' => 'Please write what the volunteer should change.']);

        return response()->json($this->row(VolunteerEvents::decide($event, $data['status'], $data['note'] ?? null, $request->user())));
    }

    public function cancel(Request $request, VolunteerEvent $event)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        return response()->json($this->row(VolunteerEvents::cancel($event, true, $data['note'] ?? null)));
    }

    public function registrations(VolunteerEvent $event)
    {
        return response()->json($event->registrations()->oldest()->get(['id', 'name', 'phone', 'email', 'city', 'people', 'created_at']));
    }

    private function row(VolunteerEvent $event): array
    {
        return $event->toManage() + ['host' => $event->member?->only(['id', 'name', 'email', 'phone', 'member_code'])];
    }
}
