<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraChunk;
use App\Models\Mitra\MitraVideo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Builds the talk library from `transcripts/*.json` (one file per YouTube video, as the download script saves
 * them), `qa.csv` (the team's question/answer sheet with timestamps) and `videos.json` (the team's say on what
 * each video is). Re-running replaces each video's passages; nothing the public asked is touched.
 */
class Ingest
{
    private const TARGET_SECONDS = 70;

    private const TARGET_CHARS = 650;

    private const MIN_SECONDS = 20;

    /** @return array{videos: int, chunks: int, qa: int, skipped: list<string>} */
    public static function run(string $path, ?callable $log = null): array
    {
        $log ??= fn (string $m) => null;
        $overrides = is_file("{$path}/videos.json") ? (json_decode((string) file_get_contents("{$path}/videos.json"), true) ?: []) : [];
        self::$formats = is_file("{$path}/formats.json") ? (json_decode((string) file_get_contents("{$path}/formats.json"), true) ?: []) : [];
        self::$speakers = is_file("{$path}/speakers.json") ? (json_decode((string) file_get_contents("{$path}/speakers.json"), true) ?: []) : [];
        self::$guided = is_file("{$path}/guided.json") ? (json_decode((string) file_get_contents("{$path}/guided.json"), true) ?: []) : [];
        $stats = ['videos' => 0, 'chunks' => 0, 'qa' => 0, 'skipped' => []];

        foreach (glob("{$path}/transcripts/*.json") ?: [] as $file) {
            $d = json_decode((string) file_get_contents($file), true);
            if (! is_array($d) || empty($d['video_id']) || empty($d['segments'])) {
                $stats['skipped'][] = basename($file);

                continue;
            }
            $segments = array_values(array_filter($d['segments'], fn ($s) => isset($s['start'], $s['text']) && trim((string) $s['text']) !== ''));
            if ($segments === []) {
                $stats['skipped'][] = basename($file);

                continue;
            }
            $video = self::video($d['video_id'], $d['title'] ?? $d['video_id'], $d['language'] ?? 'te', $d['kind'] ?? 'auto', $overrides[$d['video_id']] ?? [], (int) end($segments)['start'] + 5, count($segments));
            $n = DB::transaction(function () use ($video, $segments) {
                MitraChunk::where('video_id', $video->id)->where('source', 'transcript')->delete();
                $rows = self::chunk($video, $segments);
                foreach (array_chunk($rows, 200) as $batch) {
                    MitraChunk::insert($batch);
                }

                return count($rows);
            });
            $stats['videos']++;
            $stats['chunks'] += $n;
            $log("{$video->code} · {$video->type} · {$n} passages · {$video->title}");
        }

        if (is_file("{$path}/qa.csv")) {
            $stats['qa'] = self::qa("{$path}/qa.csv", $overrides, $log);
        }

        self::dropWrongSpeakers();

        // Marks when the library last changed, so earlier "not in the talks" answers are asked again (see Mitra::ask).
        MitraVideo::query()->update(['updated_at' => now()]);
        Terms::sync(); // the word index for the new passages

        return $stats;
    }

    /**
     * Stored answers whose clip turns out to be a guest or a member: hidden, so the next person asking gets a fresh
     * answer. One the team approved keeps its text and only loses the wrong second clip.
     */
    private static function dropWrongSpeakers(): void
    {
        $other = fn (?string $code, int $t): bool => $code !== null && MitraChunk::where('code', $code)->where('speaker', 'other')
            ->where('start_s', '<=', $t)->where('end_s', '>', $t)->exists();
        MitraAnswer::where('found', true)->where('status', '!=', 'hidden')->whereNotNull('clip_video')->chunkById(200, function ($answers) use ($other) {
            foreach ($answers as $a) {
                $clip = $other($a->clip_video, (int) $a->clip_start);
                $also = ! empty($a->also['video']) && $other($a->also['video'], (int) $a->also['start']);
                if ($clip || ($also && $a->status !== 'approved')) {
                    $a->update(['status' => 'hidden', 'check_note' => 'Hidden: the clip was a guest or a member, not a teacher.']);
                } elseif ($also) {
                    $a->update(['also' => null]);
                }
            }
        });
    }

    /** @var array<string, list<array{0: int, 1: int, 2: string}>> video id => [from, to, speaker] where someone other than the main speaker talks */
    private static array $speakers = [];

    /** Is a guided meditation being led at this second? (database/mitra/guided.json: video id => [[from, to], ...]) */
    private static function guidedAt(string $code, float $t): bool
    {
        foreach (self::$guided[$code] ?? [] as [$from, $to]) {
            if ($t >= $from && $t < $to) {
                return true;
            }
        }

        return false;
    }

