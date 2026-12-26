<?php

namespace App\Jobs;

use App\Mail\Admin\NewVolunteerApplicationMail;
use App\Models\People\VolunteerApplication;
use App\Models\Settings\Setting;
use App\Services\Mail\SmtpSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** "New volunteer application" mail to the admin inbox, queued like SendVolunteerAck (separate, so one retry never repeats the other). */
class SendVolunteerAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [300, 3600, 21600];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public VolunteerApplication $application) {}

    public function handle(): void
    {
        SmtpSettings::apply();
        Mail::to(Setting::adminEmail())->send(new NewVolunteerApplicationMail($this->application));
    }

    public function failed(?\Throwable $e): void
    {
        Log::error('New-volunteer alert email failed: '.$e?->getMessage(), ['application_id' => $this->application->id]);
    }
}
