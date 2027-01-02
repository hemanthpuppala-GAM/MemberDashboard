<?php

namespace App\Models\Detox;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** People who begin the 41 days on the same date. */
#[Fillable(['name', 'starts_on'])]
class DetoxGroup extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date'];
    }

    public function journeys(): HasMany
    {
        return $this->hasMany(DetoxJourney::class, 'group_id');
    }
}
