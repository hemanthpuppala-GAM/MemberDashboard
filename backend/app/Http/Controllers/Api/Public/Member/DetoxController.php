<?php

namespace App\Http\Controllers\Api\Public\Member;

use App\Http\Controllers\Controller;
use App\Models\Detox\DetoxDay;
use App\Models\Detox\DetoxGroup;
use App\Models\Detox\DetoxJourney;
use App\Models\Detox\DetoxNote;
use App\Models\Settings\Setting;
use App\Models\Support\Ticket;
use App\Support\MemberPracticeStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The member's own 41-day detox journey. */
class DetoxController extends Controller
{
    /** Cannot join at all. */
    private const STOP = ['young', 'preg'];

    /** A doctor's yes first. */
    private const DOCTOR = ['diab', 'thy', 'gut', 'thin', 'old', 'med', 'work'];

    public function show(Request $request)
    {
        $journey = $request->user()->detoxJourney;
        $zone = MemberPracticeStats::zone($request);
        if ($journey && $request->hasHeader('X-Timezone') && $journey->timezone !== $zone) {
            $journey->update(['timezone' => $zone]);
        }

        return response()->json($this->present($request, $journey));
    }

    public function store(Request $request)
    {
        $member = $request->user();
        abort_if($member->detoxJourney()->exists(), 409, 'Your journey has already started.');
        $data = $request->validate([
            'group_id' => ['nullable', 'integer', 'exists:detox_groups,id'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], // on their own; a group has its own day
            'health' => ['required', 'array', 'min:1'],
            'health.*' => [Rule::in([...self::STOP, ...self::DOCTOR, 'none'])],
            'doctor_ok' => ['boolean'],
            'consent' => ['accepted'],
            'meal_hour' => $this->hourRule(true),
            'lang' => ['required', Rule::in(['en', 'te', 'kn'])],
            'letter' => ['nullable', 'string', 'max:5000'],
        ]);
        abort_if(array_intersect($data['health'], self::STOP), 422, 'This journey is not for under-18s, or during pregnancy or breastfeeding.');
        $needsDoctor = (bool) array_intersect($data['health'], self::DOCTOR);
        abort_if($needsDoctor && ! ($data['doctor_ok'] ?? false), 422, 'Please see your doctor first.');

        $zone = MemberPracticeStats::zone($request);
        $today = CarbonImmutable::now($zone)->toDateString();
        $group = isset($data['group_id']) ? DetoxGroup::find($data['group_id']) : null;
        $own = $data['starts_on'] ?? CarbonImmutable::parse($today)->addDay()->toDateString();
        abort_if(! $group && ($own < $today || $own > CarbonImmutable::parse($today)->addDays(90)->toDateString()), 422, 'Please pick a day from today up to 90 days ahead.');
        abort_if($group && $group->starts_on->toDateString() < $today, 422, 'This group has already started. Please pick another.');

        // The health answers themselves are not kept: only that a doctor's advice was needed.
        $journey = DetoxJourney::create([
            'member_id' => $member->id,
            'group_id' => $group?->id,
            'starts_on' => $group ? $group->starts_on->toDateString() : $own,
            'timezone' => $zone,
            'lang' => $data['lang'],
            'meal_hour' => $data['meal_hour'],
            'doctor_advised' => $needsDoctor,
            'consented_at' => now(),
            'letter' => trim((string) ($data['letter'] ?? '')) ?: null,
        ]);

        return response()->json($this->present($request, $journey->refresh()), 201);
    }

    /** Meal time, language and the kanji jar. */
    public function update(Request $request)
    {
        $journey = $this->journey($request);
        $data = $request->validate([
            'meal_hour' => $this->hourRule(false),
            'lang' => ['sometimes', Rule::in(['en', 'te', 'kn'])],
            'jar' => ['sometimes', Rule::in(['new', 'stir', 'use'])],
        ]);
        $today = $journey->today()->toDateString();
        $journey->update(collect($data)->only(['meal_hour', 'lang'])->all() + match ($data['jar'] ?? null) {
            'new' => ['jar_made_on' => $today, 'jar_stirred_on' => null, 'jar_in_use' => false],
            'stir' => ['jar_stirred_on' => $today],
            'use' => ['jar_in_use' => true],
            default => [],
        });

        return response()->json($this->present($request, $journey));
    }

    public function day(Request $request, int $day)
    {
        $journey = $this->journey($request);
        abort_unless($journey->canEdit($day), 422, 'Only today and yesterday can be changed.');
        $data = $request->validate([
            ...array_fill_keys(DetoxDay::TICKS, ['required', 'boolean']),
            'rules' => ['required', 'array', 'size:5'],
            'rules.*' => ['boolean'],
            'colours' => ['present', 'array', 'max:'.count(DetoxDay::COLOURS)],
            'colours.*' => ['distinct', Rule::in(DetoxDay::COLOURS)],
            'grown' => ['required', 'boolean'],
            'enema' => ['required', 'boolean'],
            'feel' => ['present', 'array:'.implode(',', DetoxDay::FEELINGS)],
            'feel.*' => ['integer', 'between:1,5'],
        ]);
        $row = DetoxDay::updateOrCreate(['journey_id' => $journey->id, 'day' => $day], [
            'ticks' => array_map(fn ($k) => (int) $data[$k], array_combine(DetoxDay::TICKS, DetoxDay::TICKS)),
            'rules' => array_map('intval', array_values($data['rules'])),
            'colours' => array_values($data['colours']),
            'grown' => $data['grown'],
            'private' => ['enema' => (int) $data['enema'], 'feel' => array_map('intval', $data['feel'])],
        ]);

        return response()->json(['day' => $row->toOwner()] + $this->letter($journey));
    }

