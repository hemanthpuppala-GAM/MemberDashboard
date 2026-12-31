<?php

namespace App\Mail;

use App\Models\Volunteers\VolunteerEvent;
use App\Models\Volunteers\VolunteerEventRegistration;
use App\Services\Site\GoLive;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Every email about a volunteer event (see VolunteerEvents for who gets which kind). */
class VolunteerEventMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $kind, public VolunteerEvent $event, public ?VolunteerEventRegistration $registration = null) {}

    public function envelope(): Envelope
    {
        $t = $this->event->title;

        return new Envelope(subject: match ($this->registration ? "guest-{$this->kind}" : $this->kind) {
            'request' => "Event waiting for your approval: {$t}",
            'approved' => "Approved: {$t}",
            'changes' => "Please change a few things: {$t}",
            'declined' => "About your event request: {$t}",
            'cancelled', 'guest-cancelled' => "Cancelled: {$t}",
            'guest-registered' => "You are registered: {$t}",
            'guest-whatsapp' => "New WhatsApp link: {$t}",
            'guest-updated' => "Changed details: {$t}",
        });
    }

    public function content(): Content
    {
        $data = $this->registration ? $this->guest() : ($this->kind === 'request' ? $this->admin() : $this->host());

        return new Content(html: 'emails.volunteer-event', text: 'emails.volunteer-event-text', with: $data + ['title' => $this->event->title, 'note' => null, 'buttons' => [], 'rows' => []]);
    }

    private function guest(): array
    {
        $e = $this->event;
        $mine = $e->url().'?r='.$this->registration->token;
        $rows = ['When' => $e->when(), 'Where' => $e->place()];
        if ($this->kind === 'cancelled') {
            return ['greeting' => $this->registration->name, 'line' => 'We are sorry. This event will not take place.', 'rows' => $rows];
        }
        if ($e->mode !== 'online') {
            $rows += ['Address' => $e->address, 'Map' => $e->map_url];
        }
        $rows += ['Online link' => $e->join_url, 'Please bring' => $e->bring, 'Your host' => "{$e->host_name}, {$e->contact_phone}"];
        // The page opens the link saved at that moment, so an old email never leads to an old group.
        $buttons = array_filter([
            $e->groupLink() ? ['label' => 'Join the WhatsApp group', 'url' => $mine.'&go=whatsapp'] : null,
            ['label' => 'See the event', 'url' => $mine],
        ]);

        return [
            'greeting' => $this->registration->name,
            'line' => match ($this->kind) {
                'whatsapp' => 'The WhatsApp link for this event has changed. Please join with the new one.',
                'updated' => 'The time, place or link of this event has changed. Here are the new details.',
                default => $e->groupLink() ? 'You are registered. Please join the WhatsApp group: your host shares updates there.' : 'You are registered. Your host will share updates with you.',
            },
            'rows' => array_filter($rows),
            'buttons' => array_values($buttons),
        ];
    }

    private function host(): array
    {
        $e = $this->event;

        return [
            'greeting' => $e->member?->name ?? $e->host_name, // the member who added it gets this email
            'line' => match ($this->kind) {
                'approved' => 'Your event is approved and is now on the website. Share this link so people can register (they sign in as members first, it is free): '.$e->url(),
                'changes' => 'Thank you for offering this event. Please change what the team asks below, then send it again.',
                'declined' => 'Thank you for offering this event. We cannot hold it this time.',
                'cancelled' => 'The team has cancelled this event. Everyone who registered gets an email.',
            },
            'note' => $e->admin_note,
            'rows' => ['Event' => $e->title, 'When' => $e->when(), 'Where' => $e->place()],
            'buttons' => [['label' => 'Open my events', 'url' => GoLive::frontendUrl().'/dashboard/events']],
        ];
    }

    private function admin(): array
    {
        $e = $this->event;

        return [
            'greeting' => 'team',
            'line' => 'A member asks to hold this event. It is not on the website until you approve it.',
            'note' => $e->note,
            'rows' => array_filter([
                'Event' => $e->title, 'Hosted by' => $e->host_name, 'Added by' => $e->member?->name, 'When' => $e->when(), 'Where' => $e->place(), 'Address' => $e->address, 'About' => $e->description,
                'Places' => $e->capacity ?: 'No limit', 'Phone' => $e->contact_phone, 'Email' => $e->member?->email,
            ]),
            'buttons' => [['label' => 'Check and approve', 'url' => GoLive::frontendUrl().'/admin/volunteers/events']],
        ];
    }
}
