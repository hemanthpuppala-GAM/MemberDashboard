<?php

namespace App\Mail;

use App\Models\Content\VolunteerCategory;
use App\Models\People\VolunteerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Your volunteer form reached us" mail to the person who signed up on /volunteer, in the language they used the form in. */
class VolunteerReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    /** `team_names`: same wording as the form (frontend volunteerI18n.js); a slug missing here shows its Admin name. */
    private const COPY = [
        'en' => [
            'subject' => 'Your volunteer sign-up is received — Golden Age Wisdom',
            'greeting' => 'Namaste :name,',
            'body' => 'Thank you for offering to serve. Your volunteer form has reached us and you are registered.',
            'teams' => 'You offered to help with: :teams',
            'next' => 'A coordinator will contact you by phone, WhatsApp or email. There is nothing more you need to do for now.',
            'contact' => 'To change anything, or if you did not fill in this form, write to :email.',
            'signoff' => 'Golden Age Wisdom seva team',
            'team_names' => [],
        ],
        'te' => [
            'subject' => 'మీ వాలంటీర్ నమోదు అందింది — Golden Age Wisdom',
            'greeting' => 'నమస్కారం :name,',
            'body' => 'సేవ చేయడానికి ముందుకు వచ్చినందుకు ధన్యవాదాలు. మీ వాలంటీర్ ఫారం మాకు అందింది. మీ నమోదు పూర్తయింది.',
            'teams' => 'మీరు ఎంచుకున్న సేవ: :teams',
            'next' => 'మా కోఆర్డినేటర్ ఫోన్, WhatsApp లేదా ఈమెయిల్ ద్వారా మిమ్మల్ని సంప్రదిస్తారు. ప్రస్తుతం మీరు ఇంకేమీ చేయనవసరం లేదు.',
            'contact' => 'ఏదైనా మార్చాలన్నా, లేదా ఈ ఫారం మీరు నింపకపోయినా, :email కు రాయండి.',
            'signoff' => 'Golden Age Wisdom సేవా బృందం',
            'team_names' => [
                'events-setup' => 'కార్యక్రమాల ఏర్పాట్లు',
                'helpline' => 'హెల్ప్‌లైన్',
                'local-event' => 'మీ ఊరిలో కార్యక్రమాలు',
                'kundalini-share' => 'అనుభవాలు, సందేహాలు (అనుభవం ఉన్న ధ్యానులకు)',
                'donor' => 'విరాళ సభ్యులు',
                'social-media' => 'సోషల్ మీడియా',
                'tech' => 'టెక్నాలజీ',
                'as-needed' => 'ఇంకేదైనా, అవసరాన్ని బట్టి',
            ],
        ],
        'kn' => [
            'subject' => 'ನಿಮ್ಮ ಸ್ವಯಂಸೇವಕ ನೋಂದಣಿ ತಲುಪಿದೆ — Golden Age Wisdom',
            'greeting' => 'ನಮಸ್ಕಾರ :name,',
            'body' => 'ಸೇವೆ ಮಾಡಲು ಮುಂದೆ ಬಂದಿದ್ದಕ್ಕೆ ಧನ್ಯವಾದಗಳು. ನಿಮ್ಮ ಸ್ವಯಂಸೇವಕ ಫಾರ್ಮ್ ನಮಗೆ ತಲುಪಿದೆ. ನಿಮ್ಮ ನೋಂದಣಿ ಪೂರ್ಣಗೊಂಡಿದೆ.',
            'teams' => 'ನೀವು ಆಯ್ಕೆ ಮಾಡಿದ ಸೇವೆ: :teams',
            'next' => 'ನಮ್ಮ ಸಂಯೋಜಕರು ಫೋನ್, WhatsApp ಅಥವಾ ಇಮೇಲ್ ಮೂಲಕ ನಿಮ್ಮನ್ನು ಸಂಪರ್ಕಿಸುತ್ತಾರೆ. ಸದ್ಯಕ್ಕೆ ನೀವು ಇನ್ನೇನೂ ಮಾಡಬೇಕಾಗಿಲ್ಲ.',
            'contact' => 'ಏನಾದರೂ ಬದಲಾಯಿಸಬೇಕಿದ್ದರೆ, ಅಥವಾ ಈ ಫಾರ್ಮ್ ನೀವು ತುಂಬಿಲ್ಲದಿದ್ದರೆ, :email ಗೆ ಬರೆಯಿರಿ.',
            'signoff' => 'Golden Age Wisdom ಸೇವಾ ತಂಡ',
            'team_names' => [
                'events-setup' => 'ಕಾರ್ಯಕ್ರಮಗಳ ಸಿದ್ಧತೆ',
                'helpline' => 'ಸಹಾಯವಾಣಿ',
                'local-event' => 'ನಿಮ್ಮ ಊರಿನ ಕಾರ್ಯಕ್ರಮಗಳು',
                'kundalini-share' => 'ಅನುಭವಗಳು, ಸಂದೇಹಗಳು (ಅನುಭವಿ ಧ್ಯಾನಿಗಳಿಗೆ)',
                'donor' => 'ದಾನಿ ಸದಸ್ಯರು',
                'social-media' => 'ಸಾಮಾಜಿಕ ಮಾಧ್ಯಮ',
                'tech' => 'ತಂತ್ರಜ್ಞಾನ',
                'as-needed' => 'ಬೇರೆ ಏನಾದರೂ, ಅಗತ್ಯಕ್ಕೆ ತಕ್ಕಂತೆ',
            ],
        ],
        'ta' => [
            'subject' => 'உங்கள் தன்னார்வலர் பதிவு கிடைத்தது — Golden Age Wisdom',
            'greeting' => 'வணக்கம் :name,',
            'body' => 'சேவை செய்ய முன்வந்ததற்கு நன்றி. உங்கள் தன்னார்வலர் படிவம் எங்களுக்குக் கிடைத்தது. உங்கள் பதிவு முடிந்தது.',
            'teams' => 'நீங்கள் தேர்ந்தெடுத்த சேவை: :teams',
            'next' => 'எங்கள் ஒருங்கிணைப்பாளர் தொலைபேசி, WhatsApp அல்லது மின்னஞ்சல் மூலம் உங்களைத் தொடர்புகொள்வார். இப்போதைக்கு நீங்கள் வேறு எதுவும் செய்ய வேண்டியதில்லை.',
            'contact' => 'ஏதாவது மாற்ற வேண்டுமென்றாலோ, இந்தப் படிவத்தை நீங்கள் நிரப்பவில்லை என்றாலோ, :email முகவரிக்கு எழுதவும்.',
            'signoff' => 'Golden Age Wisdom சேவைக் குழு',
            'team_names' => [
                'events-setup' => 'நிகழ்ச்சி ஏற்பாடுகள்',
                'helpline' => 'உதவி மையம்',
                'local-event' => 'உங்கள் ஊரில் நிகழ்ச்சிகள்',
                'kundalini-share' => 'அனுபவங்கள், சந்தேகங்கள் (அனுபவமுள்ள தியானிகளுக்கு)',
                'donor' => 'நன்கொடை உறுப்பினர்',
                'social-media' => 'சமூக ஊடகம்',
                'tech' => 'தொழில்நுட்பம்',
                'as-needed' => 'வேறு ஏதாவது, தேவைக்கேற்ப',
            ],
        ],
        'hi' => [
            'subject' => 'आपका स्वयंसेवक पंजीकरण मिल गया — Golden Age Wisdom',
            'greeting' => 'नमस्ते :name,',
            'body' => 'सेवा के लिए आगे आने पर धन्यवाद। आपका स्वयंसेवक फ़ॉर्म हमें मिल गया है और आपका पंजीकरण हो गया है।',
            'teams' => 'आपकी चुनी हुई सेवा: :teams',
            'next' => 'हमारे समन्वयक फ़ोन, WhatsApp या ईमेल से आपसे संपर्क करेंगे। अभी आपको और कुछ करने की ज़रूरत नहीं है।',
            'contact' => 'कुछ बदलना हो, या यह फ़ॉर्म आपने नहीं भरा हो, तो :email पर लिखें।',
            'signoff' => 'Golden Age Wisdom सेवा टीम',
            'team_names' => [
                'events-setup' => 'कार्यक्रमों की तैयारी',
                'helpline' => 'हेल्पलाइन',
                'local-event' => 'अपने शहर के कार्यक्रम',
                'kundalini-share' => 'अनुभव और शंकाएँ (अनुभवी साधकों के लिए)',
                'donor' => 'दानदाता सदस्य',
                'social-media' => 'सोशल मीडिया',
                'tech' => 'टेक्नोलॉजी',
                'as-needed' => 'कुछ और, ज़रूरत के अनुसार',
            ],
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
        $teams = VolunteerCategory::whereIn('slug', $this->application->teams ?? [])->orderBy('sort_order')->pluck('name', 'slug')
            ->map(fn ($name, $slug) => $copy['team_names'][$slug] ?? $name)
            ->implode($copy['team_names'] ? ' · ' : ', '); // some translated names contain a comma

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
