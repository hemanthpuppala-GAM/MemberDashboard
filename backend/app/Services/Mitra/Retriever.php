<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraChunk;
use App\Models\Mitra\MitraVideo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Finds the passages of Sir's talks that may answer a question: word search (LIKE, scored in PHP) and, when a
 * Gemini key is set, meaning search (Embeddings) — fused. Runs the same on the shared host and in tests; the model
 * then reads only these passages.
 */
class Retriever
{
    private const MAX_CANDIDATES = 800;

    private const MAX_KEYWORDS = 26;

    private const FUSE_DEPTH = 30;

    /**
     * @param  list<string>  $keywords  words in English and in the talks' own scripts (Telugu, Kannada…)
     * @return list<array{chunk: MitraChunk, score: float, start: int, end: int, text: string}>
     */
    public static function search(array $keywords, int $limit = 8, ?string $question = null, ?string $vector = null, ?string $questionEn = null, bool $mindTopic = false, ?string $lang = null): array
    {
        $clipLang = self::clipLanguages($lang)[0];
        $guided = self::wantsGuided($question.' '.$questionEn.' '.implode(' ', $keywords));
        $words = self::wordSearch($keywords, $guided);
        $meaning = [];
        if ($question !== null && trim($question) !== '' && Embeddings::configured()) {
            try {
                $allowed = self::allowed($guided);
                $also = $questionEn !== null && trim($questionEn) !== '' && mb_strtolower(trim($questionEn)) !== mb_strtolower(trim($question))
                    ? Embeddings::question($questionEn) : null;
                $meaning = Embeddings::nearest($question, $allowed, self::FUSE_DEPTH, $vector, $also);
                if ($mindTopic) {
                    // His talks are few beside Guruji's: look among them separately, so his best passage is always seen.
                    $his = array_fill_keys(MitraChunk::where('speaker', 'sreedhar')->pluck('id')->all(), true);
                    $meaning += Embeddings::nearest($question, array_intersect_key($allowed, $his), 10, $vector, $also);
                    arsort($meaning);
                }
            } catch (\Throwable $e) {
                report($e); // word search still answers
            }
        }
        if ($meaning === []) {
            return self::lead(self::prefer($words, $clipLang), $limit, $mindTopic, $clipLang);
        }

        // Both searches vote (reciprocal rank fusion): a passage near the top of either list ranks high, and one
        // that both find ranks highest. Meaning search gets a little more say: it was clearly better in testing.
        $fused = [];
        $chunks = [];
        foreach ($words->take(self::FUSE_DEPTH)->values() as $rank => $row) {
            $fused[$row['chunk']->id] = 1 / (60 + $rank);
            $chunks[$row['chunk']->id] = $row['chunk'];
        }
        foreach (array_keys($meaning) as $rank => $id) {
            $fused[$id] = ($fused[$id] ?? 0) + 1.3 / (60 + $rank);
        }
        $missing = array_diff(array_keys($meaning), array_keys($chunks));
        foreach (MitraChunk::whereIn('id', $missing)->get() as $c) {
            $chunks[$c->id] = $c;
        }
        arsort($fused);
        $scored = self::prefer(collect($fused)->filter(fn ($s, $id) => isset($chunks[$id]))
            ->map(fn ($s, $id) => ['chunk' => $chunks[$id], 'score' => round($s * 1000, 2)])->values(), $clipLang);

        return self::lead($scored, $limit, $mindTopic, $clipLang);
    }

    /** Does the asker want a guided meditation itself (not an explanation)? */
    public static function wantsGuided(string $text): bool
    {
        return (bool) preg_match('/guided|గైడెడ్|ಗೈಡೆಡ್|गाइडेड|கைடட்/iu', $text);
    }

    /**
     * The order of clip languages: Telugu, Kannada, English; Kannada first for someone asking in Kannada.
     *
     * @return list<string>
     */
    public static function clipLanguages(?string $asker): array
    {
        return $asker === 'kn' ? ['kn', 'te', 'en'] : ['te', 'kn', 'en'];
    }

