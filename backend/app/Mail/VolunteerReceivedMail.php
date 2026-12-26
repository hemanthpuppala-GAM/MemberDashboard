<?php

namespace App\Mail;

use App\Models\Content\VolunteerCategory;
use App\Models\People\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Your volunteer form reached us" mail to the person who signed up on /volunteer. Always English, like the page itself. */
class VolunteerReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your volunteer sign-up is received — Golden Age Wisdom');
    }

    public function content(): Content
    {
        $teams = VolunteerCategory::whereIn('slug', $this->application->teams ?? [])->orderBy('sort_order')->pluck('name')->implode(', ');

        return new Content(
            html: 'emails.ask-received',
            text: 'emails.ask-received-text',
            with: [
                'greeting' => 'Namaste '.trim((string) $this->application->name).',',
                'bodyLine' => implode("\n\n", array_filter([
                    'Thank you for offering to serve. Your volunteer form has reached us and you are registered.',
                    $teams !== '' ? "You offered to help with: {$teams}" : null,
                    'A coordinator will contact you by phone, WhatsApp or email. There is nothing more you need to do for now.',
                    'To change anything, or if you did not fill in this form, write to '.config('services.volunteers.email').'.',
                ])),
                'signoff' => 'Golden Age Wisdom seva team',
            ],
        );
    }
}
