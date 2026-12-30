<?php

namespace App\Models\Volunteers;

use App\Models\Concerns\LogsActivity;
use App\Models\People\Member;
use App\Services\Site\GoLive;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A city where volunteers hold events. Its page is public only after an admin approves it. */
#[Fillable(['slug', 'name', 'country', 'about', 'whatsapp_url', 'member_id', 'note', 'admin_note', 'status', 'decided_by', 'decided_at'])]
class VolunteerCity extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(VolunteerEvent::class, 'city_id');
    }

    public function url(): string
    {
        return GoLive::frontendUrl().'/city/'.$this->slug;
    }

    /** What anyone may see: the group link itself is only for signed-in members. */
    public function toPublic(): array
    {
        return $this->only(['slug', 'name', 'country', 'about']) + ['has_group' => filled($this->whatsapp_url)];
    }

    public function toManage(): array
    {
        return $this->toPublic() + $this->only(['id', 'whatsapp_url', 'note', 'admin_note', 'status']) + ['url' => $this->url()];
    }
}
