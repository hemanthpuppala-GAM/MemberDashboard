<?php

namespace App\Http\Controllers\Api\Admin\Detox;

use App\Http\Controllers\Controller;
use App\Models\Detox\DetoxGroup;
use App\Models\Detox\DetoxJourney;
use App\Models\People\PracticeSession;
use App\Models\Reports\ActivityLog;
use App\Models\Settings\Setting;
use App\Services\Volunteers\VolunteerEvents;
use Illuminate\Http\Request;

/**
 * Admin → Detox journeys. Members are promised that the team sees only ticks, colours, shared notes, "doctor's advice
 * needed" and "I don't feel well": nothing here may return feelings, the enema tick, private notes, photos or the letter.
 * Someone who may only view (detox.view) gets the numbers: no phone, shared notes, doctor's line or WhatsApp link.
 */
class DetoxAdminController extends Controller
{
    public function index()
    {
        $all = DetoxJourney::with(['member:id,name,phone,member_num', 'group:id,name', 'days:id,journey_id,day,ticks,rules,colours,grown'])->latest('id')->get();
        $sits = $all->isEmpty() ? collect() : PracticeSession::whereIn('member_id', $all->pluck('member_id'))
            ->where('completed_at', '>=', $all->min('starts_on')->subDay())->get(['member_id', 'completed_at'])->groupBy('member_id');

        return response()->json([
            'whatsapp_link' => $this->mayEdit() ? Setting::detoxWhatsapp() : null,
            'groups' => DetoxGroup::withCount('journeys')->orderByDesc('starts_on')->get()
                ->map(fn (DetoxGroup $g) => $g->only(['id', 'name']) + ['starts_on' => $g->starts_on->toDateString(), 'members' => $g->journeys_count]),
            'journeys' => $all->map(fn (DetoxJourney $j) => $this->row($j, $sits->get($j->member_id, collect())->pluck('completed_at')))->values(),
        ]);
    }

    public function show(DetoxJourney $journey)
    {
        $this->log('viewed', $journey);

        return response()->json($this->row($journey) + [
            'leaves' => $journey->days()->get()->map->toTeam(),
            'sat' => array_keys($journey->satDays()),
            'notes' => $this->mayEdit() ? $journey->notes()->where('shared', true)->get()->map->only(['day', 'body', 'created_at'])->values() : [],
        ]);
    }

    /** The team has called or written since "I don't feel well". */
    public function contacted(DetoxJourney $journey)
    {
        $journey->update(['contacted_at' => now()]);
        $this->log('contacted', $journey);

        return response()->json(['ok' => true]);
    }

    public function whatsapp(Request $request)
    {
        $data = $request->validate(['whatsapp_link' => VolunteerEvents::WHATSAPP], ['whatsapp_link.regex' => VolunteerEvents::messages()['whatsapp_url.regex']]);
        // Without the tracking part WhatsApp adds when a link is shared (?s=cl&p=i…).
        Setting::updateOrCreate(['key' => 'detox.whatsapp_link'], ['value' => strtok((string) ($data['whatsapp_link'] ?? ''), '?') ?: '']);

        return response()->json(['whatsapp_link' => Setting::detoxWhatsapp()]);
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);

        return response()->json(DetoxGroup::create($data)->only(['id', 'name']), 201);
    }

    public function destroyGroup(DetoxGroup $group)
    {
        abort_if($group->journeys()->exists(), 422, 'Members have already joined this group.');
        $group->delete();

        return response()->json(null, 204);
    }

    private function mayEdit(): bool
    {
        return (bool) request()->user()?->hasPermission('detox.edit');
    }

    private function row(DetoxJourney $j, ?iterable $sits = null): array
    {
        $sat = $j->satDays($sits);
        $now = $j->currentDay();
        $marks = $now ? array_fill(1, $now, 0) : [];
        foreach ($j->days as $d) {
            if ($d->day <= $now) {
                $marks[$d->day] = $d->marks(isset($sat[$d->day]));
            }
        }
        // Today is not "quiet" until it is over.
        $quiet = 0;
        for ($d = $now; $d >= 1 && ! $marks[$d]; $d--) {
            $quiet += $d < $j->rawDay() ? 1 : 0;
        }

        return [
            'id' => $j->id,
            'member_id' => $j->member_id,
            'name' => $j->member?->name,
            'phone' => $this->mayEdit() ? $j->member?->phone : null,
            'group' => $j->group?->name,
            'lang' => $j->lang,
            'state' => $j->state(),
            'day' => $now,
            'starts_on' => $j->starts_on->toDateString(),
            'marks' => array_values($marks),
            'quiet' => $j->state() === 'active' ? $quiet : 0,
            'doctor_advised' => $this->mayEdit() && $j->doctor_advised,
            'unwell_day' => $j->unwell_day,
            'needs_call' => $j->unwell_at !== null && $j->contacted_at === null,
        ];
    }

    private function log(string $action, DetoxJourney $j): void
    {
        try {
            ActivityLog::create(['user_id' => auth('sanctum')->id(), 'action' => "{$action} detox journey", 'target_type' => 'DetoxJourney', 'target_id' => $j->id, 'meta' => ['label' => $j->member?->name], 'ip_address' => request()->ip()]);
        } catch (\Throwable) {
            // logging must never block the page
        }
    }
}
