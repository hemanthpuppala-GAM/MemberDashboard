<?php

namespace App\Models\Detox;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One leaf. `private` (enema, feelings) is the member's alone: never add it to an admin response. */
#[Fillable(['journey_id', 'day', 'ticks', 'rules', 'colours', 'grown', 'private'])]
class DetoxDay extends Model
{
    public const TICKS = ['kanji', 'm1', 'm2', 'fast'];

    public const COLOURS = ['green', 'yellow', 'orange', 'red', 'purple', 'white', 'brown'];

    public const FEELINGS = ['energy', 'sleep', 'gut', 'mood'];

    protected $hidden = ['private'];

    protected function casts(): array
    {
        return ['day' => 'integer', 'ticks' => 'array', 'rules' => 'array', 'colours' => 'array', 'grown' => 'boolean', 'private' => 'encrypted:array'];
    }

    /** What the team may see. */
    public function toTeam(): array
    {
        return ['day' => $this->day, 'rules' => $this->rules, 'colours' => $this->colours, 'grown' => $this->grown] + $this->ticks;
    }

    public function toOwner(): array
    {
        return $this->toTeam() + ['enema' => (bool) ($this->private['enema'] ?? false), 'feel' => (object) ($this->private['feel'] ?? [])];
    }

    /** 0 to 5: four ticks, and the five golden rules together. A day with anything at all counts as 1. */
    public function marks(bool $sat): int
    {
        $rules = $this->rules;
        $rules[0] = $rules[0] || $sat;
        $n = count(array_filter($this->ticks)) + (count(array_filter($rules)) === 5 ? 1 : 0);

        return $n ?: (int) (array_filter($this->rules) || $this->colours);
    }
}
