<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAudio;
use App\Models\Settings\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Voice in and voice out. Voice in: the phone records plain WAV (works on every browser, iPhone included) and the
 * server transcribes it. Voice out: each answer is spoken once per language and voice and the MP3 kept, so it plays
 * on phones that have no Telugu/Tamil/Kannada voice of their own.
 * Providers: ElevenLabs (key in Admin → Settings → Advanced or ELEVENLABS_API_KEY; Telugu, Kannada, Tamil, Hindi,
 * English; preferred when present) and Google Cloud Speech (GOOGLE_SPEECH_KEY).
 */
class Speech
{
    /** The built-in read-aloud voice (ElevenLabs "Bill": mature, calm) until the team picks one. */
    public const DEFAULT_VOICE = 'pqHfZKP75CvOlQylNhV4';

    private const ISO3 = ['tel' => 'te', 'kan' => 'kn', 'tam' => 'ta', 'hin' => 'hi', 'eng' => 'en'];

    public static function enabled(): bool
    {
        return self::elevenLabs() || filled(config('mitra.speech.key'));
    }

    public static function elevenLabs(): bool
    {
        return Setting::elevenLabsKey() !== null;
    }

    /** Which voice an answer is read in: "sir" (his cloned voice, approved answers only), "generic", or null when off. */
    public static function voiceKind(MitraAnswer $answer): ?string
    {
        if (! self::enabled() || ! $answer->found) {
            return null;
        }
        if (! self::elevenLabs()) {
            return 'generic';
        }
        $voice = Setting::elevenLabsVoice();

        return $voice['id'] && $voice['is_sir'] && $answer->status === 'approved' ? 'sir' : 'generic';
    }

    /** @return array{0: string, 1: string} voice id and a short tag for the cache file name */
    private static function voiceFor(MitraAnswer $answer): array
    {
        $voice = Setting::elevenLabsVoice();
        $id = $voice['id'];
        if (! $id || ($voice['is_sir'] && $answer->status !== 'approved')) {
            $id = self::DEFAULT_VOICE; // Sir's voice only reads what the team has approved
        }

        return [$id, substr(md5('el'.$id.config('services.elevenlabs.model')), 0, 8)];
    }

    /** @return array{text: string, lang: string} */
    public static function transcribe(string $wav, string $lang): array
    {
        if (! self::enabled()) {
            throw new RuntimeException('Speech is not configured.');
        }
        if (self::elevenLabs()) {
            return self::transcribeElevenLabs($wav, $lang);
        }
        [$rate, $channels] = self::wavInfo($wav);
        $primary = Language::bcp($lang);
        $alternatives = array_values(array_filter(array_map(fn ($l) => Language::bcp($l), ['te', 'en', 'kn', 'hi', 'ta']), fn ($c) => $c !== $primary));

        $res = Http::timeout(25)->post('https://speech.googleapis.com/v1/speech:recognize?key='.config('mitra.speech.key'), [
            'config' => [
                'encoding' => 'LINEAR16',
                'sampleRateHertz' => $rate,
                'audioChannelCount' => $channels,
                'languageCode' => $primary,
                'alternativeLanguageCodes' => array_slice($alternatives, 0, 3),
                'enableAutomaticPunctuation' => true,
            ],
            'audio' => ['content' => base64_encode($wav)],
        ]);
        if (! $res->successful()) {
            Log::warning('Dhyana Mitra: speech-to-text failed: '.$res->status().' '.mb_substr($res->body(), 0, 300));
            throw new RuntimeException('Could not hear that.');
        }
        $text = '';
        $heard = $primary;
        foreach ($res->json('results') ?? [] as $r) {
            $text .= ' '.($r['alternatives'][0]['transcript'] ?? '');
            $heard = $r['languageCode'] ?? $heard;
        }
        $code = strtolower(substr((string) $heard, 0, 2));

        return ['text' => trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 'lang' => in_array($code, Language::LANGS, true) ? $code : $lang];
    }

