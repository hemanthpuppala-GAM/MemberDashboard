<?php

namespace App\Models\Mitra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One "What's wrong?" report on an answer (after 👎). Open until an admin approves, hides or edits the answer. */
class MitraReport extends Model
{
    public const REASONS = ['wrong', 'missed_point', 'clip_time', 'other'];

    public const UPDATED_AT = null;

    protected $fillable = ['answer_id', 'reason', 'note', 'lang', 'member_id', 'visitor', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(MitraAnswer::class, 'answer_id');
    }
}
