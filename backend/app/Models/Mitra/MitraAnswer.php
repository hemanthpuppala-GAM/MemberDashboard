<?php

namespace App\Models\Mitra;

use App\Models\People\Member;
use App\Models\Support\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** An answer Dhyana Mitra gave (or couldn't give). Same question + language is served again from here. */
class MitraAnswer extends Model
{
    public const STATUSES = ['new', 'checked', 'approved', 'hidden']; // checked = passed the automatic checker

    public const CATEGORIES = ['wisdom', 'practice', 'experience', 'health', 'personal'];

    public const REASONS = ['answered', 'not_in_talks', 'offtopic', 'crisis', 'unclear', 'cap'];

    protected $fillable = [
        'code', 'question', 'question_norm', 'question_native', 'question_en', 'lang', 'script', 'found', 'reason', 'category',
        'confidence', 'flags', 'summary_native', 'summary_latin', 'summary_en', 'captions', 'clip_video', 'clip_start', 'clip_end', 'also',
        'clip_title', 'clip_lang', 'clip_speaker', 'sources', 'status', 'asks', 'llm_calls', 'model', 'tokens_in', 'tokens_out', 'member_id', 'ip_hash', 'ticket_id', 'q_vector', 'check_verdict', 'check_note', 'checked_at',
    ];

    protected $hidden = ['q_vector'];

    protected $attributes = ['asks' => 1, 'up' => 0, 'down' => 0, 'llm_calls' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'status' => 'new', 'found' => false, 'clip_speaker' => 'sir'];

    protected function casts(): array
    {
        return [
            'found' => 'boolean',
            'checked_at' => 'datetime',
            'flags' => 'array',
            'captions' => 'array',
            'also' => 'array',
            'sources' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->code ??= self::newCode();
        });
    }

    public static function newCode(): string
    {
        do {
            $code = Str::lower(Str::random(10));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** Cache key: lower-cased, no punctuation, one space. */
    public static function normalize(string $q): string
    {
        $q = mb_strtolower(trim($q));
        $q = preg_replace('/[\p{P}\p{S}]+/u', ' ', $q) ?? $q;
        $q = preg_replace('/\s+/u', ' ', $q) ?? $q;

        return mb_substr(trim($q), 0, 190);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(MitraReport::class, 'answer_id');
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(MitraAnswerAlias::class, 'answer_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(MitraShare::class, 'answer_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function audio(): HasMany
    {
        return $this->hasMany(MitraAudio::class, 'answer_id');
    }

    public function flag(string $name): bool
    {
        return (bool) (($this->flags ?? [])[$name] ?? false);
    }
}
