<?php

namespace App\Models\Mitra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Another wording of a question, matched by meaning to an answer that already existed (Mitra::ask). */
class MitraAnswerAlias extends Model
{
    protected $fillable = ['answer_id', 'question', 'question_norm', 'lang', 'script', 'similarity', 'asks', 'tokens_in', 'tokens_out', 'rejected_at'];

    protected function casts(): array
    {
        return ['rejected_at' => 'datetime'];
    }

    protected $attributes = ['asks' => 1, 'tokens_in' => 0, 'tokens_out' => 0];

    public function answer(): BelongsTo
    {
        return $this->belongsTo(MitraAnswer::class, 'answer_id');
    }
}
