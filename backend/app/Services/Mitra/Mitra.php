<?php

namespace App\Services\Mitra;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAnswerAlias;
use App\Models\Mitra\MitraShare;
use App\Models\Mitra\MitraVideo;
use App\Models\People\Member;
use App\Models\Settings\Setting;
use App\Services\Mitra\Llm\ClaudeLlm;
use App\Services\Mitra\Llm\FakeLlm;
use App\Services\Mitra\Llm\LlmUnavailable;
use App\Services\Mitra\Llm\MitraLlm;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Dhyana Mitra: one question in → one answer card out.
 * understand (language, search words) → retrieve (passages of Sir's talks) → answer (only from those passages).
 * The same question in the same language is served from the stored answer, so repeats cost nothing.
 */
class Mitra
{
    public const MAX_QUESTION = 500;

    public static function enabled(): bool
    {
        return (bool) config('mitra.enabled') && (config('mitra.llm') === 'fake' || ClaudeLlm::configured());
    }

    /** Milliseconds per step of the last ask (sent as a Server-Timing header, for measuring speed). */
    public static array $timings = [];

    private static function timed(string $step, callable $fn): mixed
    {
        $t = microtime(true);
        try {
            return $fn();
        } finally {
            self::$timings[$step] = (int) round((microtime(true) - $t) * 1000) + (self::$timings[$step] ?? 0);
        }
    }

    public static function llm(): MitraLlm
    {
        return config('mitra.llm') === 'fake' ? new FakeLlm : new ClaudeLlm;
    }

    /** @throws CapReached when today's model budget is spent */
    /** The nightly topic check asks like a person would, but is not counted as a question asked (TopicCheck). */
    private static bool $quiet = false;

    /** @template T @param callable(): T $fn @return T */
    public static function quietly(callable $fn): mixed
    {
        self::$quiet = true;
        try {
            return $fn();
        } finally {
            self::$quiet = false;
        }
    }

    public static function ask(string $text, ?string $langChoice, ?Member $member, ?string $ip, ?string $region = null): MitraAnswer
    {
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 0, self::MAX_QUESTION);
        if ($text === '') {
            throw new RuntimeException('empty');
        }
        $choice = Language::fromChoice($langChoice);
        $local = Language::detect($text);
        $lang = $choice['lang'] ?? $local['lang'];
        $script = $choice['script'] ?? $local['script'];
        $norm = MitraAnswer::normalize($text);

        $cached = MitraAnswer::where('question_norm', $norm)->where('lang', $lang)->where('script', $script)
            ->where('status', '!=', 'hidden')->orderByDesc('found')->orderByDesc('id')->first();
        // A "not in the talks" answer is only reused while the library is unchanged: once talks are added
        // (or switched on in Admin → Talks) the question is answered afresh.
        if ($cached && ! $cached->found && ! in_array($cached->reason, ['crisis', 'offtopic'], true)
            && $cached->status === 'new' && $cached->created_at < MitraVideo::max('updated_at')) {
            $cached = null;
        }
        // Partial answers (what Guruji says in general, when he never spoke about the asker's exact case) came later:
        // an earlier "not in the talks" is asked afresh once, so such a question can get its partial answer now.
        if ($cached && ! $cached->found && in_array($cached->reason, ['not_in_talks', 'unclear'], true) && $cached->status !== 'approved'
            && $cached->created_at < self::partialSince() && Carbon::now() >= self::partialSince()) {
            $cached = null;
        }
        // Answered before meaning search went on and never approved: answer it again with the better search.
        $since = self::meaningSince();
        // A stored "off topic" reply is re-checked against the talks (the first step used to refuse Guruji's wider
        // subjects, such as tensor rings): if the talks are close, the question is answered properly this time.
        if ($cached && $cached->reason === 'offtopic' && ($v = Embeddings::question($text)) !== null && self::closeToTalks($text, $v)) {
            $cached = null;
        }
        // Any stored "no answer" (off topic, not in the talks, unclear) from before the latest change is asked afresh:
        // the change may be exactly what lets it be answered. Crisis replies stay.
        if ($cached && ! $cached->found && $cached->reason !== 'crisis' && $cached->status !== 'approved' && $since && $cached->created_at < $since) {
            $cached = null;
        }
        // Only answers the team approved are kept; "new" and automatically "checked" ones follow the ranking of the day.
        if ($cached && $cached->found && in_array($cached->status, ['new', 'checked'], true) && $since && $cached->created_at < $since) {
            $cached = null;
        }
        if ($cached) {
            self::$quiet || $cached->increment('asks');

            return $cached->refresh();
        }
        // The same wording was matched by meaning before: serve that answer at once.
        $alias = MitraAnswerAlias::where('question_norm', $norm)->where('lang', $lang)->where('script', $script)->whereNull('rejected_at')
            ->whereHas('answer', fn ($q) => $q->where('status', '!=', 'hidden')->where('found', true))->first();
        // The same refresh rule as above: a wording linked to an answer written before the latest change (and not
        // approved by the team) is unlinked, so it is answered afresh.
        if ($alias && $since && $alias->answer->status !== 'approved' && $alias->answer->created_at < $since) {
            $alias->delete();
            $alias = null;
        }
        if ($alias) {
            if (! self::$quiet) {
                $alias->increment('asks');
                $alias->answer->increment('asks');
            }

            return $alias->answer->refresh();
        }

        // Asked before in other words? Reuse that answer (meaning match, confirmed by a quick model check).
        self::$timings = [];
        $vector = self::timed('embed', fn () => Embeddings::question($text));
        if ($vector !== null && ($reused = self::timed('reuse', fn () => self::reuseByMeaning($text, $norm, $lang, $script, $vector)))) {
            return $reused;
        }

        if (self::capReached()) {
            throw new CapReached;
        }

        $llm = self::llm();
        $u = self::timed('understand', fn () => $llm->understand($text, $choice ? Language::name($lang).($script === 'latin' ? ' (English letters)' : '') : null));
        // The asker's own choice wins; otherwise trust the model, then the script we saw.
        if (! $choice) {
            $lang = in_array($u['lang'], Language::LANGS, true) ? $u['lang'] : $lang;
            $script = $lang === 'en' ? 'native' : ($u['script'] ?: $script);
        }
        $u['lang'] = $lang;
        $u['script'] = $script;
        $u['question'] = $text;
        $u['question_en'] = $u['question_en'] ?: $text;
        $usageIn = $u['usage']['in'];
        $usageOut = $u['usage']['out'];
        $calls = 1;

        $base = [
            'question' => $text, 'question_norm' => $norm, 'question_en' => $u['question_en'], 'lang' => $lang, 'script' => $script,
            'member_id' => $member?->id, 'ip_hash' => $ip ? substr(hash('sha256', $ip.config('app.key')), 0, 32) : null,
            'model' => $u['usage']['model'],
            'asks' => self::$quiet ? 0 : 1,
            'q_vector' => $vector,
        ];

        if ($u['intent'] === 'crisis') {
            return MitraAnswer::create($base + ['found' => false, 'reason' => 'crisis', 'category' => 'personal', 'flags' => ['health' => false, 'personal' => true, 'crisis' => true], 'llm_calls' => $calls, 'tokens_in' => $usageIn, 'tokens_out' => $usageOut]);
        }
        // "Off topic" is double-checked against the talks: Guruji teaches far beyond meditation (pyramids, tensor
        // rings, crystals, other dimensions…). If a passage is this close in meaning, it is his topic after all.
        if ($u['intent'] === 'offtopic' && $vector !== null && self::closeToTalks($text, $vector)) {
            $u['intent'] = 'teaching';
        }
        if (in_array($u['intent'], ['offtopic', 'chitchat'], true)) {
            return MitraAnswer::create($base + ['found' => false, 'reason' => 'offtopic', 'flags' => ['health' => false, 'personal' => false, 'crisis' => false], 'llm_calls' => $calls, 'tokens_in' => $usageIn, 'tokens_out' => $usageOut]);
        }

        return MitraAnswer::create(self::compose($llm, $u, $text, $vector, $base, $calls, $usageIn, $usageOut));
    }

    /**
     * Retrieve passages and compose the answer: the row to store. Also used by the automatic checker to answer
     * again with more passages and the checker's note ($hint) when the first answer missed Sir's main point.
     */
    public static function compose(MitraLlm $llm, array $u, string $text, ?string $vector, array $base, int $calls, int $usageIn, int $usageOut, ?int $limit = null, ?string $hint = null): array
    {
        $limit ??= (int) config('mitra.passages', 8);
        $script = $u['script'];
        $keywords = array_merge($u['keywords'], preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $passages = self::timed('search', fn () => Retriever::search($keywords, $limit, $text, $vector, $u['question_en'], (bool) ($u['mind_topic'] ?? false), $u['lang']));
        if ($passages === []) {
            return $base + ['found' => false, 'reason' => 'not_in_talks', 'category' => $u['intent'] === 'health' ? 'health' : null, 'flags' => ['health' => $u['intent'] === 'health', 'personal' => $u['intent'] === 'personal', 'crisis' => false], 'llm_calls' => $calls, 'tokens_in' => $usageIn, 'tokens_out' => $usageOut];
        }

        $forModel = array_map(fn ($p) => ['start' => $p['start'], 'end' => $p['end'], 'text' => $p['text'], 'title' => $p['chunk']->video->title, 'guided' => $p['chunk']->guided, 'lang' => $p['chunk']->video->language, 'kind' => $p['chunk']->source, 'code' => $p['chunk']->code, 'speaker' => $p['chunk']->speaker], $passages);
        $a = self::timed('answer', fn () => $llm->answer($u + ['hint' => $hint], $forModel));
        $calls++;
        $usageIn += $a['usage']['in'];
        $usageOut += $a['usage']['out'];

        $row = $base + [
            'found' => $a['found'],
            'reason' => $a['reason'],
            'category' => $a['category'],
            'confidence' => max(0, min(100, $a['confidence'])),
            'flags' => $a['flags'] + ['health' => $u['intent'] === 'health'],
            'question_native' => $a['question_native'],
            'summary_native' => $a['summary_native'],
            'summary_latin' => $script === 'latin' ? $a['summary_latin'] : null,
            'summary_en' => $a['summary_en'],
            'captions' => $a['captions'],
            'sources' => array_map(fn ($p) => $p['chunk']->id, $passages),
            'llm_calls' => $calls,
            'model' => $a['usage']['model'],
            'tokens_in' => $usageIn,
            'tokens_out' => $usageOut,
        ];
        // Health shows "Also consult your doctor": set if either model step, or the answer's own category, says so.
        if ($u['intent'] === 'health' || $a['category'] === 'health') {
            $row['flags']['health'] = true;
        }
        $row['also'] = null;
        if ($a['found'] && $a['clip']) {
            $p = $passages[$a['clip']['passage']] ?? $passages[0];
            // The clip must stay inside the passage Sir was quoted from, and be 20–180 s long.
            $start = max($p['start'], min($a['clip']['start'], $p['end'] - 20));
            $end = min($p['end'] + 15, max($a['clip']['end'], $start + 20));
            $end = min($end, $start + 180);
            $row += ['clip_video' => $p['chunk']->code, 'clip_start' => $start, 'clip_end' => $end, 'clip_title' => $p['chunk']->video->title, 'clip_lang' => $p['chunk']->video->language, 'clip_speaker' => $p['chunk']->speaker];
            // "Also in Guruji's talks": a second passage, only from another video, kept inside its passage.
            $q = ($a['also'] ?? null) ? ($passages[$a['also']['passage']] ?? null) : null;
            if ($q && $q['chunk']->code !== $p['chunk']->code) {
                $aStart = max($q['start'], min($a['also']['start'], $q['end'] - 20));
                $row['also'] = ['video' => $q['chunk']->code, 'start' => (int) $aStart, 'title' => $q['chunk']->video->title, 'lang' => $q['chunk']->video->language, 'speaker' => $q['chunk']->speaker];
            }
        }
        if ($a['found'] && ! $a['summary_native']) {
            $row['found'] = false;
            $row['reason'] = 'unclear';
        }

        return $row;
    }

    /** When partial answers started (widened to specific details on 24 Dec): earlier "not in the talks" replies are asked afresh. */
    public const PARTIAL_SINCE = '2026-12-24 16:00:00';

    /** The setting is written by the migration that ships a wider rule, so the date is the moment it went live. */
    public static function partialSince(): Carbon
    {
        return Carbon::parse(Setting::where('key', 'mitra.partial_since')->value('value') ?: self::PARTIAL_SINCE);
    }

    /** When meaning search went on (null while it is off): unapproved answers from before it are not reused. */
    public static function meaningSince(): ?Carbon
    {
        $st = Embeddings::status();

        return $st['ready'] && $st['since'] ? Carbon::parse($st['since']) : null;
    }

    /** Earlier answers this close in meaning go to the model check; below it they are only the same topic. */
    private const REUSE_FLOOR = 0.80;

    private const REUSE_POOL = 3;

    private static function reuseByMeaning(string $text, string $norm, string $lang, string $script, string $vector): ?MitraAnswer
    {
        // Answers the team already said are not this question.
        $rejected = MitraAnswerAlias::where('question_norm', $norm)->where('lang', $lang)->where('script', $script)
            ->whereNotNull('rejected_at')->pluck('answer_id')->all();
        $since = self::meaningSince();
        $pool = [];
        MitraAnswer::query()->whereNotIn('id', $rejected)->where('found', true)
            ->whereDoesntHave('reports', fn ($r) => $r->whereNull('resolved_at')) // reported 👎: not spread to other wordings till the team looks
            ->when($since, fn ($q) => $q->where(fn ($w) => $w->where('status', 'approved')->orWhere('created_at', '>=', $since)))->where('status', '!=', 'hidden')->where('lang', $lang)->where('script', $script)
            ->whereNotNull('q_vector')->select(['id', 'question', 'question_en', 'q_vector', 'status'])
            ->chunkById(500, function ($rows) use (&$pool, $vector) {
                foreach ($rows as $r) {
                    $v = is_resource($r->q_vector) ? stream_get_contents($r->q_vector) : (string) $r->q_vector;
                    $sim = Embeddings::similarity($vector, $v);
                    if ($sim >= self::REUSE_FLOOR) {
                        // An answer the team approved wins a near tie.
                        $pool[] = ['id' => $r->id, 'question' => $r->question, 'question_en' => $r->question_en, 'similarity' => round($sim, 4), 'rank' => $sim + ($r->status === 'approved' ? 0.02 : ($r->status === 'checked' ? 0.01 : 0))];
                    }
                }
            });
        if ($pool === []) {
            return null;
        }
        usort($pool, fn ($a, $b) => $b['rank'] <=> $a['rank']);
        $pool = array_slice($pool, 0, self::REUSE_POOL);

        try {
            $check = self::llm()->sameQuestion($text, $pool);
        } catch (LlmUnavailable) {
            return null; // no check, no reuse: answer it fresh
        }
        if ($check['match'] === null || ! isset($pool[$check['match']])) {
            return null;
        }
        $hit = $pool[$check['match']];
        $answer = MitraAnswer::find($hit['id']);
        if (! $answer) {
            return null;
        }
        $alias = MitraAnswerAlias::firstOrNew(['question_norm' => $norm, 'lang' => $lang, 'script' => $script]);
        if (! $alias->exists || $alias->rejected_at) {
            // (A wording unlinked from one answer may still match another one.)
            $alias->fill(['answer_id' => $answer->id, 'question' => mb_substr($text, 0, 500), 'similarity' => $hit['similarity'], 'asks' => self::$quiet ? 0 : 1, 'rejected_at' => null,
                'tokens_in' => $check['usage']['in'], 'tokens_out' => $check['usage']['out']])->save();
        }
        self::$quiet || $answer->increment('asks');

        return $answer->refresh();
    }

    /** A question this close in meaning to some passage is about something Guruji has spoken on (measured: his
     * topics 0.70–0.73; cricket, horoscopes, stocks, trivia 0.53–0.66). */
    private const TOPIC_FLOOR = 0.69;

    private static function closeToTalks(string $text, string $vector): bool
    {
        try {
            $near = Embeddings::nearest($text, Retriever::allowed(), 1, $vector);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        if ($near === []) {
            return false;
        }
        $sim = (float) reset($near);
        if ($sim >= self::TOPIC_FLOOR) {
            return true;
        }

        // A bare word or two ("pyramid", "aura", "anti aging") scores lower in meaning than a full question. Such a
        // question is his topic when it is nearly as close AND one of its words is in his talks a few times (but is
        // not a common word): measured, "pyramid" 0.68 and 20 passages, "aura" 27; cricket, bitcoin, horoscope 0;
        // modi, astrology 1.
        $words = Terms::tokenize($text);
        if ($sim < self::SHORT_FLOOR || count($words) > 3) {
            return false;
        }
        foreach ($words as $w) {
            if (mb_strlen($w) >= 3) {
                $n = Terms::passagesWith($w);
                if ($n >= (int) config('mitra.short_topic_passages', 3) && $n <= 400) {
                    return true;
                }
            }
        }

        return false;
    }

    private const SHORT_FLOOR = 0.65;

    /** How close in meaning a passage must be to be offered as "may help" when no answer can be written. */
    private const SUGGEST_FLOOR = 0.68;

    /**
     * When Claude cannot answer (resting, busy, daily cap): the part of Sir's talks closest in meaning to the
     * question, found with meaning search alone (Gemini, not Claude). Null when nothing is close enough.
     *
     * @return array{video: string, start: int, end: int, title: string, lang: string, url: string}|null
     */
    public static function suggest(string $text): ?array
    {
        $text = trim($text);
        if ($text === '' || ! Embeddings::configured()) {
            return null;
        }
        try {
            $vector = Embeddings::question($text);
            $near = $vector ? Embeddings::nearest($text, Retriever::allowed(), 1, $vector) : [];
            if ($near === [] || reset($near) < self::SUGGEST_FLOOR) {
                return null; // nothing close in meaning: no clip rather than a wrong one
            }
            $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $passages = array_values(array_filter(Retriever::search($words, 10, $text, $vector, lang: Language::detect($text)['lang']), fn ($p) => $p['chunk']->speaker === 'sir'));
            $pick = ClipPicker::pick($text, $passages);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        if ($pick === null) {
            return null;
        }
        $p = $passages[$pick['passage']];
        $video = $p['chunk']->video;
        $start = $pick['start'];
        $end = min($p['end'] + 15, $start + 150);
        $end = max($end, $start + 45);

        return ['video' => $video->code, 'start' => $start, 'end' => $end, 'title' => $video->title, 'lang' => $video->language,
            'url' => "https://www.youtube.com/watch?v={$video->code}&t={$start}s"];
    }

    /** The Anthropic account's spending limit is reached: no answers until it is raised or resets (not "a minute"). */
    public static function isResting(LlmUnavailable $e): bool
    {
        $p = $e->getPrevious();

        return $p instanceof APIStatusException && str_contains(mb_strtolower($p->getMessage()), 'usage limit');
    }

    /** A short, safe category for a failed model call (no message text): api_400_invalid_request_error, connection, refusal… */
    public static function whyUnavailable(LlmUnavailable $e): string
    {
        $p = $e->getPrevious();
        if ($p instanceof APIStatusException) {
            $why = 'api_'.($p->status ?? 'x').'_'.($p->type?->value ?? 'unknown');
            // A rejected request (400) says which parameter was wrong: that text is validation wording, nothing private.
            if (($p->status ?? 0) === 400) {
                $msg = preg_replace('/sk-ant-[\w-]+/', 'sk-ant-…', $p->getMessage()) ?? '';
                $why .= ': '.mb_substr(trim(preg_replace('/\s+/', ' ', $msg) ?? $msg), 0, 240);
            }

            return $why;
        }
        if ($p instanceof APIConnectionException) {
            return 'connection';
        }

        return $e->getMessage() ?: 'unknown';
    }

    public static function capReached(): bool
    {
        $cap = (int) config('mitra.daily_cap');

        return $cap > 0 && MitraAnswer::where('created_at', '>=', Carbon::today())->where('llm_calls', '>', 0)->count() >= $cap;
    }

    /** API shape of one answer card. `$via` = the share link it was opened through. */
    public static function present(MitraAnswer $a, ?MitraShare $via = null): array
    {
        $crisis = $a->flag('crisis');

        return [
            'code' => $a->code,
            'found' => $a->found,
            'reason' => $a->reason,
            'lang' => $a->lang,
            'script' => $a->script,
            'question' => Naming::publicize($a->question_native ?: $a->question),
            'question_raw' => $a->question,
            'question_en' => $a->question_en,
            'category' => $a->category,
            'confidence' => $a->confidence,
            'flags' => ['health' => $a->flag('health'), 'personal' => $a->flag('personal'), 'crisis' => $crisis, 'partial' => $a->flag('partial')],
            'summary' => Naming::publicize($a->summary_native),
            'summary_latin' => Naming::publicize($a->summary_latin),
            'summary_en' => Naming::publicize($a->summary_en),
            'captions' => array_map(fn ($c) => ['text' => Naming::publicize($c['text'] ?? '', false)] + $c, $a->captions ?? []),
            'clip' => $a->found && $a->clip_video ? [
                'video' => $a->clip_video,
                'start' => (int) $a->clip_start,
                'end' => (int) $a->clip_end,
                'title' => $a->clip_title,
                'lang' => $a->clip_lang,
                'speaker' => $a->clip_speaker ?: 'sir',
                'url' => "https://www.youtube.com/watch?v={$a->clip_video}&t={$a->clip_start}s",
            ] : null,
            'also' => $a->found && $a->clip_video && ! empty($a->also['video']) ? [
                'video' => $a->also['video'],
                'start' => (int) $a->also['start'],
                'title' => $a->also['title'] ?? null,
                'lang' => $a->also['lang'] ?? null,
                'speaker' => $a->also['speaker'] ?? 'sir',
                'url' => "https://www.youtube.com/watch?v={$a->also['video']}&t={$a->also['start']}s",
            ] : null,
            'reviewed' => $a->status === 'approved',
            'voice' => Speech::voiceKind($a), // sir | generic | null (read-aloud off)
            'votes' => ['up' => (int) $a->up, 'down' => (int) $a->down],
            'asks' => (int) $a->asks,
            'teacher' => config('mitra.teacher'),
            'via' => $via ? ['name' => $via->sharer_name, 'hops' => (int) $via->hops, 'token' => $via->token] : null,
            'ticket' => $a->ticket_id ? $a->ticket?->ref : null,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    /**
     * Other answered questions to swipe to after this one: same language, the team's approved ones first.
     * Never the same teaching twice: an answer that shows the same question or the same moment of the same
     * talk (another wording of one question) is skipped, so the next card is always something new.
     */
    public static function related(MitraAnswer $a, int $n = 4): array
    {
        $rows = MitraAnswer::where('found', true)->where('status', '!=', 'hidden')->where('lang', $a->lang)->where('script', $a->script)
            ->where('id', '!=', $a->id)
            ->orderByRaw("case when status = 'approved' then 0 else 1 end")
            ->orderByRaw('case when category = ? then 0 else 1 end', [$a->category])
            ->orderByDesc('asks')->orderByDesc('id')
            ->limit($n * 5)->get();

        $seenQ = [self::sameKey($a->question_native ?: $a->question)];
        $seenClip = $a->clip_video ? [$a->clip_video.'@'.intdiv((int) $a->clip_start, 60)] : [];
        $out = [];
        foreach ($rows as $r) {
            $q = self::sameKey($r->question_native ?: $r->question);
            $clip = $r->clip_video ? $r->clip_video.'@'.intdiv((int) $r->clip_start, 60) : null;
            if (in_array($q, $seenQ, true) || ($clip && in_array($clip, $seenClip, true))) {
                continue;
            }
            $seenQ[] = $q;
            if ($clip) {
                $seenClip[] = $clip;
            }
            $out[] = self::present($r);
            if (count($out) >= $n) {
                break;
            }
        }

        return $out;
    }

    /** A question reduced to its letters, for spotting the same question asked twice. */
    private static function sameKey(?string $q): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $q));
    }

    /** The approved questions people ask most: the "Try one" chips, in the visitor's language when there are any. */
    public static function samples(string $lang, int $n = 6): array
    {
        $q = fn (string $l) => MitraAnswer::where('found', true)->where('status', 'approved')->where('lang', $l)->orderByDesc('asks')->limit($n)->get();
        $rows = $q($lang);
        if ($rows->isEmpty() && $lang !== 'en') {
            $rows = $q('en');
        }

        return $rows->map(fn (MitraAnswer $a) => ['code' => $a->code, 'lang' => $a->lang, 'question' => $a->question_native ?: $a->question])->values()->all();
    }
}
