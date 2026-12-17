<?php

namespace App\Http\Controllers\Api\Public\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraReport;
use App\Models\People\Member;
use App\Models\Support\Ticket;
use App\Services\Mitra\CapReached;
use App\Services\Mitra\Language;
use App\Services\Mitra\Llm\LlmUnavailable;
use App\Services\Mitra\Mitra;
use App\Services\Mitra\OgCard;
use App\Services\Mitra\Sharer;
use App\Services\Mitra\Speech;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/** /mitra — Dhyana Mitra for the public: ask, open a shared teaching, pass it on, send to the team, speak and listen. */
class MitraController extends Controller
{
    private const LANG_CHOICES = ['auto', 'en', 'te', 'te_latn', 'ta', 'kn', 'hi'];

    /** Someone opened Mitra by scanning the "Scan to ask" QR (counted for Admin → Dhyana Mitra). */
    public function qrOpen()
    {
        Cache::add('mitra.qr_opens', 0);
        Cache::increment('mitra.qr_opens');

        return response()->json(['ok' => true]);
    }

    public function config(Request $request)
    {
        $lang = in_array($request->query('lang'), Language::LANGS, true) ? $request->query('lang') : 'en';

        return response()->json([
            'enabled' => Mitra::enabled(),
            'languages' => config('mitra.languages'),
            'speech' => Speech::enabled(),
            'read' => Speech::canRead(), // Listen: the narrator's voice, or no Listen button
            'teacher' => config('mitra.teacher'),
            'channel' => config('mitra.channel'),
            'samples' => Mitra::samples($lang),
        ]);
    }

