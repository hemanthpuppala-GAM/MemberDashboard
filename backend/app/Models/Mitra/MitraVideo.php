<?php

namespace App\Models\Mitra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One talk on the YouTube channel. Only `included` videos are searched for answers. */
class MitraVideo extends Model
{
    public const TYPES = ['teaching', 'practice', 'experience', 'event', 'other'];

    public const SPEAKERS = ['sir', 'sreedhar', 'member', 'other', 'mixed', 'unknown'];

    protected $fillable = ['code', 'title', 'url', 'language', 'kind', 'format', 'type', 'speaker', 'included', 'duration_s', 'segments', 'notes'];

    protected function casts(): array
    {
        return ['included' => 'boolean'];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(MitraChunk::class, 'video_id');
    }

    /** What kind of video a title describes, when the team hasn't said. */
    public static function guessType(string $title): string
    {
        $t = mb_strtolower($title);
        if (preg_match('/guided|meditation music|peace meditation|light language|deeksha|transmission|reprogramming/u', $t)) {
            return 'practice';
        }
        if (preg_match('/experience|transformed my life|journey|awakening through|shared by|\bgaru\b|pujari|healed my life/u', $t)
            || (preg_match('/\bby\b/u', $t) && ! preg_match('/hari ?krishna/u', $t))) {
            return 'experience';
        }
        if (preg_match('/event|brindavanam|gathering/u', $t)) {
            return 'event';
        }
        if (preg_match('/knowledge of the true spirit|questions? ?& ?answers|q ?& ?a|veda|upanishad|sanatana|moksh|మోక్షం|wisdom|hari ?krishna|dhyan|ధ్యాన|ಧ್ಯಾನ|satsang|teach/u', $t)) {
            return 'teaching';
        }

        return 'other';
    }

    /** Whose passages this video's are, outside the stretches speakers.json gives to someone else. */
    public function mainSpeaker(): string
    {
        return match ($this->speaker) {
            'sir', 'mixed' => 'sir',
            'sreedhar' => 'sreedhar',
            default => 'other', // a member, a guest or not known: never offered as a teacher's words
        };
    }

    public static function speakerFor(string $type): string
    {
        return match ($type) {
            'teaching', 'practice' => 'sir',
            'experience' => 'member',
            'event' => 'mixed',
            default => 'unknown',
        };
    }
}
