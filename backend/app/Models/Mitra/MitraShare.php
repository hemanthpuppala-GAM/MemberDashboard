<?php

namespace App\Models\Mitra;

use App\Models\People\Member;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** One link someone made to pass a teaching on. Its parent is the link it was received through. */
class MitraShare extends Model
{
    public const CHANNELS = ['whatsapp', 'instagram', 'status', 'link', 'qr', 'native', 'other'];

    protected $fillable = ['token', 'answer_id', 'parent_id', 'auto_parent', 'member_id', 'sharer_name', 'hops', 'channel', 'lang', 'opens', 'unique_opens', 'passes', 'askers', 'plays', 'subscribes', 'first_opened_at'];

    protected function casts(): array
    {
        return ['first_opened_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $s) {
            $s->token ??= self::newToken();
        });
    }

    public static function newToken(): string
    {
        do {
            $t = Str::lower(Str::random(9));
        } while (self::where('token', $t)->exists());

        return $t;
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(MitraAnswer::class, 'answer_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** First name only, Title Case, letters and spaces — what shows on the receiver's card. */
    public static function cleanName(?string $name): ?string
    {
        $n = trim(preg_replace('/[^\p{L}\p{M} .]/u', '', (string) $name) ?? '');
        $n = preg_replace('/\s+/u', ' ', $n) ?? $n;

        return $n === '' ? null : mb_substr(mb_convert_case($n, MB_CASE_TITLE, 'UTF-8'), 0, 40);
    }
}
