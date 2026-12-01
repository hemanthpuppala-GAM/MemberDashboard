<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraChunk;
use App\Models\Settings\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Meaning search for Dhyana Mitra. Every passage gets a vector from Google's multilingual embedding model, so a
 * question typed in Tamil or Hindi finds Sir's Kannada passage that says the same thing. Vectors live in
 * `mitra_embeddings` (keyed by a hash of the text, so a re-ingest reuses them) and are packed into one file of
 * 8-bit numbers that a request scans in well under a second on shared hosting. No vector database needed.
 */
class Embeddings
{
    private const BATCH = 100;

    private static ?array $index = null;

    public static function configured(): bool
    {
        return Setting::geminiKey() !== null;
    }

    public static function model(): string
    {
        return (string) config('services.gemini.embed_model', 'gemini-embedding-001');
    }

    public static function dims(): int
    {
        return (int) config('services.gemini.embed_dims', 768);
    }

    public static function hash(string $text): string
    {
        return sha1(self::model().'|'.self::dims().'|'.$text);
    }

    private static function indexPath(): string
    {
        return (config('mitra.index_dir') ?: storage_path('app/mitra')).'/vectors.bin';
    }

    private static function metaPath(): string
    {
        return (config('mitra.index_dir') ?: storage_path('app/mitra')).'/vectors.json';
    }

