<?php

namespace App\Mail;

use App\Models\Content\VolunteerCategory;
use App\Models\People\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Your volunteer form reached us" mail to the person who signed up on /volunteer, in their language. */
class VolunteerReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    private const COPY = [
        'en' => [
            'subject' => 'Your volunteer sign-up is received — Golden Age Wisdom',
            'greeting' => 'Namaste :name,',
            'body' => 'Thank you for offering to serve. Your volunteer form has reached us and you are registered.',
            'teams' => 'You offered to help with: :teams',
            'next' => 'A coordinator will contact you by phone, WhatsApp or email. There is nothing more you need to do for now.',
            'contact' => 'To change anything, or if you did not fill in this form, write to :email.',
            'signoff' => 'Golden Age Wisdom seva team',
        ],
        'te' => [
            'subject' => 'మీ వాలంటీర్ నమోదు అందింది — Golden Age Wisdom',
            'greeting' => 'నమస్కారం :name,',
            'body' => 'సేవ చేయడానికి ముందుకు వచ్చినందుకు ధన్యవాదాలు. మీ వాలంటీర్ ఫారం మాకు అందింది. మీ నమోదు పూర్తయింది.',
            'teams' => 'మీరు ఎంచుకున్న సేవ: :teams',
            'next' => 'మా కోఆర్డినేటర్ ఫోన్, WhatsApp లేదా ఈమెయిల్ ద్వారా మిమ్మల్ని సంప్రదిస్తారు. ప్రస్తుతం మీరు ఇంకేమీ చేయనవసరం లేదు.',
            'contact' => 'ఏదైనా మార్చాలన్నా, లేదా ఈ ఫారం మీరు నింపకపోయినా, :email కు రాయండి.',
            'signoff' => 'Golden Age Wisdom సేవా బృందం',
        ],
        'kn' => [
            'subject' => 'ನಿಮ್ಮ ಸ್ವಯಂಸೇವಕ ನೋಂದಣಿ ತಲುಪಿದೆ — Golden Age Wisdom',
            'greeting' => 'ನಮಸ್ಕಾರ :name,',
            'body' => 'ಸೇವೆ ಮಾಡಲು ಮುಂದೆ ಬಂದಿದ್ದಕ್ಕೆ ಧನ್ಯವಾದಗಳು. ನಿಮ್ಮ ಸ್ವಯಂಸೇವಕ ಫಾರ್ಮ್ ನಮಗೆ ತಲುಪಿದೆ. ನಿಮ್ಮ ನೋಂದಣಿ ಪೂರ್ಣಗೊಂಡಿದೆ.',
            'teams' => 'ನೀವು ಆಯ್ಕೆ ಮಾಡಿದ ಸೇವೆ: :teams',
            'next' => 'ನಮ್ಮ ಸಂಯೋಜಕರು ಫೋನ್, WhatsApp ಅಥವಾ ಇಮೇಲ್ ಮೂಲಕ ನಿಮ್ಮನ್ನು ಸಂಪರ್ಕಿಸುತ್ತಾರೆ. ಸದ್ಯಕ್ಕೆ ನೀವು ಇನ್ನೇನೂ ಮಾಡಬೇಕಾಗಿಲ್ಲ.',
            'contact' => 'ಏನಾದರೂ ಬದಲಾಯಿಸಬೇಕಿದ್ದರೆ, ಅಥವಾ ಈ ಫಾರ್ಮ್ ನೀವು ತುಂಬಿಲ್ಲದಿದ್ದರೆ, :email ಗೆ ಬರೆಯಿರಿ.',
            'signoff' => 'Golden Age Wisdom ಸೇವಾ ತಂಡ',
        ],
    ];

    public function __construct(public VolunteerApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->copy()['subject']);
    }

    public function content(): Content
    {
        $copy = $this->copy();
        $teams = VolunteerCategory::whereIn('slug', $this->application->teams ?? [])->orderBy('sort_order')->pluck('name')->implode(', ');

        return new Content(
            html: 'emails.ask-received',
            text: 'emails.ask-received-text',
            with: [
                'greeting' => str_replace(':name', trim((string) $this->application->name), $copy['greeting']),
                'bodyLine' => implode("\n\n", array_filter([
                    $copy['body'],
                    $teams !== '' ? str_replace(':teams', $teams, $copy['teams']) : null,
                    $copy['next'],
                    str_replace(':email', (string) config('services.volunteers.email'), $copy['contact']),
                ])),
                'signoff' => $copy['signoff'],
            ],
        );
    }

    /** Languages without their own copy get English. */
    private function copy(): array
    {
        return self::COPY[strtolower((string) $this->application->lang)] ?? self::COPY['en'];
    }
}
