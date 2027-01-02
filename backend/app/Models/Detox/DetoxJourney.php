<?php

namespace App\Models\Detox;

use App\Models\People\Member;
use App\Models\People\PracticeSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** A member's 41 days. The letter, private notes, photos, feelings and enema tick never leave for an admin. */
#[Fillable([
    'member_id', 'group_id', 'starts_on', 'timezone', 'lang', 'meal_hour', 'doctor_advised', 'consented_at', 'letter', 'paused_on',
    'unwell_at', 'unwell_day', 'contacted_at', 'jar_made_on', 'jar_stirred_on', 'jar_in_use',
])]
class DetoxJourney extends Model
{
    public const LENGTH = 41;

    protected $hidden = ['letter'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'paused_on' => 'immutable_date', 'jar_made_on' => 'immutable_date', 'jar_stirred_on' => 'immutable_date',
            'consented_at' => 'datetime', 'unwell_at' => 'datetime', 'contacted_at' => 'datetime',
            'meal_hour' => 'float', 'doctor_advised' => 'boolean', 'jar_in_use' => 'boolean', 'letter' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (self $j) => Storage::disk('local')->deleteDirectory($j->photoFolder()));
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(DetoxGroup::class, 'group_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(DetoxDay::class, 'journey_id')->orderBy('day');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(DetoxNote::class, 'journey_id')->latest('id');
    }

    public function photoFolder(): string
    {
        return "detox/{$this->id}";
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->timezone)->toDateString());
    }

    /** Day number on their calendar: below 1 = not started yet, above 41 = over. It stands still during a pause. */
    public function rawDay(): int
    {
        $on = $this->paused_on ?? $this->today();

        return (int) CarbonImmutable::parse($this->starts_on->toDateString())->diffInDays(CarbonImmutable::parse($on->toDateString()), false) + 1;
    }

    public function currentDay(): int
    {
        return max(0, min(self::LENGTH, $this->rawDay()));
    }

    /** waiting | paused | active | done */
    public function state(): string
    {
        return match (true) {
            $this->rawDay() > self::LENGTH => 'done',
            $this->paused_on !== null => 'paused',
            $this->rawDay() < 1 => 'waiting',
            default => 'active',
        };
    }

    /** Today and yesterday can be filled in, so a late meal 2 is never lost. */
    public function canEdit(int $day): bool
    {
        $now = $this->rawDay();

        return $day >= 1 && $day <= self::LENGTH && ($day === $now || $day === $now - 1);
    }

    /** Journey days on which the member logged a meditation sit. */
    public function satDays(?iterable $sits = null): array
    {
        $start = CarbonImmutable::parse($this->starts_on->toDateString(), $this->timezone);
        $sits ??= PracticeSession::where('member_id', $this->member_id)->where('completed_at', '>=', $start->utc())->pluck('completed_at');
        $days = [];
        foreach ($sits as $at) {
            $d = (int) $start->diffInDays(CarbonImmutable::parse($at)->setTimezone($this->timezone)->startOfDay(), false) + 1;
            if ($d >= 1 && $d <= self::LENGTH) {
                $days[$d] = true;
            }
        }

        return $days;
    }
}