    public function ask(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:'.Mitra::MAX_QUESTION],
            'lang' => ['nullable', Rule::in(self::LANG_CHOICES)],
            'region' => ['nullable', Rule::in(['in', 'us'])],
            'from' => ['nullable', 'string', 'max:12'], // came to Mitra through this share link
        ]);
        if (! empty($data['from'])) {
            Sharer::action($data['from'], $this->visitor($request), 'ask'); // a newcomer asked their own question
        }
        if (! Mitra::enabled()) {
            return response()->json(['message' => 'Dhyana Mitra is not switched on yet.', 'code' => 'disabled'], 503);
        }

        try {
            $answer = Mitra::ask($data['question'], $data['lang'] ?? null, $this->member(), $request->ip(), $data['region'] ?? null);
        } catch (CapReached) {
            return response()->json(['message' => 'Dhyana Mitra has answered a lot today and is resting. Please try tomorrow, or send your question to our team.', 'code' => 'cap', 'suggest' => Mitra::suggest($data['question'])], 429);
        } catch (LlmUnavailable $e) {
            // No answer can be written now, but Sir's own words may still help: the closest part of his talks.
            $resting = Mitra::isResting($e);

            return response()->json([
                'message' => $resting ? 'Dhyana Mitra is resting for now. Please try again later, or send your question to our team.' : 'Dhyana Mitra could not think just now. Please try again in a minute, or send your question to our team.',
                'code' => $resting ? 'resting' : 'busy',
                'why' => Mitra::whyUnavailable($e),
                'suggest' => Mitra::suggest($data['question']),
            ], 503);
        }

        $timing = implode(', ', array_map(fn ($k, $v) => "{$k};dur={$v}", array_keys(Mitra::$timings), Mitra::$timings));

        return response()->json(Mitra::present($answer) + ['related' => Mitra::related($answer)], 201)
            ->withHeaders($timing !== '' ? ['Server-Timing' => $timing] : []);
    }

    public function show(string $code)
    {
        $answer = $this->answer($code);

        return response()->json(Mitra::present($answer) + ['related' => Mitra::related($answer)]);
    }

    /**
     * The link preview for a shared answer (read by WhatsApp & co. through the site's og.php, never by people).
     * Not counted as an open. ?url= is the address that was shared (only goldenagewisdom.org addresses are kept).
     */
    public function og(Request $request, string $kind, string $id)
    {
        abort_unless(in_array($kind, ['s', 'a'], true) && preg_match('/^[A-Za-z0-9]{4,40}$/', $id), 404);
        $url = (string) $request->query('url', '');
        if (! preg_match('#^https://(www\.)?goldenagewisdom\.org/[A-Za-z0-9/_\-.]*$#', $url)) {
            $url = 'https://goldenagewisdom.org/mitra/'.$kind.'/'.$id;
        }

        return response(OgCard::html(OgCard::answerFor($kind, $id), $url, url('/api/v1/mitra/og-image'), $request->query('app') === 'other'), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'public, max-age=600',
        ]);
    }

    /** The preview picture: Guruji's clip with a gold ▶ and the Dhyana Mitra name (drawn once, then cached). */
    public function ogImage(string $code)
    {
        $answer = $code === 'default' ? null : OgCard::answerFor('a', $code);
        $path = OgCard::image($answer);
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    /** A pass-it-on link was opened. */
    public function shared(Request $request, string $token)
    {
        $share = Sharer::open($token, $this->visitor($request));
        abort_unless($share, 404, 'This link has expired or does not exist.');

        return response()->json(Mitra::present($share->answer, $share) + ['related' => Mitra::related($share->answer)]);
    }

    /** Through this share link someone played Guruji's clip or tapped Subscribe (once per device per link). */
    public function shareEvent(Request $request, string $token)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['play', 'subscribe'])]]);
        Sharer::action($token, $this->visitor($request), $data['action']);

        return response()->json(['ok' => true]);
    }

    /** One-way code for "this device" (address + browser): counts people without knowing who they are. */
    private function visitor(Request $request): string
    {
        return substr(hash('sha256', $request->ip().'|'.$request->userAgent().'|'.config('app.key')), 0, 32);
    }

    public function feedback(Request $request, string $code)
    {
        $data = $request->validate(['vote' => ['required', Rule::in(['up', 'down'])]]);
        $answer = $this->answer($code);
        $answer->increment($data['vote']);

        return response()->json(['up' => (int) $answer->up, 'down' => (int) $answer->down]);
    }

    /** 👎 → "What's wrong?": the team sees it in Admin → Dhyana Mitra → Answers → Reported. */
    public function report(Request $request, string $code)
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(MitraReport::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
            'lang' => ['nullable', 'string', 'max:8'],
        ]);
        $answer = $this->answer($code);
        $visitor = $this->visitor($request);
        // One open report per reason per device; a second tap only updates the note.
        $report = MitraReport::firstOrNew(['answer_id' => $answer->id, 'reason' => $data['reason'], 'visitor' => $visitor, 'resolved_at' => null]);
        $report->fill(['note' => trim((string) ($data['note'] ?? '')) ?: $report->note, 'lang' => $data['lang'] ?? null, 'member_id' => $this->member()?->id]);
        $report->created_at ??= now();
        $report->save();

        return response()->json(['ok' => true], 201);
    }

    public function share(Request $request, string $code)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:40'],
            'parent' => ['nullable', 'string', 'max:12'],
            'from' => ['nullable', 'string', 'max:12'], // the link that first brought this person to Mitra
            'channel' => ['nullable', 'string', 'max:12'],
            'lang' => ['nullable', Rule::in(Language::LANGS)],
        ]);
        $answer = $this->answer($code);
        $share = Sharer::create($answer, $data['parent'] ?? null, $data['name'] ?? null, $this->member(), $data['channel'] ?? 'link', $data['lang'] ?? $answer->lang, $data['from'] ?? null);

        return response()->json(['token' => $share->token, 'hops' => $share->hops, 'name' => $share->sharer_name], 201);
    }

    /** "Send to our team": the question becomes a desk ticket (source: Dhyana Mitra). */
    public function team(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:'.Mitra::MAX_QUESTION],
            'answer' => ['nullable', 'string', 'max:12'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'lang' => ['nullable', Rule::in(self::LANG_CHOICES)],
        ]);
        $member = $this->member();
        $answer = isset($data['answer']) ? MitraAnswer::where('code', $data['answer'])->first() : null;
        $lang = Language::fromChoice($data['lang'] ?? null)['lang'] ?? Language::detect($data['question'])['lang'];

        $why = match ($answer?->reason) {
            'crisis' => 'The asker may be in distress: please call them back soon.',
            'offtopic' => 'Dhyana Mitra judged it outside Sir\'s talks.',
            'cap' => 'Dhyana Mitra had reached its daily limit.',
            default => 'Dhyana Mitra could not find this in Sir\'s talks.',
        };
        $body = $data['question']."\n\n— Asked on Dhyana Mitra (/mitra) in ".Language::name($lang).'. '.$why
            .($answer?->question_en && $answer->question_en !== $data['question'] ? "\nIn English: {$answer->question_en}" : '');

        $ticket = new Ticket([
            'source' => 'mitra',
            'source_id' => $answer?->id,
            'member_id' => $member?->id,
            'requester_name' => $member?->name ?? ($data['name'] ?? null),
            'requester_email' => $member?->email,
            'requester_phone' => $data['phone'] ?? $member?->phone,
            'subject' => Ticket::subjectFrom($data['question']),
            'body' => $body,
            'category' => $answer?->reason === 'crisis' ? 'personal' : 'general',
            'lang' => $lang,
            'priority' => $answer?->reason === 'crisis' ? 'urgent' : 'normal',
        ]);
        $ticket->status = 'open';
        $ticket->save();
        if ($answer && ! $answer->ticket_id) {
            $answer->forceFill(['ticket_id' => $ticket->id])->save();
        }

        return response()->json(['ref' => $ticket->ref], 201);
    }

    /** Voice in: a short WAV recording → text (needs GOOGLE_SPEECH_KEY). */
    public function transcribe(Request $request)
    {
        abort_unless(Speech::enabled(), 404);
        $data = $request->validate([
            'audio' => ['required', 'file', 'max:3072'],
            'lang' => ['nullable', Rule::in(self::LANG_CHOICES)],
        ]);
        $lang = Language::fromChoice($data['lang'] ?? null)['lang'] ?? 'te';
        try {
            $heard = Speech::transcribe((string) file_get_contents($data['audio']->getRealPath()), $lang);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Could not hear that. Please try again, or type your question.'], 422);
        }
        if ($heard['text'] === '') {
            return response()->json(['message' => 'We did not hear any words. Please try again, or type your question.'], 422);
        }

        return response()->json($heard);
    }

    /** Voice out: the answer read aloud in `lang` (MP3, made once). */
    public function audio(Request $request, string $code)
    {
        abort_unless(Speech::canRead(), 404);
        $answer = $this->answer($code);
        $lang = in_array($request->query('lang'), Language::LANGS, true) ? $request->query('lang') : $answer->lang;
        $path = Speech::audioFor($answer, $lang);
        abort_unless($path, 404, 'No audio for this answer.');

        return response()->file(Storage::disk('public')->path($path), ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'public, max-age=86400']);
    }

    private function answer(string $code): MitraAnswer
    {
        return MitraAnswer::where('code', $code)->where('status', '!=', 'hidden')->firstOrFail();
    }

    private function member(): ?Member
    {
        $user = auth('sanctum')->user();

        return $user instanceof Member ? $user : null;
    }
}