    /**
     * Ids of the passages in searched talks (chunk id => true). They change only when the library or a Talks
     * switch changes: cached till then.
     *
     * @return array<int, true>
     */
    public static function allowed(bool $guided = false): array
    {
        $sig = MitraVideo::max('updated_at').'|'.MitraChunk::max('id').'|'.MitraChunk::count();

        return Cache::remember('mitra.allowed.'.($guided ? 'guided.' : '').md5($sig), 3600, fn () => array_fill_keys(MitraChunk::query()
            ->join('mitra_videos as v', 'v.id', '=', 'mitra_chunks.video_id')->where('v.included', true)->whereIn('mitra_chunks.speaker', MitraChunk::TEACHERS)->whereIn('mitra_chunks.guided', $guided ? [false, true] : [false])->pluck('mitra_chunks.id')->all(), true));
    }

    /**
     * Guruji's preferred sources first: Telugu, and edited videos before past live streams (config mitra.preference).
     * A multiplier on the score, so a clearly better passage in another language or a stream still comes first.
     */
    private static function prefer(Collection $scored, string $clipLang): Collection
    {
        $weights = (array) config($clipLang === 'kn' ? 'mitra.preference_kn' : 'mitra.preference', []);
        if ($weights === [] || $scored->isEmpty()) {
            return $scored;
        }
        $videos = MitraVideo::whereIn('id', $scored->map(fn ($r) => $r['chunk']->video_id)->unique()->values())->get(['id', 'language', 'format'])->keyBy('id');
        $lead = (array) config('mitra.speaker_preference', []);
        $w = function (MitraChunk $c) use ($videos, $weights, $lead): float {
            $v = $videos[$c->video_id] ?? null;
            $by = (float) ($lead[$c->speaker] ?? 1.0); // Guruji first

            return $by * ($v ? (float) ($weights["{$v->language}.{$v->format}"] ?? $weights[$v->language] ?? 1.0) : 1.0);
        };

        return $scored->map(fn ($r) => ['chunk' => $r['chunk'], 'score' => $r['score'] * $w($r['chunk'])])->sortByDesc('score')->values();
    }

    /**
     * On the mind and emotions Master Sreedhar leads: his best passages come first and fill up to half the list
     * (Guruji has some fifteen times as many talks, which would otherwise crowd his out). Everywhere, talks in
     * the asker's clip language come first: Kannada for a Kannada question, Telugu for everyone else.
     */
    private static function lead(Collection $scored, int $limit, bool $mindTopic, string $clipLang): array
    {
        if (! $mindTopic) {
            return self::languageFirst($scored, $limit, $clipLang);
        }
        [$his, $rest] = $scored->partition(fn ($r) => $r['chunk']->speaker === 'sreedhar');
        // His talks are in Telugu and English: Telugu first, whatever language the question is in.
        $first = self::languageFirst($his->values(), max(1, intdiv($limit, 2)), 'te');

        return [...$first, ...self::passages($rest->values(), $limit - count($first))];
    }

    /** Talks in this language first, then the others: the ranking decides how many, but at least half the places. */
    private static function languageFirst(Collection $scored, int $places, string $lang): array
    {
        $in = fn (array $r) => $r['chunk']->video?->language === $lang;
        [$same, $other] = $scored->partition($in);
        $ranked = count(array_filter(self::passages($scored->values(), $places), $in));
        $first = self::passages($same->values(), max($ranked, intdiv($places + 1, 2)));

        return [...$first, ...($places > count($first) ? self::passages($other->values(), $places - count($first)) : [])];
    }

