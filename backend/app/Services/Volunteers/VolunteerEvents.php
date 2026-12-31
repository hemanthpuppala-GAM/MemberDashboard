<?php

namespace App\Services\Volunteers;

use App\Jobs\SendVolunteerEventMail;
use App\Models\Auth\User;
use App\Models\People\Member;
use App\Models\People\VolunteerApplication;
use App\Models\Volunteers\VolunteerCity;
use App\Models\Volunteers\VolunteerEvent;
use App\Models\Volunteers\VolunteerEventRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Rules for volunteer events: who may propose, what admin decides, what the host may still change, who gets which email. */
class VolunteerEvents
{
    /** WhatsApp group, community or channel invite. */
    public const WHATSAPP = ['nullable', 'string', 'max:300', 'regex:~^https://(chat\.whatsapp\.com/[A-Za-z0-9]+|(www\.)?whatsapp\.com/channel/[A-Za-z0-9]+)/?(\?\S*)?$~'];

    private const PHONE = ['required', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'];

    /** Shown to the admin who decides: 'approved' volunteer, 'waiting' (form sent, not approved yet) or null (no volunteer form). */
    public static function standing(Member $member): ?string
    {
        $email = strtolower(trim((string) $member->email));
        $statuses = VolunteerApplication::query()->where('status', '!=', 'archived')
            ->where(fn ($q) => $q->where('member_id', $member->id)->when($email !== '', fn ($q) => $q->orWhereRaw('LOWER(email) = ?', [$email])))
            ->pluck('status');

        return $statuses->contains('approved') ? 'approved' : ($statuses->isNotEmpty() ? 'waiting' : null);
    }

    /** Who asked, for the admin. */
    public static function host(?Member $member): ?array
    {
        return $member ? $member->only(['id', 'name', 'email', 'phone', 'member_code']) + ['volunteer' => self::standing($member)] : null;
    }

    public static function rules(): array
    {
        return [
            // Who hosts it, when that is not the member who fills in the form. Left out = unchanged (or their own name).
            'host_name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'title' => ['required', 'string', 'min:4', 'max:140'],
            'type' => ['required', Rule::in(VolunteerEvent::TYPES)],
            'mode' => ['required', Rule::in(VolunteerEvent::MODES)],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'starts_local' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_local' => ['required', 'date_format:Y-m-d\TH:i'],
            'repeat_until' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['required', 'timezone:all_with_bc'],
            'language' => ['nullable', 'string', 'max:80'],
            'venue' => ['nullable', 'required_unless:mode,online', 'string', 'max:160'],
            // A new city gets its own page first (VolunteerCities), then events.
            'city_id' => ['nullable', 'required_unless:mode,online', Rule::exists('volunteer_cities', 'id')->where('status', 'approved')],
            'address' => ['nullable', 'required_unless:mode,online', 'string', 'max:300'],
            'map_url' => ['nullable', 'url:https', 'max:500'],
            'join_url' => ['nullable', 'url:https', 'max:500'],
            'bring' => ['nullable', 'string', 'max:300'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'contact_phone' => self::PHONE,
            'whatsapp_url' => self::WHATSAPP,
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function whatsappRules(): array
    {
        return ['whatsapp_url' => self::WHATSAPP, 'tell_everyone' => ['boolean']];
    }

    /** The email is the member's own; it is asked only when the account has none. */
    public static function registerRules(Member $member): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => $member->email ? ['exclude'] : ['required', 'email', 'max:190'],
            'phone' => self::PHONE,
            'city' => ['nullable', 'string', 'max:100'],
            'people' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }

    public static function messages(): array
    {
        return [
            'whatsapp_url.regex' => 'Paste the WhatsApp invite link. It starts with https://chat.whatsapp.com/ (or https://whatsapp.com/channel/ for a channel).',
            'host_name.required' => 'Please write who hosts the event.',
            'venue.required_unless' => 'Please add the place.',
            'city_id.required_unless' => 'Please choose the city.',
            'city_id.exists' => 'This city page is not approved yet.',
            'address.required_unless' => 'Please add the full address.',
            'description.min' => 'Please say a little more about the event.',
            'contact_phone.required' => "Please write the host's phone number.",
            'contact_phone.regex' => 'Please enter a valid phone number.',
            'phone.regex' => 'Please enter a valid phone number.',
        ];
    }

    /** Form values → columns. An online event keeps no address; an in-person one keeps no join link. */
    private static function columns(array $data, bool $mustBeAhead): array
    {
        $at = fn ($s) => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $s, $data['timezone'])->utc();
        $start = $at($data['starts_local']);
        $end = $at($data['ends_local']);
        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_local' => 'The end must be after the start.']);
        }
        if ($mustBeAhead && $start->isPast()) {
            throw ValidationException::withMessages(['starts_local' => 'Please choose a date and time that is still to come.']);
        }
        if ($until = $data['repeat_until'] ?? null) {
            $first = substr($data['starts_local'], 0, 10);
            if ($until <= $first || $until > CarbonImmutable::parse($first)->addYear()->format('Y-m-d')) {
                throw ValidationException::withMessages(['repeat_until' => 'Choose a last date after the first one, within one year.']);
            }
            if ($start->diffInHours($end) >= 24) {
                throw ValidationException::withMessages(['ends_local' => 'A weekly event must end within a day.']);
            }
        }
        unset($data['starts_local'], $data['ends_local']);
        if ($data['mode'] === 'online') {
            $data = ['venue' => null, 'city_id' => null, 'address' => null, 'map_url' => null] + $data;
        }
        if ($data['mode'] === 'in_person') {
            $data['join_url'] = null;
        }

        $city = isset($data['city_id']) ? VolunteerCity::find($data['city_id'])?->name : null;

        return ['starts_at' => $start, 'ends_at' => $end, 'city' => $city, 'repeat_until' => $until] + $data;
    }

    public static function propose(Member $member, array $data): VolunteerEvent
    {
        $event = VolunteerEvent::create(self::columns($data, true) + [
            'member_id' => $member->id,
            'host_name' => $member->name,
            'slug' => (Str::limit(Str::slug($data['title']), 60, '') ?: 'event').'-'.strtolower(Str::random(5)),
            'status' => 'pending',
        ]);
        self::mail('request', $event);

        return $event;
    }

    /** The host corrects a request that is not live; it goes back to the admin. */
    public static function revise(VolunteerEvent $event, array $data): VolunteerEvent
    {
        abort_unless(in_array($event->status, ['pending', 'changes', 'declined'], true), 422, 'This event is already approved. Please ask the admin team to change it.');
        $again = $event->status !== 'pending';
        $event->update(self::columns($data, true) + ['status' => 'pending']);
        if ($again) {
            self::mail('request', $event);
        }

        return $event;
    }

    /** The one thing a host changes without asking. Everyone's emails keep working: they open the link saved now. */
    public static function setWhatsapp(VolunteerEvent $event, ?string $url, bool $tellEveryone): VolunteerEvent
    {
        abort_if($event->status === 'cancelled', 422, 'This event is cancelled.');
        $changed = $event->whatsapp_url !== $url;
        $event->update(['whatsapp_url' => $url]);
        if ($changed && $url && $tellEveryone && $event->status === 'approved' && ! $event->isOver()) {
            self::mailEveryone('whatsapp', $event);
        }

        return $event;
    }

    /** Admin: approve, ask for changes, or decline. */
    public static function decide(VolunteerEvent $event, string $status, ?string $note, User $admin): VolunteerEvent
    {
        abort_unless(in_array($event->status, ['pending', 'changes', 'declined'], true), 422, 'This event was already decided.');
        if ($status === 'approved' && $event->isOver()) {
            throw ValidationException::withMessages(['status' => 'The date of this event has passed. Change the date first.']);
        }
        $event->update(['status' => $status, 'admin_note' => $note, 'decided_by' => $admin->id, 'decided_at' => now()]);
        self::mail($status, $event);

        return $event;
    }

    /** Admin edits any detail; people who registered hear about it when the time or place moved. */
    public static function adminEdit(VolunteerEvent $event, array $data): VolunteerEvent
    {
        $event->update(self::columns($data, false));
        if ($event->status === 'approved' && ! $event->isOver() && $event->wasChanged(['starts_at', 'ends_at', 'repeat_until', 'timezone', 'mode', 'venue', 'city', 'address', 'map_url', 'join_url'])) {
            self::mailEveryone('updated', $event);
        }

        return $event;
    }

    public static function cancel(VolunteerEvent $event, bool $byAdmin, ?string $note = null): VolunteerEvent
    {
        abort_if($event->status === 'cancelled', 422, 'This event is already cancelled.');
        $wasLive = $event->status === 'approved' && ! $event->isOver();
        $event->update(['status' => 'cancelled'] + ($note ? ['admin_note' => $note] : []));
        if ($wasLive) {
            self::mailEveryone('cancelled', $event);
        }
        if ($byAdmin) {
            self::mail('cancelled', $event);
        }

        return $event;
    }

    /** One place per email address; registering again only sends the details again. */
    public static function register(VolunteerEvent $event, array $data): VolunteerEventRegistration
    {
        $data['email'] = strtolower(trim($data['email']));
        $registration = DB::transaction(function () use ($event, $data) {
            $event = VolunteerEvent::whereKey($event->id)->lockForUpdate()->firstOrFail(); // two people, one last seat
            if ($event->status !== 'approved' || $event->isOver()) {
                throw ValidationException::withMessages(['event' => 'Registration for this event is closed.']);
            }
            if ($already = $event->registrations()->where('email', $data['email'])->first()) {
                return $already;
            }
            $left = $event->seatsLeft();
            if ($left !== null && $left < $data['people']) {
                throw ValidationException::withMessages(['people' => $left ? "Only {$left} place(s) left." : 'This event is full.']);
            }

            return $event->registrations()->create($data + ['token' => Str::random(40)]);
        });
        self::mail('registered', $event, $registration);

        return $registration;
    }

    private static function mailEveryone(string $kind, VolunteerEvent $event): void
    {
        $event->registrations()->each(fn ($r) => self::mail($kind, $event, $r));
    }

    /** Always on the database queue (sent within a minute): a slow mail server never holds a page. */
    private static function mail(string $kind, VolunteerEvent $event, ?VolunteerEventRegistration $registration = null): void
    {
        try {
            SendVolunteerEventMail::dispatch($kind, $event->id, $registration?->id)->onConnection('database');
        } catch (\Throwable $e) {
            Log::warning("Could not queue volunteer event email ({$kind}): ".$e->getMessage(), ['event_id' => $event->id]);
        }
    }
}
