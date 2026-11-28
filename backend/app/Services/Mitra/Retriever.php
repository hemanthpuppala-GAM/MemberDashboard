<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraChunk;
use Illuminate\Support\Collection;

/**
 * Finds the passages of Sir's talks that may answer a question. Plain word search (LIKE) over every included
 * video, scored in PHP, so it runs the same on the shared host and in tests; the model then reads only these.
 */
class Retriever
{
    private const MAX_CANDIDATES = 800;

    private const MAX_KEYWORDS = 18;

    /**
     * @param  list<string>  $keywords  words in English and in the talks' own scripts (Telugu, Kannada…)
     * @return list<array{chunk: MitraChunk, score: float, start: int, end: int, text: string}>
     */
    public static function search(array $keywords, int $limit = 8): array
    {
        $kws = self::keywords($keywords);
        if ($kws === []) {
            return [];
        }

        $candidates = MitraChunk::query()
            ->join('mitra_videos as v', 'v.id', '=', 'mitra_chunks.video_id')
            ->where('v.included', true)
            ->where(function ($q) use ($kws) {
                foreach ($kws as $kw) {
                    $q->orWhere('mitra_chunks.search_text', 'like', '%'.$kw.'%');
                }
            })
            ->select('mitra_chunks.*')
            ->limit(self::MAX_CANDIDATES)
            ->get();

        $scored = $candidates->map(fn (MitraChunk $c) => ['chunk' => $c, 'score' => self::score($c, $kws)])
            ->filter(fn ($r) => $r['score'] > 0)
            ->sortByDesc('score')
            ->values();

        return self::passages($scored, $limit);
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

    private static function score(MitraChunk $c, array $kws): float
    {
        $hay = $c->search_text;
        $q = mb_strtolower((string) $c->question);
        $score = 0.0;
        foreach ($kws as $kw) {
            $n = min(3, mb_substr_count($hay, $kw));
            if ($n === 0) {
                continue;
            }
            $w = log(1 + mb_strlen($kw)); // longer, rarer words count more
            $score += $w * (1 + 0.35 * ($n - 1));
            if ($q !== '' && str_contains($q, $kw)) {
                $score += $w; // the team's own question wording matched
            }
        }
        if ($c->source === 'qa') {
            $score *= 1.4; // curated by the team
        }

        return $score;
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
                    && abs($p['start'] - $c->start_s) <= 150) {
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
                $before = MitraChunk::where('video_id', $p['chunk']->video_id)->where('source', 'transcript')->where('end_s', '<=', $p['start'])->orderByDesc('start_s')->first();
                $after = MitraChunk::where('video_id', $p['chunk']->video_id)->where('source', 'transcript')->where('start_s', '>=', $p['end'])->orderBy('start_s')->first();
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
