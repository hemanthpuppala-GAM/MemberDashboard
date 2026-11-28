<?php

namespace App\Models\Support;

use App\Models\People\ContactSubmission;
use App\Models\People\Member;
use App\Models\People\VolunteerApplication;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'source', 'source_id', 'member_id', 'requester_name', 'requester_email', 'requester_phone',
    'subject', 'body', 'category', 'lang', 'status', 'priority', 'assigned_agent_id', 'created_by_agent_id', 'confidential',
])]
class Ticket extends Model
{
    public const STATUSES = ['open', 'in_progress', 'waiting', 'resolved', 'closed'];
    public const OPEN_STATUSES = ['open', 'in_progress', 'waiting'];
    public const SOURCES = ['ask_web', 'member_portal', 'website', 'call', 'whatsapp', 'volunteer', 'volunteer_old', 'grievance', 'mitra', 'other'];

    /** What everyone but the grievance chief sees on a grievance ticket. */
    public const MASKED_SUBJECT = 'Grievance (confidential)';

    public const MASKED_BODY = 'Only the grievance chief can read this grievance. Its sender, contact details and message are encrypted.';
    /** A volunteer sign-up older than this when it reaches the desk is tagged "Old volunteer sign-up". */
    public const RECENT_VOLUNTEER_DAYS = 14;
    public const PRIORITIES = ['normal', 'urgent'];

    protected function casts(): array
    {
        return [
            'first_response_at' => 'datetime',
            'resolved_at' => 'datetime',
            'rated_at' => 'datetime',
            'rating' => 'integer',
            'confidential' => 'boolean',
            'nudged_at' => 'datetime',
        ];
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function assignee()
    {
        return $this->belongsTo(SupportAgent::class, 'assigned_agent_id');
    }

    public function creator()
    {
        return $this->belongsTo(SupportAgent::class, 'created_by_agent_id');
    }

    public function grievance()
    {
        return $this->hasOne(Grievance::class);
    }

    public function comments()
    {
        return $this->hasMany(TicketComment::class)->oldest();
    }

    /** Short reference people can read out on a call: T-1042. */
    public function getRefAttribute(): string
    {
        return 'T-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    // ---- Automatic tickets ----

    public static function fromContactSubmission(ContactSubmission $s): self
    {
        $source = match ($s->source) {
            'qr_web' => 'ask_web',
            'member_portal' => 'member_portal',
            default => 'website',
        };

        return self::firstOrCreate(
            ['source' => $source, 'source_id' => $s->id],
            [
                'member_id' => $s->member_id,
                'requester_name' => $s->name,
                'requester_email' => $s->email ?: null,
                'requester_phone' => $s->phone ?: null,
                'subject' => self::subjectFrom($s->message),
                'body' => $s->message,
                'category' => $s->category ?: 'general',
                'lang' => request()?->input('lang'),
            ],
        );
    }

    /** $old: a past sign-up put on the desk later — its own source, so it can be filtered and closed in bulk. */
    public static function fromVolunteerApplication(VolunteerApplication $a, bool $old = false): self
    {
        if ($existing = self::whereIn('source', ['volunteer', 'volunteer_old'])->where('source_id', $a->id)->first()) {
            return $existing;
        }
        $lines = array_filter([
            $a->teams ? 'Teams: '.implode(', ', (array) $a->teams) : null,
            $a->availability ? 'Availability: '.$a->availability : null,
            $a->city ? 'City: '.$a->city : null,
            $a->occupation ? 'Occupation: '.$a->occupation : null,
            $a->notes ? "Notes: {$a->notes}" : null,
        ]);

        return self::firstOrCreate(
            ['source' => $old ? 'volunteer_old' : 'volunteer', 'source_id' => $a->id],
            [
                'member_id' => $a->member_id ?: Member::where('email', $a->email)->value('id'),
                'requester_name' => $a->name,
                'requester_email' => $a->email,
                'requester_phone' => $a->phone,
                'subject' => ($old ? 'Old volunteer sign-up: ' : 'Volunteer sign-up: ').$a->name,
                'body' => implode("\n", $lines) ?: 'New volunteer sign-up.',
                'category' => 'volunteer',
                'lang' => $a->lang ? strtolower($a->lang) : null,
            ],
        );
    }

    /**
     * Volunteer sign-ups from the last $days still "new" with no desk ticket get one, dated when they signed
     * up: ones that arrived through the old site's form and came in with Data sync (which adds sign-ups
     * quietly), or any whose ticket failed to save. Ones older than RECENT_VOLUNTEER_DAYS are tagged
     * "Old volunteer sign-up". Returns how many were made.
     */
    public static function backfillVolunteerTickets(int $days = self::RECENT_VOLUNTEER_DAYS): int
    {
        $made = 0;
        $recent = now()->subDays(self::RECENT_VOLUNTEER_DAYS);
        VolunteerApplication::where('status', 'new')
            ->where('created_at', '>=', now()->subDays($days))
            ->whereNotExists(fn ($q) => $q->from('tickets')->whereIn('source', ['volunteer', 'volunteer_old'])->whereColumn('source_id', 'volunteer_applications.id'))
            ->orderBy('id')
            ->each(function (VolunteerApplication $a) use (&$made, $recent) {
                $ticket = self::fromVolunteerApplication($a, $a->created_at < $recent);
                if ($ticket->wasRecentlyCreated) {
                    $ticket->forceFill(['created_at' => $a->created_at])->saveQuietly();
                    $made++;
                }
            });

        return $made;
    }

    public static function subjectFrom(?string $text): string
    {
        $t = trim(preg_replace('/\s+/', ' ', (string) $text));

        return $t === '' ? 'Question' : (mb_strlen($t) <= 90 ? $t : rtrim(mb_substr($t, 0, 89)).'…');
    }

    // ---- State changes ----

    /** Apply a status change, keeping the timing fields honest. */
    public function moveTo(string $status): void
    {
        if ($status === $this->status) {
            return;
        }
        if (in_array($status, ['resolved', 'closed'], true)) {
            $this->resolved_at ??= now();
        } else {
            $this->resolved_at = null;
        }
        if ($status !== 'open' && ! $this->first_response_at) {
            $this->first_response_at = now();
        }
        $this->status = $status;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function toApi(bool $withThread = false, bool $forMember = false): array
    {
        $data = [
            'id' => $this->id,
            'ref' => $this->ref,
            'source' => $this->source,
            'subject' => $this->subject,
            'body' => $this->body,
            'category' => $this->category,
            'lang' => $this->lang,
            'status' => $this->status,
            'priority' => $this->priority,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'first_response_at' => $this->first_response_at,
            'resolved_at' => $this->resolved_at,
            'rating' => $this->rating,
            'rating_comment' => $this->rating_comment,
            'confidential' => (bool) $this->confidential,
            'nudged_at' => $this->nudged_at,
        ];

        if (! $forMember) {
            $data['requester'] = [
                'name' => $this->requester_name,
                'email' => $this->requester_email,
                'phone' => $this->requester_phone,
                'member_id' => $this->member_id,
                'member_code' => $this->member?->member_code,
            ];
            $data['assignee'] = $this->assignee?->toPublic();
            $data['created_by'] = $this->creator?->toPublic();
            $data['comments_count'] = $this->comments_count ?? null;
        }

        if ($withThread) {
            $comments = $this->comments()->with(['agent', 'member'])->get();
            if ($forMember) {
                $comments = $comments->where('internal', false)->values();
            }
            $data['comments'] = $comments->map(fn (TicketComment $c) => $c->toApi($forMember))->all();
        }

        return $data;
    }
}
