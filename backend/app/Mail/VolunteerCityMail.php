<?php

namespace App\Mail;

use App\Models\Volunteers\VolunteerCity;
use App\Services\Site\GoLive;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VolunteerCityMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $kind, public VolunteerCity $city) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->kind) {
            'request' => "New city waiting for your approval: {$this->city->name}",
            'approved' => "Your city page is open: {$this->city->name}",
            'declined' => "About your city page: {$this->city->name}",
        });
    }

    public function content(): Content
    {
        $c = $this->city;
        $host = $c->member?->name ?? 'Volunteer';
        $request = $this->kind === 'request';

        return new Content(html: 'emails.volunteer-event', text: 'emails.volunteer-event-text', with: [
            'title' => "{$c->name}, {$c->country}",
            'greeting' => $request ? 'team' : $host,
            'line' => match ($this->kind) {
                'request' => "{$host} would like to open a page for this city. It is not on the website until you approve it.",
                'approved' => 'The page for your city is open. You can now add your events there. Share this link with people in your city: '.$c->url(),
                'declined' => 'Thank you for offering to open this city. We cannot open it now.',
            },
            'note' => $request ? $c->note : $c->admin_note,
            'rows' => array_filter(['City' => $c->name, 'Country' => $c->country, 'About' => $request ? $c->about : null, 'Phone' => $request ? $c->member?->phone : null, 'Email' => $request ? $c->member?->email : null]),
            'buttons' => [$request
                ? ['label' => 'Check and approve', 'url' => GoLive::frontendUrl().'/admin/volunteers/events?tab=cities']
                : ['label' => 'Open my events', 'url' => GoLive::frontendUrl().'/dashboard/events']],
        ]);
    }
}