    /** Who is speaking at this second: sir | sreedhar | other. */
    private static function speakerAt(MitraVideo $video, float $t): string
    {
        foreach (self::$speakers[$video->code] ?? [] as [$from, $to, $who]) {
            if ($t >= $from && $t < $to) {
                return $who;
            }
        }

        return $video->mainSpeaker();
    }

    /** @var array<string, list<array{int, int}>> */
    private static array $guided = [];

    /** @var array<string, string> video id => video | stream | short (database/mitra/formats.json) */
    private static array $formats = [];

    private static function video(string $code, string $title, string $lang, string $kind, array $over, int $duration, int $segments): MitraVideo
    {
        $title = trim(preg_replace('/\s+/u', ' ', $over['title'] ?? $title) ?? $title);
        $type = $over['type'] ?? MitraVideo::guessType($title);
        $video = MitraVideo::firstOrNew(['code' => $code]);
        $video->fill([
            'title' => mb_substr($title, 0, 250),
            'url' => "https://www.youtube.com/watch?v={$code}",
            'language' => $over['language'] ?? $lang,
            'kind' => $kind,
            'format' => $over['format'] ?? (self::$formats[$code] ?? $video->format),
            'type' => in_array($type, MitraVideo::TYPES, true) ? $type : 'other',
            'speaker' => $over['speaker'] ?? MitraVideo::speakerFor($type),
            'duration_s' => max($video->duration_s ?? 0, $duration),
            'segments' => max($video->segments ?? 0, $segments),
            'notes' => $over['notes'] ?? $video->notes,
        ]);
        // The team's choice sticks across re-runs; a new video is searched only when Sir is the one teaching.
        if (! $video->exists || array_key_exists('included', $over)) {
            $video->included = (bool) ($over['included'] ?? ($type === 'teaching'));
        }
        $video->save();

        return $video;
    }

    /** Groups caption lines into passages of about a minute. */
    private static function chunk(MitraVideo $video, array $segments): array
    {
        $rows = [];
        $buf = [];
        $bufStart = null;
        $who = null;
        $led = false;
        $flush = function (?float $nextStart) use (&$rows, &$buf, &$bufStart, &$who, &$led, $video) {
            if ($buf === []) {
                return;
            }
            $text = trim(preg_replace('/\s+/u', ' ', implode(' ', $buf)) ?? '');
            $end = $nextStart !== null ? (int) ceil($nextStart) : (int) $bufStart + self::MIN_SECONDS;
            if ($text !== '') {
                $rows[] = [
                    'video_id' => $video->id, 'code' => $video->code, 'source' => 'transcript',
                    'start_s' => (int) floor($bufStart), 'end_s' => max($end, (int) floor($bufStart) + 1), 'lang' => $video->language, 'speaker' => $who, 'guided' => $led,
                    'text' => $text, 'text_en' => null, 'question' => null, 'answer' => null,
                    'search_text' => MitraChunk::searchable($text),
                ];
            }
            $buf = [];
            $bufStart = null;
        };
        foreach ($segments as $i => $s) {
            $start = (float) $s['start'];
            // A passage never mixes a teacher with a guest or a member's own long talk, nor a guided meditation with
            // the talk before it or the questions after it.
            $now = self::speakerAt($video, $start);
            $guided = self::guidedAt($video->code, $start);
            if ($buf !== [] && ($now !== $who || $guided !== $led)) {
                $flush($start);
            }
            $who = $now;
            $led = $guided;
            if ($bufStart === null) {
                $bufStart = $start;
            }
            $buf[] = trim((string) $s['text']);
            $long = ($start - $bufStart) >= self::TARGET_SECONDS || mb_strlen(implode(' ', $buf)) >= self::TARGET_CHARS;
            if ($long && ($start - $bufStart) >= self::MIN_SECONDS) {
                $next = $segments[$i + 1]['start'] ?? null;
                $flush($next !== null ? (float) $next : $start + 5);
            }
        }
        $flush(null);

        return $rows;
    }

