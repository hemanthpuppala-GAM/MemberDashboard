<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** Dot-notation key catalogue — see BACKEND_DB_API_PLAN.md §3.9. */
    public const DEFAULTS = [
        'general.site_name' => 'Golden Age Wisdom',
        'general.tagline' => 'World peace through meditation',
        // Team inbox for new-question / volunteer / registration alerts and the test email.
        'general.admin_email' => 'info@goldenagewisdom.org',
        'general.default_language' => 'en',
        'general.timezone' => 'Asia/Kolkata',

        'social.youtube' => 'https://www.youtube.com/@GoldenAgeGurus',
        'social.instagram' => '',
        'social.facebook' => '',
        'social.whatsapp' => '',
        'social.phone' => '',
        'social.address' => '',

        // Support lines shown on the site and desk. Empty = use SUPPORT_PRIMARY / SUPPORT_WEB from .env.
        'support.primary' => '',
        'support.web' => '',

        // The one Zoom room the daily sits use. A Live Session without its own link joins here.
        'zoom.url' => '',
        'zoom.meeting_id' => '',
        'zoom.passcode' => '',

        // Kids Circle: the parents' WhatsApp group. Only registered families get it. Empty = KIDS_WHATSAPP_LINK from .env.
        'kids.whatsapp_link' => '',
        'detox.whatsapp_link' => '',

        'banner.enabled' => 'false',
        'banner.text' => 'Daily meditation is live now — join the circle.',
        'banner.cta_label' => 'Join now',
        'banner.cta_url' => '#meditate-now',

        'maintenance.enabled' => 'false',
        'maintenance.message' => "We'll be back shortly — thank you for your patience.",
        'maintenance.allowed_ips' => '',

        'appearance.logo_url' => '',
        'appearance.favicon_url' => '',

        'email.smtp_host' => '',
        'email.smtp_port' => '587',
        'email.smtp_user' => '',
        'email.smtp_password' => '',
        'email.notify_on_submission' => 'true',

        // Anthropic API: needed when the key is an organization-wide key (Console → Settings → Workspaces, e.g. wrkspc_01…).
        'advanced.anthropic_workspace_id' => '',
        // ElevenLabs (Dhyana Mitra voice). The key is write-only. Voice: a voice ID from the ElevenLabs library, or
        // Sir's own cloned voice (only with his consent; then approved answers are read in it, others in the default voice).
        'advanced.elevenlabs_api_key' => '',
        'advanced.elevenlabs_voice_id' => '',
        'advanced.elevenlabs_voice_is_sir' => 'false',
        // Google Gemini API key (write-only): Dhyana Mitra's meaning search. Blank = word search only.
        'advanced.gemini_api_key' => '',
        // Dhyana Mitra "faster answers": the answer step in fast mode (about twice as fast, twice the price).
        'advanced.mitra_fast_answers' => 'false',
    ];

    /** Never returned by GET /admin/settings — write-only. */
    public const WRITE_ONLY_KEYS = ['email.smtp_password', 'advanced.elevenlabs_api_key', 'advanced.gemini_api_key'];

    /** The detox group: sent only to members who have started the journey. */
    public static function detoxWhatsapp(): ?string
    {
        return trim((string) static::value('detox.whatsapp_link')) ?: null;
    }

    public static function kidsWhatsapp(): ?string
    {
        return trim((string) static::value('kids.whatsapp_link')) ?: (config('kids.whatsapp_link') ?: null);
    }

    public static function mitraFastAnswers(): bool
    {
        return static::value('advanced.mitra_fast_answers') === 'true';
    }

    public static function geminiKey(): ?string
    {
        $k = trim(static::value('advanced.gemini_api_key')) ?: trim((string) config('services.gemini.key'));

        return $k !== '' ? $k : null;
    }

    public static function elevenLabsKey(): ?string
    {
        $k = trim(static::value('advanced.elevenlabs_api_key')) ?: trim((string) config('services.elevenlabs.key'));

        return $k !== '' ? $k : null;
    }

    /** @return array{id: ?string, is_sir: bool} the chosen ElevenLabs voice (null id = the built-in default voice) */
    public static function elevenLabsVoice(): array
    {
        $id = trim(static::value('advanced.elevenlabs_voice_id')) ?: trim((string) config('services.elevenlabs.voice_id'));

        return ['id' => $id !== '' ? $id : null, 'is_sir' => static::value('advanced.elevenlabs_voice_is_sir') === 'true'];
    }

    /** Workspace the Anthropic API bills and rate-limits (Dhyana Mitra, the photo reader). Setting first, then .env. */
    public static function anthropicWorkspaceId(): ?string
    {
        $id = trim(static::value('advanced.anthropic_workspace_id')) ?: trim((string) config('services.anthropic.workspace_id'));

        return $id !== '' ? $id : null;
    }

    private static function value(string $key): string
    {
        return static::where('key', $key)->value('value') ?? static::DEFAULTS[$key];
    }

    public static function siteTimezone(): string
    {
        $tz = static::value('general.timezone');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Kolkata';
    }

    /** Support number (digits only): admin Settings first, then .env. */
    public static function supportNumber(string $which): string
    {
        $raw = static::value('support.'.$which);
        if (trim($raw) === '') {
            $raw = (string) config('services.support.'.$which);
        }

        return preg_replace('/\D/', '', $raw);
    }

    public static function zoomUrl(): ?string
    {
        return trim(static::value('zoom.url')) ?: null;
    }

    public static function adminEmail(): string
    {
        return static::value('general.admin_email');
    }

    public static function notifyOnSubmission(): bool
    {
        return static::value('email.notify_on_submission') === 'true';
    }
}
