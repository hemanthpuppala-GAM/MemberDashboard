<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAudio;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Google Cloud speech, behind one optional key (GOOGLE_SPEECH_KEY). Voice in: the phone records plain WAV
 * (works on every browser, iPhone included) and the server transcribes it. Voice out: each answer is spoken
 * once per language and the MP3 kept, so it plays on phones that have no Telugu/Tamil/Kannada voice of their own.
 */
class Speech
{
    public static function enabled(): bool
    {
        return filled(config('mitra.speech.key'));
    }

    /** @return array{text: string, lang: string} */
    public static function transcribe(string $wav, string $lang): array
    {
        if (! self::enabled()) {
            throw new RuntimeException('Speech is not configured.');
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

    /** Path (public disk) of the spoken answer in this language, made now if needed; null when nothing to say. */
    public static function audioFor(MitraAnswer $answer, string $lang): ?string
    {
        if (! self::enabled() || ! $answer->found) {
            return null;
        }
        $lang = in_array($lang, Language::LANGS, true) ? $lang : $answer->lang;
        $text = $lang === 'en' ? ($answer->summary_en ?: $answer->summary_native) : ($lang === $answer->lang ? $answer->summary_native : $answer->summary_en);
        $text = mb_substr(trim((string) $text), 0, 700);
        if ($text === '') {
            return null;
        }
        $existing = MitraAudio::where('answer_id', $answer->id)->where('lang', $lang)->first();
        if ($existing && Storage::disk('public')->exists($existing->path)) {
            return $existing->path;
        }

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
        $path = "mitra/audio/{$answer->code}-{$lang}.mp3";
        Storage::disk('public')->put($path, $bytes);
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
