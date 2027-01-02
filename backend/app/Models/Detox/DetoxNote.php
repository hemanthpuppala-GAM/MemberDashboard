<?php

namespace App\Models\Detox;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['journey_id', 'day', 'body', 'shared', 'photo'])]
class DetoxNote extends Model
{
    protected function casts(): array
    {
        return ['day' => 'integer', 'body' => 'encrypted', 'shared' => 'boolean'];
    }

    public function toOwner(): array
    {
        return $this->only(['id', 'day', 'body', 'shared', 'created_at']) + ['has_photo' => (bool) $this->photo];
    }
}
