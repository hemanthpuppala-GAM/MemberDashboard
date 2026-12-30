<?php

namespace App\Jobs;

use App\Mail\VolunteerEventMail;
use App\Models\Settings\Setting;
use App\Models\Volunteers\VolunteerEvent;
use App\Models\Volunteers\VolunteerEventRegistration;
use App\Services\Mail\SmtpSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** One email about a volunteer event: to the admin (request), the host (decisions) or a person who registered. */
class SendVolunteerEventMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [300, 3600, 21600];

    public function __construct(public string $kind, public int $eventId, public ?int $registrationId = null) {}

    public function handle(): void
    {
        $event = VolunteerEvent::with('member')->find($this->eventId);
        $registration = $this->registrationId ? VolunteerEventRegistration::find($this->registrationId) : null;
        if (! $event || ($this->registrationId && ! $registration)) {
            return;
        }
        $to = $registration?->email ?? ($this->kind === 'request' ? Setting::adminEmail() : $event->member?->email);
        if (! filled($to)) {
            return;
        }
        SmtpSettings::apply();
        Mail::to($to)->send(new VolunteerEventMail($this->kind, $event, $registration));
    }
}