    /** Word search alone, best first. */
    private static function wordSearch(array $keywords, bool $guided): Collection
    {
        $kws = self::keywords($keywords);
        if ($kws === []) {
            return collect();
        }

        // How many passages each word appears in: a rare word ("ghee", "ಗ್ರಹಣ") says far more than a common one
        // ("mind", "energy"). Candidates come from the rarest words first, so common words cannot crowd them out.
        $flow = $guided ? [false, true] : [false]; // guided meditations only for someone who asks for one
        $base = fn () => MitraChunk::query()->join('mitra_videos as v', 'v.id', '=', 'mitra_chunks.video_id')->where('v.included', true)->whereIn('mitra_chunks.speaker', MitraChunk::TEACHERS)->whereIn('mitra_chunks.guided', $flow);
        $indexed = Terms::ready();
        if ($indexed) {
            // The word index: each count is an index lookup, not a scan of every passage.
            $terms = fn () => DB::table('mitra_terms')->join('mitra_chunks', 'mitra_chunks.id', '=', 'mitra_terms.chunk_id')
                ->join('mitra_videos as v', 'v.id', '=', 'mitra_chunks.video_id')->where('v.included', true)->whereIn('mitra_chunks.speaker', MitraChunk::TEACHERS)->whereIn('mitra_chunks.guided', $flow);
            $total = max(1, $base()->count());
            $df = [];
            foreach ($kws as $kw) {
                $df[$kw] = (int) $terms()->where(fn ($q) => Terms::where($q, $kw))->distinct()->count('mitra_terms.chunk_id');
            }
        } else {
            // No index yet (just deployed or re-ingested): one pass over the passages counts every word at once.
            $sums = ['count(*) as n_total'];
            $bind = [];
            foreach (array_values($kws) as $i => $kw) {
                $sums[] = "sum(case when mitra_chunks.search_text like ? then 1 else 0 end) as n{$i}";
                $bind[] = '%'.$kw.'%';
            }
            $counts = (array) $base()->selectRaw(implode(', ', $sums), $bind)->toBase()->first();
            $total = max(1, (int) ($counts['n_total'] ?? 0));
            $df = [];
            foreach (array_values($kws) as $i => $kw) {
                $df[$kw] = (int) ($counts["n{$i}"] ?? 0);
            }
        }
        $df = array_filter($df);
        if ($df === []) {
            return collect();
        }
        asort($df);
        $pick = [];
        $sum = 0;
        foreach ($df as $kw => $n) {
            if ($pick !== [] && $sum + $n > self::MAX_CANDIDATES) {
                break;
            }
            $pick[] = $kw;
            $sum += $n;
        }
        $idf = array_map(fn (int $n) => log(1 + $total / $n) ** 2, $df);

        if ($indexed) {
            $ids = $terms()->where(function ($q) use ($pick) {
                foreach ($pick as $kw) {
                    $q->orWhere(fn ($w) => Terms::where($w, $kw));
                }
            })->distinct()->limit(self::MAX_CANDIDATES * 2)->pluck('mitra_terms.chunk_id');
            $candidates = MitraChunk::whereIn('id', $ids)->get();
        } else {
            $candidates = $base()
                ->where(function ($q) use ($pick) {
                    foreach ($pick as $kw) {
                        $q->orWhere('mitra_chunks.search_text', 'like', '%'.$kw.'%');
                    }
                })
                ->select('mitra_chunks.*')
                ->limit(self::MAX_CANDIDATES * 2)
                ->get();
        }

        return $candidates->map(fn (MitraChunk $c) => ['chunk' => $c, 'score' => self::score($c, $idf)])
            ->filter(fn ($r) => $r['score'] > 0)
            ->sortByDesc('score')
            ->values();
    }

    /** @return list<string> */
    public static function keywords(array $raw): array
    {
        $out = [];
        foreach ($raw as $k) {
            $k = mb_strtolower(trim((string) $k));
            $k = str_replace(['%', '_', '"', "'"], '', $k);
            $k = preg_replace('/\s+/u', ' ', $k) ?? $k;
            if (mb_strlen($k) < 3 || in_array($k, self::STOP, true)) {
                continue;
            }
            $out[$k] = true;
            // A light English stem so "sleeping" finds "sleep" and "sleeps".
            if (preg_match('/^[a-z]+$/', $k) && mb_strlen($k) >= 6) {
                $stem = preg_replace('/(ing|ers?|ed|es|s|ly|tion|ness)$/', '', $k) ?? $k;
                if (mb_strlen($stem) >= 4) {
                    $out[$stem] = true;
                }
            }
        }

        return array_slice(array_keys($out), 0, self::MAX_KEYWORDS);
    }

    private const STOP = ['the', 'and', 'for', 'with', 'what', 'why', 'how', 'does', 'this', 'that', 'can', 'are', 'you', 'during', 'when', 'from', 'have', 'has', 'into', 'about', 'meditation', 'meditate', 'meditating', 'sir', 'ధ్యానం', 'ధ్యానంలో', 'ಧ್ಯಾನ', 'ಧ್ಯಾನದಲ್ಲಿ'];

