<?php

namespace App\Services\Volunteers;

use App\Jobs\SendVolunteerCityMail;
use App\Models\Auth\User;
use App\Models\People\Member;
use App\Models\Volunteers\VolunteerCity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** City pages: an approved volunteer opens one, an admin approves it, then events can be added in that city. */
class VolunteerCities
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'country' => ['required', 'string', 'min:2', 'max:80'],
            'about' => ['nullable', 'string', 'max:1000'],
            'whatsapp_url' => VolunteerEvents::WHATSAPP,
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function propose(Member $member, array $data): VolunteerCity
    {
        $city = VolunteerCity::create(self::columns($data) + ['member_id' => $member->id, 'status' => 'pending']);
        self::mail('request', $city);

        return $city;
    }

    /** The volunteer corrects a page that is not open; a declined one goes back to the admin. */
    public static function revise(VolunteerCity $city, array $data): VolunteerCity
    {
        abort_if($city->status === 'approved', 422, 'This city page is already open. Please ask the admin team to change it.');
        $again = $city->status === 'declined';
        $city->update(self::columns($data, $city) + ['status' => 'pending']);
        if ($again) {
            self::mail('request', $city);
        }

        return $city;
    }

    /** Admin adds a city (open at once) or edits one. */
    public static function adminSave(?VolunteerCity $city, array $data, User $admin): VolunteerCity
    {
        if (! $city) {
            return VolunteerCity::create(self::columns($data) + ['status' => 'approved', 'decided_by' => $admin->id, 'decided_at' => now()]);
        }
        $city->update(self::columns($data, $city));
        if ($city->wasChanged('name')) {
            $city->events()->update(['city' => $city->name]);
        }

        return $city;
    }

    /** Open the page, or decline / close it. */
    public static function decide(VolunteerCity $city, string $status, ?string $note, User $admin): VolunteerCity
    {
        $changed = $city->status !== $status;
        $city->update(['status' => $status, 'admin_note' => $note, 'decided_by' => $admin->id, 'decided_at' => now()]);
        if ($changed) {
            self::mail($status, $city);
        }

        return $city;
    }

    /** One page per city and country. Two cities with one name get the country in the second one's address. */
    private static function columns(array $data, ?VolunteerCity $city = null): array
    {
        $data['name'] = Str::squish($data['name']);
        $data['country'] = Str::squish($data['country']);
        $others = VolunteerCity::when($city, fn ($q) => $q->whereKeyNot($city->id));
        $same = (clone $others)->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->whereRaw('LOWER(country) = ?', [mb_strtolower($data['country'])])->first();
        if ($same) {
            throw ValidationException::withMessages(['name' => $same->status === 'approved'
                ? 'This city already has a page. Choose it when you add your event.'
                : 'This city was already sent to the team. Please ask them about it.']);
        }
        if ($city?->status === 'approved') {
            return $data; // its address is already shared
        }
        $slug = Str::slug($data['name']) ?: 'city-'.strtolower(Str::random(5));
        if ((clone $others)->where('slug', $slug)->exists()) {
            $slug .= '-'.(Str::slug($data['country']) ?: strtolower(Str::random(5)));
        }
        if ((clone $others)->where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        return $data + ['slug' => $slug];
    }

    private static function mail(string $kind, VolunteerCity $city): void
    {
        try {
            SendVolunteerCityMail::dispatch($kind, $city->id)->onConnection('database');
        } catch (\Throwable $e) {
            Log::warning("Could not queue city page email ({$kind}): ".$e->getMessage(), ['city_id' => $city->id]);
        }
    }
}
