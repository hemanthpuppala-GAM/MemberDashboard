<?php

namespace App\Jobs;

use App\Mail\VolunteerCityMail;
use App\Models\Settings\Setting;
use App\Models\Volunteers\VolunteerCity;
use App\Services\Mail\SmtpSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** One email about a city page: to the admin (request) or the volunteer who asked for it (approved / declined). */
class SendVolunteerCityMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [300, 3600, 21600];

    public function __construct(public string $kind, public int $cityId) {}

    public function handle(): void
    {
        $city = VolunteerCity::with('member')->find($this->cityId);
        $to = $this->kind === 'request' ? Setting::adminEmail() : $city?->member?->email;
        if (! $city || ! filled($to)) {
            return;
        }
        SmtpSettings::apply();
        Mail::to($to)->send(new VolunteerCityMail($this->kind, $city));
    }
}