    /** The team's Q&A sheet: "Video Link, Question [h:mm:ss], Answer … [h:mm:ss]". */
    private static function qa(string $file, array $overrides, callable $log): int
    {
        $fh = fopen($file, 'r');
        if (! $fh) {
            return 0;
        }
        $head = fgetcsv($fh);
        if (is_array($head) && isset($head[0])) {
            $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]); // BOM
        }
        $col = fn (string $name) => is_array($head) ? array_search($name, array_map('trim', $head), true) : false;
        $iLink = $col('Video Link');
        $iQ = $col('Question');
        $iA = $col('Answer');
        if ($iLink === false || $iQ === false || $iA === false) {
            fclose($fh);
            $log('qa.csv: expected columns "Video Link", "Question", "Answer" — skipped.');

            return 0;
        }

        $byVideo = [];
        while (($r = fgetcsv($fh)) !== false) {
            if (! preg_match('/[?&]v=([\w-]{6,})/', (string) ($r[$iLink] ?? ''), $m)) {
                continue;
            }
            [$q, $qt] = self::splitTime((string) ($r[$iQ] ?? ''));
            [$a, $at] = self::splitTime((string) ($r[$iA] ?? ''));
            if ($q === '' && $a === '') {
                continue;
            }
            $byVideo[$m[1]][] = ['q' => $q, 'a' => $a, 'qt' => $qt, 'at' => $at];
        }
        fclose($fh);

        // A video whose notes were all taken out of the sheet loses them here too (never on an unreadable, empty sheet).
        if ($byVideo !== []) {
            MitraChunk::where('source', 'qa')->whereNotIn('code', array_map('strval', array_keys($byVideo)))->delete();
        }

        $n = 0;
        foreach ($byVideo as $code => $rows) {
            $video = MitraVideo::firstOrNew(['code' => $code]);
            if (! $video->exists) {
                $over = $overrides[$code] ?? [];
                $video->fill(['title' => $over['title'] ?? self::titleFor($code) ?? "Q&A session {$code}", 'url' => "https://www.youtube.com/watch?v={$code}", 'language' => $over['language'] ?? 'te', 'kind' => 'qa',
                    'type' => $over['type'] ?? 'teaching', 'speaker' => $over['speaker'] ?? 'sir', 'notes' => $over['notes'] ?? 'From the team\'s Q&A sheet; transcript not downloaded yet.']);
                $video->included = (bool) ($over['included'] ?? true);
                $video->save();
            }
            usort($rows, fn ($x, $y) => ($x['qt'] ?? $x['at'] ?? 0) <=> ($y['qt'] ?? $y['at'] ?? 0));
            MitraChunk::where('video_id', $video->id)->where('source', 'qa')->delete();
            $inserts = [];
            foreach ($rows as $i => $r) {
                $start = $r['qt'] ?? ($r['at'] !== null ? max(0, $r['at'] - 15) : null);
                if ($start === null) {
                    $start = 0;
                }
                $end = max($start + 45, ($r['at'] ?? $start) + 75);
                $next = $rows[$i + 1]['qt'] ?? $rows[$i + 1]['at'] ?? null;
                if ($next !== null && $next > $start + 30) {
                    $end = min($end, $next);
                }
                foreach (self::$guided[$code] ?? [] as [$from]) {
                    $end = $from > $start ? min($end, $from) : $end; // stop where the guided meditation begins
                }
                $inserts[] = [
                    'video_id' => $video->id, 'code' => $code, 'source' => 'qa', 'start_s' => (int) $start, 'end_s' => (int) $end, 'lang' => 'en',
                    'speaker' => self::speakerAt($video, (float) ($r['at'] ?? $start)), 'guided' => self::guidedAt($code, (float) ($r['at'] ?? $start)),
                    'text' => $r['a'] !== '' ? $r['a'] : $r['q'], 'text_en' => $r['a'] !== '' ? $r['a'] : null, 'question' => $r['q'] !== '' ? $r['q'] : null, 'answer' => $r['a'] !== '' ? $r['a'] : null,
                    'search_text' => MitraChunk::searchable($r['q'], $r['a']),
                ];
            }
            MitraChunk::insert($inserts);
            $video->duration_s = max((int) $video->duration_s, (int) collect($inserts)->max('end_s'));
            $video->save();
            $n += count($inserts);
            $log("{$code} · ".count($inserts).' Q&A rows · '.$video->title);
        }

        return $n;
    }

    /** The video's title from YouTube (public oEmbed, no key) for talks that have no transcript yet. */
    private static function titleFor(string $code): ?string
    {
        if (app()->environment('testing')) {
            return null;
        }
        try {
            $res = Http::timeout(6)->get('https://www.youtube.com/oembed', ['url' => "https://www.youtube.com/watch?v={$code}", 'format' => 'json']);
            $title = $res->successful() ? trim((string) $res->json('title')) : '';

            return $title !== '' ? mb_substr($title, 0, 250) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** "Why does X happen? [00:26:40]" → ["Why does X happen?", 1600]; timestamps inside the text are removed too. */
    private static function splitTime(string $s): array
    {
        $t = null;
        if (preg_match_all('/\[(\d{1,2}):(\d{2})(?::(\d{2}))?\]/', $s, $m, PREG_SET_ORDER)) {
            $first = $m[0];
            $t = isset($first[3]) && $first[3] !== '' ? (int) $first[1] * 3600 + (int) $first[2] * 60 + (int) $first[3] : (int) $first[1] * 60 + (int) $first[2];
        }
        $clean = trim(preg_replace('/\s*\[\d{1,2}:\d{2}(?::\d{2})?\]/', '', $s) ?? $s);

        return [$clean, $t];
    }
}
