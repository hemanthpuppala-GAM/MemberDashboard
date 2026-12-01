<?php

namespace App\Services\Mitra;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The nightly topic check: asks Dhyana Mitra every topic in database/mitra/topics.txt (Guruji's subjects, typed the
 * way people type them) and records which ones got no answer, so a change that breaks a subject shows up in
 * Admin → Dhyana Mitra before the team notices. Answers stored from earlier nights are reused, so most nights cost
 * almost nothing; these asks are not counted as questions asked.
 */
class TopicCheck
{
    private const KEY = 'mitra.topic_check';

    /** @return list<string> */
    public static function topics(): array
    {
        $path = (string) config('mitra.topics_path', database_path('mitra/topics.txt'));
        $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];

        return array_values(array_filter(array_map('trim', $lines ?: []), fn ($l) => $l !== '' && ! str_starts_with($l, '#')));
    }

    /** @return array{ran_at: string, total: int, answered: int, failures: list<array{topic: string, reason: string}>} */
    public static function run(?callable $log = null): array
    {
        $failures = [];
        $answered = 0;
        $topics = self::topics();
        foreach ($topics as $topic) {
            try {
                $a = Mitra::quietly(fn () => Mitra::ask($topic, null, null, null));
                $ok = (bool) $a->found;
                $reason = $a->reason;
            } catch (\Throwable $e) {
                $ok = false;
                $reason = $e instanceof CapReached ? 'daily cap reached' : 'error: '.mb_substr($e->getMessage(), 0, 80);
            }
            $ok ? $answered++ : $failures[] = ['topic' => $topic, 'reason' => (string) $reason];
            $log && $log(($ok ? 'ok  ' : 'NO  ').$topic.($ok ? '' : " ({$reason})"));
        }
        $result = ['ran_at' => Carbon::now()->toIso8601String(), 'total' => count($topics), 'answered' => $answered, 'failures' => $failures];
        Cache::forever(self::KEY, $result);

        return $result;
    }

    public static function last(): ?array
    {
        return Cache::get(self::KEY);
    }
}
