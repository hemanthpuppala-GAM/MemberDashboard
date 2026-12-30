<?php

namespace App\Models\Volunteers;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['volunteer_event_id', 'name', 'email', 'phone', 'city', 'people', 'token'])]
class VolunteerEventRegistration extends Model
{
    protected $hidden = ['token'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(VolunteerEvent::class, 'volunteer_event_id');
    }
}
