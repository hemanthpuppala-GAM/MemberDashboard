<?php

namespace App\Models\Mitra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A passage of a talk (about a minute of transcript, or one row of the team's Q&A sheet). */
class MitraChunk extends Model
{
    /** Only these speakers' passages answer questions; 'other' (guests, members) never does. */
    public const TEACHERS = ['sir', 'sreedhar'];

    public $timestamps = false;

    protected $fillable = ['video_id', 'code', 'source', 'start_s', 'end_s', 'lang', 'speaker', 'guided', 'text', 'text_en', 'question', 'answer', 'search_text'];

    protected $casts = ['guided' => 'boolean'];

    public function video(): BelongsTo
    {
        return $this->belongsTo(MitraVideo::class, 'video_id');
    }

    /** Text the model reads: the Q&A sheet's answer when there is one, else what was said. */
    public function passageText(): string
    {
        if ($this->source === 'qa') {
            return trim(($this->question ? 'Q: '.$this->question."\n" : '').'A: '.$this->answer);
        }

        return $this->text.($this->text_en ? "\n(English) ".$this->text_en : '');
    }

    /** Lower-cased words that LIKE searches run against. */
    public static function searchable(string ...$parts): string
    {
        $s = mb_strtolower(preg_replace('/\s+/u', ' ', implode(' ', array_filter($parts))));

        return trim(mb_substr($s, 0, 60000));
    }
}
