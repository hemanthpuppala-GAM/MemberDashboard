<?php

namespace App\Models\Volunteers;

use App\Models\Concerns\LogsActivity;
use App\Models\People\Member;
use App\Services\Site\GoLive;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An event a volunteer wants to hold. The public sees it only after an admin approves it. */
#[Fillable([
    'slug', 'member_id', 'host_name', 'title', 'type', 'mode', 'description', 'starts_at', 'ends_at', 'timezone', 'language',
    'venue', 'city', 'address', 'map_url', 'join_url', 'bring', 'capacity', 'contact_phone', 'whatsapp_url', 'note',
    'admin_note', 'status', 'decided_by', 'decided_at',
])]
class VolunteerEvent extends Model
{
    use LogsActivity;

    public const TYPES = ['meditation', 'gathering', 'workshop', 'other'];

    public const MODES = ['online', 'in_person', 'both'];

    public const STATUSES = ['pending', 'changes', 'approved', 'declined', 'cancelled'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'decided_at' => 'datetime', 'capacity' => 'integer'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(VolunteerEventRegistration::class);
    }

    public function isOver(): bool
    {
        return $this->ends_at->isPast();
    }

    public function seatsLeft(): ?int
    {
        return $this->capacity ? max(0, $this->capacity - (int) $this->registrations()->sum('people')) : null;
    }

    public function url(): string
    {
        return GoLive::frontendUrl().'/event/'.$this->slug;
    }

    public function place(): string
    {
        $where = implode(', ', array_filter([$this->venue, $this->city]));

        return match ($this->mode) {
            'online' => 'Online',
            'both' => $where.' and online',
            default => $where,
        };
    }

    /** "Sat, 9 Jan 2027, 10:00 AM – 12:00 PM (IST)" on the event's own clock. */
    public function when(): string
    {
        $a = $this->starts_at->copy()->setTimezone($this->timezone);
        $b = $this->ends_at->copy()->setTimezone($this->timezone);
        $zone = preg_match('/^[+-]/', $a->format('T')) ? str_replace('_', ' ', $this->timezone).' time' : $a->format('T');

        return $a->format('D, j M Y, g:i A').' – '.$b->format($a->isSameDay($b) ? 'g:i A' : 'D, j M Y, g:i A')." ({$zone})";
    }

    /** What anyone may see: no address, join link, WhatsApp link or phone number. */
    public function toPublic(): array
    {
        return $this->only(['slug', 'title', 'type', 'mode', 'description', 'timezone', 'language', 'venue', 'city', 'bring', 'host_name', 'status', 'capacity']) + [
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'is_over' => $this->isOver(),
            'seats_left' => $this->seatsLeft(),
        ];
    }

    /** Only for someone who registered. */
    public function toRegistered(): array
    {
        return $this->only(['address', 'map_url', 'join_url', 'whatsapp_url', 'contact_phone']);
    }

    /** Everything, for its host and for admins. Clock times are the event's own ("2027-01-09T10:00"). */
    public function toManage(): array
    {
        return $this->toPublic() + $this->toRegistered() + $this->only(['id', 'note', 'admin_note', 'decided_at', 'created_at']) + [
            'starts_local' => $this->starts_at->copy()->setTimezone($this->timezone)->format('Y-m-d\TH:i'),
            'ends_local' => $this->ends_at->copy()->setTimezone($this->timezone)->format('Y-m-d\TH:i'),
            'url' => $this->url(),
            'registered' => (int) $this->registrations()->sum('people'),
        ];
    }

    /** The row the website's Events page and home card already know how to show. */
    public function toSchedule(): array
    {
        $over = $this->isOver();

        return [
            'id' => "volunteer-{$this->id}",
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->place(),
            'recurrence' => 'none',
            'timezone' => $this->timezone,
            'local_time' => $this->starts_at->copy()->setTimezone($this->timezone)->format('H:i'),
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'next_starts_at' => $this->starts_at->toIso8601String(),
            'next_ends_at' => $this->ends_at->toIso8601String(),
            'join_url' => null,
            'photos' => [],
            'photos_url' => null,
            'cta_label' => $over ? null : 'See details and register',
            'cta_url' => $over ? null : "/event/{$this->slug}",
            'is_past' => $over,
        ];
    }
}
