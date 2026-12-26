<?php

namespace App\Jobs;

use App\Mail\VolunteerReceivedMail;
use App\Models\People\VolunteerApplication;
use App\Services\Mail\SmtpSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The acknowledgement for one volunteer sign-up. Queued so a slow or failing mail server never keeps
 * the visitor waiting on the form; the scheduler's queue:work picks it up within a minute.
 */
class SendVolunteerAck implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Seconds before each retry: a mailbox fixed within the day still sends the mail. */
    public array $backoff = [300, 3600, 21600];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public VolunteerApplication $application) {}

    public function handle(): void
    {
        SmtpSettings::apply();
        Mail::to($this->application->email)->send(new VolunteerReceivedMail($this->application));
    }

    public function failed(?\Throwable $e): void
    {
        Log::error('Volunteer acknowledgement email failed: '.$e?->getMessage(), ['application_id' => $this->application->id]);
    }
}