    /** "Tell the team and pause": an urgent support ticket, once a day, and the day counter stands still. */
    public function unwell(Request $request)
    {
        $journey = $this->journey($request);
        $again = $journey->unwell_at?->isAfter(now()->subDay()) && ! $journey->contacted_at;
        DB::transaction(function () use ($journey, $request, $again) {
            $journey->update([
                'unwell_at' => now(), 'unwell_day' => $journey->currentDay(), 'contacted_at' => null,
                'paused_on' => $journey->paused_on?->toDateString() ?? $journey->today()->toDateString(),
            ]);
            if ($again) {
                return;
            }
            $member = $request->user();
            Ticket::create([
                'source' => 'member_portal', 'member_id' => $member->id,
                'requester_name' => $member->name, 'requester_email' => $member->email, 'requester_phone' => $member->phone,
                'subject' => "Detox journey: {$member->name} does not feel well (day {$journey->currentDay()})",
                'body' => 'They pressed "I don\'t feel well" in the detox journey, were told to stop fasting, and paused their journey. Please call them soon.',
                'category' => 'personal', 'lang' => $journey->lang, 'priority' => 'urgent', 'status' => 'open',
            ]);
        });

        return response()->json($this->present($request, $journey));
    }

    public function resume(Request $request)
    {
        $journey = $this->journey($request);
        if ($journey->paused_on) {
            // The days of rest are added to the start, so day 12 is still day 12.
            $from = max($journey->paused_on->toDateString(), $journey->starts_on->toDateString());
            $rest = (int) CarbonImmutable::parse($from)->diffInDays($journey->today(), false);
            $journey->update(['paused_on' => null, 'starts_on' => $journey->starts_on->addDays(max(0, $rest))->toDateString()]);
        }

        return response()->json($this->present($request, $journey));
    }

    public function storeNote(Request $request)
    {
        $journey = $this->journey($request);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:photo', 'string', 'max:5000'],
            'shared' => ['boolean'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);
        abort_if($journey->notes()->count() >= 300, 422, 'You have reached the limit of 300 notes.');
        $path = null;
        if ($file = $request->file('photo')) {
            $path = $journey->photoFolder().'/'.Str::uuid();
            Storage::disk('local')->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())));
        }
        $note = $journey->notes()->create([
            'day' => $journey->currentDay(), 'body' => $data['body'] ?? null,
            'shared' => ($data['shared'] ?? false) && filled($data['body'] ?? null), 'photo' => $path,
        ]);

        return response()->json($note->toOwner(), 201);
    }

    public function destroyNote(Request $request, int $note)
    {
        $row = $this->note($request, $note);
        if ($row->photo) {
            Storage::disk('local')->delete($row->photo);
        }
        $row->delete();

        return response()->json(null, 204);
    }

    public function photo(Request $request, int $note)
    {
        $row = $this->note($request, $note);
        abort_unless($row->photo && Storage::disk('local')->exists($row->photo), 404);
        $bytes = Crypt::decryptString(Storage::disk('local')->get($row->photo));
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        return response($bytes, 200, ['Content-Type' => str_starts_with((string) $type, 'image/') ? $type : 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Everything goes: days, notes, photos, letter. */
    public function destroy(Request $request)
    {
        $this->journey($request)->delete();

        return response()->json(null, 204);
    }

    private function hourRule(bool $required): array
    {
        return [$required ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:23.5', 'multiple_of:0.5'];
    }

    private function journey(Request $request): DetoxJourney
    {
        return $request->user()->detoxJourney()->firstOrFail();
    }

    private function note(Request $request, int $id): DetoxNote
    {
        return $this->journey($request)->notes()->findOrFail($id);
    }

    /** Sealed until day 41 is on the tree, or the 41 days are over. */
    private function letter(DetoxJourney $journey): array
    {
        $open = $journey->rawDay() > DetoxJourney::LENGTH || $journey->days()->where('day', DetoxJourney::LENGTH)->where('grown', true)->exists();

        return ['letter' => $open ? $journey->letter : null, 'letter_open' => $open, 'has_letter' => $journey->letter !== null];
    }

    private function present(Request $request, ?DetoxJourney $journey): array
    {
        $today = CarbonImmutable::now(MemberPracticeStats::zone($request))->toDateString();
        $groups = $journey ? [] : DetoxGroup::whereDate('starts_on', '>=', $today)->orderBy('starts_on')->take(5)->get()
            ->map(fn (DetoxGroup $g) => ['id' => $g->id, 'name' => $g->name, 'starts_on' => $g->starts_on->toDateString()])->all();

        return ['groups' => $groups, 'journey' => $journey ? [
            'state' => $journey->state(),
            'day' => $journey->currentDay(),
            'can_edit' => array_values(array_filter([$journey->rawDay() - 1, $journey->rawDay()], fn ($d) => $journey->canEdit($d))),
            'starts_on' => $journey->starts_on->toDateString(),
            'group' => $journey->group?->name,
            'lang' => $journey->lang,
            'meal_hour' => $journey->meal_hour,
            'jar' => $journey->jar_made_on ? [
                'day' => max(0, (int) CarbonImmutable::parse($journey->jar_made_on->toDateString())->diffInDays($journey->today(), false)),
                'stirred' => $journey->jar_stirred_on?->toDateString() === $journey->today()->toDateString(),
                'in_use' => $journey->jar_in_use,
            ] : null,
            'days' => $journey->days()->get()->map->toOwner(),
            'sat' => array_keys($journey->satDays()),
            'notes' => $journey->notes()->get()->map->toOwner(),
            'whatsapp' => Setting::detoxWhatsapp(),
        ] + $this->letter($journey) : null];
    }
}
