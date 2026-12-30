<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraChunk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The word index behind word search (mitra_terms: one row per distinct word per passage). Matching follows the
 * scoring rules in Retriever: English words whole (with a plural/-ing/-ed ending), words in Indian scripts as the
 * start of a word. Until the index is complete (right after a deploy or an ingest), Retriever falls back to LIKE.
 */
class Terms
{
    private const KEY = 'mitra.terms.ready';

    /** @return list<string> */
    public static function tokenize(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (mb_strlen($w) >= 2) {
                $out[mb_substr($w, 0, 64)] = true;
            }
        }

        return array_keys($out);
    }

    private static function signature(): string
    {
        return MitraChunk::max('id').'|'.MitraChunk::count();
    }

    /** In how many passages of the searched talks a word appears (the matching rules of word search). */
    public static function passagesWith(string $word): int
    {
        if (! self::ready()) {
            return 0;
        }

        return (int) DB::table('mitra_terms')->join('mitra_chunks', 'mitra_chunks.id', '=', 'mitra_terms.chunk_id')
            ->join('mitra_videos as v', 'v.id', '=', 'mitra_chunks.video_id')->where('v.included', true)->whereIn('mitra_chunks.speaker', MitraChunk::TEACHERS)->where('mitra_chunks.guided', false)
            ->where(fn ($q) => self::where($q, $word))->distinct()->count('mitra_terms.chunk_id');
    }

    public static function ready(): bool
    {
        return Cache::get(self::KEY) === self::signature();
    }

    /** Index passages that have no words yet; returns how many were indexed. */
    public static function sync(?callable $log = null): int
    {
        $n = 0;
        MitraChunk::query()->select(['id', 'search_text'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mitra_terms')->whereColumn('mitra_terms.chunk_id', 'mitra_chunks.id'))
            ->chunkById(300, function ($chunks) use (&$n, $log) {
                $rows = [];
                foreach ($chunks as $c) {
                    foreach (self::tokenize((string) $c->search_text) as $t) {
                        $rows[] = ['chunk_id' => $c->id, 'term' => $t];
                    }
                }
                foreach (array_chunk($rows, 1000) as $batch) {
                    DB::table('mitra_terms')->insert($batch);
                }
                $n += count($chunks);
                $log && $log("indexed {$n} passages");
            });
        Cache::forever(self::KEY, self::signature());

        return $n;
    }

    /** The term condition for one search word (a phrase is looked up by its longest word). */
    public static function where($q, string $kw): void
    {
        $words = self::tokenize($kw);
        if ($words === []) {
            $q->whereRaw('1 = 0');

            return;
        }
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $w = $words[0];
        if (preg_match('/^[a-z0-9]+$/', $w)) {
            $q->whereIn('mitra_terms.term', [$w, $w.'s', $w.'es', $w.'ing', $w.'ed']);
        } else {
            // "Starts with": a range on the indexed column (every database uses the index for this; LIKE 'x%'
            // does not on SQLite).
            $q->where('mitra_terms.term', '>=', $w)->where('mitra_terms.term', '<', $w."\u{10FFFF}");
        }
    }
}