    /** Voice in through ElevenLabs Scribe: the language is detected (Telugu, Kannada, Tamil, Hindi, English…). */
    private static function transcribeElevenLabs(string $wav, string $lang): array
    {
        $res = Http::timeout(40)->withHeaders(['xi-api-key' => Setting::elevenLabsKey()])
            ->attach('file', $wav, 'question.wav')
            ->post('https://api.elevenlabs.io/v1/speech-to-text', ['model_id' => (string) config('services.elevenlabs.stt_model', 'scribe_v1'), 'diarize' => 'false']);
        if (! $res->successful()) {
            Log::warning('Dhyana Mitra: ElevenLabs speech-to-text failed: '.$res->status().' '.mb_substr($res->body(), 0, 300));
            throw new RuntimeException('Could not hear that.');
        }
        $code = strtolower(substr((string) $res->json('language_code'), 0, 3));
        $heard = self::ISO3[$code] ?? substr($code, 0, 2);

        return ['text' => trim(preg_replace('/\s+/u', ' ', (string) $res->json('text')) ?? ''), 'lang' => in_array($heard, Language::LANGS, true) ? $heard : $lang];
    }

    /** Path (public disk) of the spoken answer in this language, made now if needed; null when nothing to say. */
    public static function audioFor(MitraAnswer $answer, string $lang): ?string
    {
        if (! self::enabled() || ! $answer->found) {
            return null;
        }
        $lang = in_array($lang, Language::LANGS, true) ? $lang : $answer->lang;
        $text = $lang === 'en' ? ($answer->summary_en ?: $answer->summary_native) : ($lang === $answer->lang ? $answer->summary_native : $answer->summary_en);
        $text = Naming::publicize($text); // read aloud with his name, as on the card
        $text = mb_substr(trim((string) $text), 0, 700);
        if ($text === '') {
            return null;
        }
        $eleven = self::elevenLabs();
        [$voiceId, $tag] = $eleven ? self::voiceFor($answer) : [null, 'g'];
        $path = "mitra/audio/{$answer->code}-{$lang}-{$tag}.mp3"; // a new voice makes a new file
        $existing = MitraAudio::where('answer_id', $answer->id)->where('lang', $lang)->first();
        if ($existing && $existing->path === $path && Storage::disk('public')->exists($path)) {
            return $path;
        }

        if ($eleven) {
            $res = Http::timeout(60)->withHeaders(['xi-api-key' => Setting::elevenLabsKey(), 'Accept' => 'audio/mpeg'])
                ->post("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}?output_format=mp3_44100_64", [
                    'text' => $text,
                    'model_id' => (string) config('services.elevenlabs.model', 'eleven_v3'),
                    'language_code' => $lang,
                ]);
            if (! $res->successful() || strlen($res->body()) < 200) {
                Log::warning('Dhyana Mitra: ElevenLabs text-to-speech failed: '.$res->status().' '.mb_substr($res->body(), 0, 300));

                return null;
            }
            $bytes = $res->body();
        } else {
            $res = Http::timeout(25)->post('https://texttospeech.googleapis.com/v1/text:synthesize?key='.config('mitra.speech.key'), [
                'input' => ['text' => $text],
                'voice' => ['languageCode' => Language::bcp($lang), 'name' => config("mitra.speech.voices.{$lang}")],
                'audioConfig' => ['audioEncoding' => 'MP3', 'speakingRate' => 0.95],
            ]);
            if (! $res->successful() || ! $res->json('audioContent')) {
                Log::warning('Dhyana Mitra: text-to-speech failed: '.$res->status().' '.mb_substr($res->body(), 0, 300));

                return null;
            }
            $bytes = base64_decode((string) $res->json('audioContent'), true) ?: '';
        }
        Storage::disk('public')->put($path, $bytes);
        if ($existing && $existing->path !== $path) {
            Storage::disk('public')->delete($existing->path);
        }
        MitraAudio::updateOrCreate(['answer_id' => $answer->id, 'lang' => $lang], ['path' => $path, 'bytes' => strlen($bytes)]);

        return $path;
    }

    /** @return array{0: int, 1: int} sample rate, channels (from the WAV header; sensible defaults otherwise) */
    public static function wavInfo(string $wav): array
    {
        if (strlen($wav) >= 44 && substr($wav, 0, 4) === 'RIFF' && substr($wav, 8, 4) === 'WAVE') {
            $channels = unpack('v', substr($wav, 22, 2))[1] ?? 1;
            $rate = unpack('V', substr($wav, 24, 4))[1] ?? 16000;
            if ($rate >= 8000 && $rate <= 48000 && $channels >= 1 && $channels <= 2) {
                return [(int) $rate, (int) $channels];
            }
        }

        return [16000, 1];
    }
}