    /** @param  array<string, float>  $idf  keyword => weight (rarer words weigh more) */
    private static function score(MitraChunk $c, array $idf): float
    {
        $hay = $c->search_text;
        $q = mb_strtolower((string) $c->question);
        $score = 0.0;
        $hits = 0;
        foreach ($idf as $kw => $w) {
            $n = min(3, self::count($hay, $kw));
            if ($n === 0) {
                continue;
            }
            $hits++;
            $score += $w * (1 + 0.35 * ($n - 1));
            if ($q !== '' && str_contains($q, $kw)) {
                $score += $w; // the team's own question wording matched
            }
        }
        $score *= 1 + 0.1 * max(0, $hits - 1); // passages that match several of the asker's ideas rank higher
        if ($c->source === 'qa') {
            $score *= 1.4; // curated by the team
        }

        return $score;
    }

    /**
     * English words must match whole words ("sin" is not in "using"; "fat" is not in "father"), allowing a
     * plural or -ing ending. Words in Indian scripts match as a prefix of a word, since their endings vary.
     */
    private static function count(string $hay, string $kw): int
    {
        if (preg_match('/^[a-z0-9 ]+$/', $kw)) {
            return preg_match_all('/\\b'.preg_quote($kw, '/').'(s|es|ing|ed)?\\b/u', $hay);
        }

        return preg_match_all('/(?<![\\p{L}\\p{M}])'.preg_quote($kw, '/').'/u', $hay);
    }

    private static function someoneElseBetween(MitraChunk $c, int $from, int $to): bool
    {
        return MitraChunk::where('video_id', $c->video_id)->where(fn ($q) => $q->where('speaker', '!=', $c->speaker)->orWhere('guided', '!=', $c->guided))
            ->where('start_s', '<', $to)->where('end_s', '>', $from)->exists();
    }

    /**
     * The transcript passages just before and after, only while the same person goes on speaking.
     *
     * @return array{0: ?MitraChunk, 1: ?MitraChunk}
     */
    public static function neighbours(MitraChunk $c, int $start, int $end): array
    {
        $near = fn () => MitraChunk::where('video_id', $c->video_id)->where('source', 'transcript');
        $before = $near()->where('end_s', '<=', $start)->orderByDesc('start_s')->first();
        $after = $near()->where('start_s', '>=', $end)->orderBy('start_s')->first();

        $same = fn (?MitraChunk $x) => $x !== null && $x->speaker === $c->speaker && $x->guided === $c->guided;

        return [$same($before) ? $before : null, $same($after) ? $after : null];
    }

    /**
     * Top chunks become passages: a transcript chunk brings its neighbours along (what Sir said just before and
     * after), and two hits close together in the same talk merge into one passage.
     *
     * @return list<array{chunk: MitraChunk, score: float, start: int, end: int, text: string}>
     */
    private static function passages(Collection $scored, int $limit): array
    {
        $out = [];
        foreach ($scored as $row) {
            /** @var MitraChunk $c */
            $c = $row['chunk'];
            foreach ($out as &$p) {
                if ($p['chunk']->video_id === $c->video_id && $p['chunk']->source === $c->source
                    && $p['chunk']->speaker === $c->speaker && abs($p['start'] - $c->start_s) <= 150
                    && ! self::someoneElseBetween($c, min($p['start'], $c->start_s), max($p['end'], $c->end_s))) {
                    $p['start'] = min($p['start'], $c->start_s);
                    $p['end'] = max($p['end'], $c->end_s);
                    $p['merged'][] = $c;

                    continue 2;
                }
            }
            unset($p);
            $out[] = ['chunk' => $c, 'score' => $row['score'], 'start' => $c->start_s, 'end' => $c->end_s, 'merged' => [$c]];
            if (count($out) >= $limit) {
                break;
            }
        }

        foreach ($out as $i => &$p) {
            $parts = collect($p['merged'])->sortBy('start_s');
            if ($p['chunk']->source === 'transcript' && $i < 4) {
                // Neighbours for the strongest hits only: context without flooding the prompt.
                [$before, $after] = self::neighbours($p['chunk'], $p['start'], $p['end']);
                if ($before) {
                    $parts->prepend($before);
                    $p['start'] = $before->start_s;
                }
                if ($after) {
                    $parts->push($after);
                    $p['end'] = $after->end_s;
                }
            }
            $p['text'] = $parts->map(fn (MitraChunk $x) => $x->passageText())->unique()->implode("\n");
            unset($p['merged']);
        }

        return array_values($out);
    }
}