    /**
     * @param  list<string>  $texts
     * @return list<string> packed 8-bit vectors, one per text
     */
    public static function embed(array $texts, string $task = 'RETRIEVAL_DOCUMENT'): array
    {
        $key = Setting::geminiKey() ?? throw new RuntimeException('No Gemini API key');
        $model = self::model();
        $out = [];
        foreach (array_chunk($texts, self::BATCH) as $batch) {
            $res = Http::withHeaders(['x-goog-api-key' => $key])->timeout(90)->retry(3, 4000, throw: false)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:batchEmbedContents", [
                    'requests' => array_map(fn (string $t) => [
                        'model' => "models/{$model}",
                        'content' => ['parts' => [['text' => mb_substr($t, 0, 6000)]]],
                        'taskType' => $task,
                        'outputDimensionality' => self::dims(),
                    ], $batch),
                ]);
            $rows = $res->json('embeddings');
            if (! $res->successful() || ! is_array($rows) || count($rows) !== count($batch)) {
                throw new RuntimeException('Gemini embeddings failed: HTTP '.$res->status());
            }
            foreach ($rows as $row) {
                $out[] = self::pack($row['values'] ?? []);
            }
        }

        return $out;
    }

    /** Unit length, then each number as a signed byte (−127…127): a quarter of the size, the same ranking. */
    public static function pack(array $values): string
    {
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $values))) ?: 1.0;

        return pack('c*', ...array_map(fn ($v) => (int) round(max(-1, min(1, $v / $norm)) * 127), $values));
    }

    /**
     * Embeds passages that have no vector yet (stopping after $budget seconds; run again to continue), then
     * rewrites the index file when the set of passages changed.
     *
     * @return array{passages: int, embedded: int, missing: int, rebuilt: bool}
     */
    public static function build(int $budget = 240, ?callable $log = null): array
    {
        $log ??= fn (string $m) => null;
        $started = microtime(true);
        $rows = [];
        MitraChunk::query()->select(['id', 'source', 'text', 'text_en', 'question', 'answer'])->orderBy('id')
            ->chunkById(1000, function ($chunks) use (&$rows) {
                foreach ($chunks as $c) {
                    $rows[$c->id] = [$c->passageText(), null];
                }
            });
        foreach ($rows as $id => [$text]) {
            $rows[$id][1] = self::hash($text);
        }

        $have = [];
        foreach (array_chunk(array_unique(array_column($rows, 1)), 1000) as $hashes) {
            foreach (DB::table('mitra_embeddings')->whereIn('hash', $hashes)->pluck('hash') as $h) {
                $have[$h] = true;
            }
        }
        $todo = [];
        foreach ($rows as [$text, $hash]) {
            if (! isset($have[$hash])) {
                $todo[$hash] = $text;
            }
        }

        $embedded = 0;
        foreach (array_chunk($todo, self::BATCH, true) as $batch) {
            if (microtime(true) - $started > $budget) {
                break;
            }
            $vectors = self::embed(array_values($batch));
            $now = now();
            DB::table('mitra_embeddings')->insertOrIgnore(array_map(
                fn ($hash, $vec) => ['hash' => $hash, 'vector' => $vec, 'created_at' => $now],
                array_keys($batch), $vectors,
            ));
            $embedded += count($batch);
            $log("embedded {$embedded} of ".count($todo));
        }
        $missing = count($todo) - $embedded;

        $sig = sha1(implode(',', array_map(fn ($id, $r) => $id.':'.$r[1], array_keys($rows), $rows)));
        $meta = is_file(self::metaPath()) ? json_decode((string) file_get_contents(self::metaPath()), true) : null;
        $rebuilt = false;
        if ($missing === 0 && ($meta['sig'] ?? null) !== $sig) {
            $vec = [];
            foreach (array_chunk(array_unique(array_column($rows, 1)), 1000) as $hashes) {
                foreach (DB::table('mitra_embeddings')->whereIn('hash', $hashes)->get(['hash', 'vector']) as $e) {
                    $vec[$e->hash] = is_resource($e->vector) ? stream_get_contents($e->vector) : $e->vector;
                }
            }
            $dims = self::dims();
            $ids = [];
            $blob = '';
            foreach ($rows as $id => [, $hash]) {
                if (isset($vec[$hash]) && strlen($vec[$hash]) === $dims) {
                    $ids[] = $id;
                    $blob .= $vec[$hash];
                }
            }
            @mkdir(dirname(self::indexPath()), 0775, true);
            file_put_contents(self::indexPath().'.tmp', $blob);
            rename(self::indexPath().'.tmp', self::indexPath());
            // `since`: when meaning search first went on (kept across rebuilds). Answers written before it, with the
            // weaker word search, are answered afresh unless the team approved them (Mitra::ask).
            // When what the talks say changed (talks added or re-transcribed, not merely re-numbered), answers written
            // before it are refreshed when next asked (unless the team approved them): `since` moves to now.
            $content = sha1(implode(',', array_unique(array_column($rows, 1))));
            $since = is_array($meta) && ($meta['content'] ?? null) !== $content ? now()->toIso8601String()
                : ($meta['since'] ?? $meta['built_at'] ?? now()->toIso8601String());
            file_put_contents(self::metaPath(), json_encode(['sig' => $sig, 'content' => $content, 'ids' => $ids, 'dims' => $dims, 'model' => self::model(), 'built_at' => now()->toIso8601String(), 'since' => $since]));
            self::$index = null;
            $rebuilt = true;
            $log('index written: '.count($ids).' passages');
        }

        return ['passages' => count($rows), 'embedded' => $embedded, 'missing' => $missing, 'rebuilt' => $rebuilt];
    }

    /** @return array{ready: bool, passages: int, built_at: ?string, model: ?string} */
    public static function status(): array
    {
        $meta = is_file(self::metaPath()) ? json_decode((string) file_get_contents(self::metaPath()), true) : null;

        return ['ready' => self::configured() && $meta !== null, 'key' => self::configured(), 'passages' => count($meta['ids'] ?? []), 'built_at' => $meta['built_at'] ?? null, 'since' => $meta['since'] ?? $meta['built_at'] ?? null, 'model' => $meta['model'] ?? null];
    }

    /**
     * The passages closest in meaning to the question, best first. Only passages in $allowed (the searched talks)
     * are returned; passages added since the index was built are simply not found until the next build.
     *
     * @param  array<int, true>  $allowed  chunk id => true
     * @return array<int, float> chunk id => similarity (−1…1)
     */
    public static function nearest(string $question, array $allowed, int $k = 30, ?string $vector = null, ?string $also = null): array
    {
        $index = self::loadIndex();
        if ($index === null || $allowed === []) {
            return [];
        }
        [$ids, $blob, $dims] = $index;
        $q = array_values(unpack('c*', $vector ?? self::embed([$question], 'RETRIEVAL_QUERY')[0]));
        // A second wording of the question (its English rewrite): each passage scores by the closer of the two.
        // The team's Q&A sheet is in English, and a Telugu question in English letters finds it far better this way.
        $q2 = $also !== null && strlen($also) === $dims ? array_values(unpack('c*', $also)) : null;
        if (count($q) !== $dims) {
            return [];
        }

        $scores = [];
        foreach ($ids as $i => $id) {
            if (! isset($allowed[$id])) {
                continue;
            }
            $row = unpack("c{$dims}", $blob, $i * $dims);
            $s = 0;
            $j = 0;
            foreach ($row as $v) {
                $s += $v * $q[$j++];
            }
            if ($q2 !== null) {
                $s2 = 0;
                $j = 0;
                foreach ($row as $v) {
                    $s2 += $v * $q2[$j++];
                }
                $s = max($s, $s2);
            }
            $scores[$id] = $s;
        }
        arsort($scores);

        return array_map(fn ($s) => $s / (127 * 127), array_slice($scores, 0, $k, true));
    }

    /** The question's meaning vector, or null when there is no key or Gemini fails (then word search alone answers). */
    public static function question(string $text): ?string
    {
        if (! self::configured()) {
            return null;
        }
        try {
            return self::embed([$text], 'RETRIEVAL_QUERY')[0];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Similarity of two packed vectors (−1…1). */
    public static function similarity(string $a, string $b): float
    {
        if (strlen($a) !== strlen($b) || $a === '') {
            return 0.0;
        }
        $x = unpack('c*', $a);
        $y = unpack('c*', $b);
        $s = 0;
        foreach ($x as $i => $v) {
            $s += $v * $y[$i];
        }

        return $s / (127 * 127);
    }

    /** @return array{0: list<int>, 1: string, 2: int}|null */
    private static function loadIndex(): ?array
    {
        if (self::$index !== null) {
            return self::$index;
        }
        if (! self::configured() || ! is_file(self::metaPath()) || ! is_file(self::indexPath())) {
            return null;
        }
        $meta = json_decode((string) file_get_contents(self::metaPath()), true);
        $blob = (string) file_get_contents(self::indexPath());
        $dims = (int) ($meta['dims'] ?? 0);
        if ($dims !== self::dims() || ($meta['model'] ?? null) !== self::model() || strlen($blob) !== count($meta['ids'] ?? []) * $dims) {
            return null;
        }

        return self::$index = [$meta['ids'], $blob, $dims];
    }

    /** Tests: forget the loaded index. */
    public static function flush(): void
    {
        self::$index = null;
    }
}
