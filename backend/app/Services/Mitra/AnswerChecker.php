<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraChunk;
use App\Services\Mitra\Llm\LlmUnavailable;
use Illuminate\Support\Facades\Log;

/**
 * Dhyana Mitra's automatic checker, run in the background (mitra:check) so nobody waits for it.
 *
 * A second model reads each new answer against the passages it came from:
 * - good: the answer becomes "checked" (preferred for reuse; the public badge still needs the team's approval);
 * - partial or wrong: it is answered once more, with more passages and the checker's note on what Sir says, and the
 *   new answer is checked again. If it passes it replaces the first (same link, same share chain): "improved".
 * - still partial: kept, flagged for the team. Still wrong: hidden, so the next person asking gets a fresh answer.
 */
class AnswerChecker
{
    /** @return array{checked: int, good: int, improved: int, partial: int, wrong: int} */
    public static function run(?int $limit = null): array
    {
        $out = ['checked' => 0, 'good' => 0, 'improved' => 0, 'partial' => 0, 'wrong' => 0];
        $limit ??= (int) config('mitra.check_batch', 4);
        // Answers from before meaning search are not checked: they are answered afresh when next asked anyway.
        $since = Mitra::meaningSince();
        $todo = MitraAnswer::where('found', true)->where('status', 'new')->whereNull('checked_at')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))->orderBy('id')->limit($limit)->get();
        foreach ($todo as $a) {
            try {
                $verdict = self::checkOne($a);
            } catch (LlmUnavailable $e) {
                Log::warning('Dhyana Mitra checker: model unavailable, will retry next run: '.$e->getMessage());
                break; // try again next minute
            }
            $out['checked']++;
            $out[$verdict]++;
        }

        return $out;
    }

    public static function checkOne(MitraAnswer $a): string
    {
        $llm = Mitra::llm();
        $u = ['question' => $a->question, 'question_en' => $a->question_en];
        $first = $llm->check($u, self::passages($a->sources ?? []), ['summary_en' => $a->summary_en, 'summary_native' => $a->summary_native]);
        $tokensIn = $first['usage']['in'];
        $tokensOut = $first['usage']['out'];
        $calls = 1;

        if ($first['verdict'] === 'good') {
            self::finish($a, 'checked', 'good', $first['why'], $calls, $tokensIn, $tokensOut);

            return 'good';
        }

        // Second try: more passages, and the checker's note on Sir's main point.
        $retry = null;

        $understood = $llm->understand($a->question, Language::name($a->lang).($a->script === 'latin' ? ' (English letters)' : ''));
        $calls++;
        $tokensIn += $understood['usage']['in'];
        $tokensOut += $understood['usage']['out'];
        $u2 = array_merge($understood, ['lang' => $a->lang, 'script' => $a->script, 'question' => $a->question, 'question_en' => $a->question_en ?: $understood['question_en']]);
        $vector = Embeddings::question($a->question);
        $row = Mitra::compose($llm, $u2, $a->question, $vector, [], 0, 0, 0, (int) config('mitra.retry_passages', 12), $first['main_point'] ?: $first['why']);
        $calls += $row['llm_calls'];
        $tokensIn += $row['tokens_in'];
        $tokensOut += $row['tokens_out'];
        if ($row['found'] ?? false) {
            $second = $llm->check($u, self::passages($row['sources'] ?? []), ['summary_en' => $row['summary_en'], 'summary_native' => $row['summary_native'], 'hinted' => true]);
            $calls++;
            $tokensIn += $second['usage']['in'];
            $tokensOut += $second['usage']['out'];
            if ($second['verdict'] === 'good') {
                $retry = $row;
            }
        }

        if ($retry !== null) {
            $keep = array_intersect_key($retry, array_flip(['found', 'reason', 'category', 'confidence', 'flags', 'question_native', 'summary_native', 'summary_latin', 'summary_en', 'captions', 'sources', 'clip_video', 'clip_start', 'clip_end', 'clip_title', 'clip_lang', 'also', 'model']));
            $a->fill($keep);
            self::finish($a, 'checked', 'improved', 'First answer: '.$first['verdict'].' ('.$first['why'].'). Answered again with more passages.', $calls, $tokensIn, $tokensOut);

            return 'improved';
        }
        if ($first['verdict'] === 'wrong') {
            self::finish($a, 'hidden', 'wrong', 'Hidden by the checker: '.$first['why'].($first['main_point'] ? ' · Sir: '.$first['main_point'] : ''), $calls, $tokensIn, $tokensOut);

            return 'wrong';
        }
        self::finish($a, 'new', 'partial', $first['why'].($first['main_point'] ? ' · Sir: '.$first['main_point'] : ''), $calls, $tokensIn, $tokensOut);

        return 'partial';
    }

    private static function finish(MitraAnswer $a, string $status, string $verdict, string $note, int $calls, int $in, int $out): void
    {
        $a->fill(['status' => $status, 'check_verdict' => $verdict, 'check_note' => mb_substr($note, 0, 1000), 'checked_at' => now()]);
        $a->llm_calls += $calls;
        $a->tokens_in += $in;
        $a->tokens_out += $out;
        $a->save();
    }

    /**
     * The passages an answer was written from, each with the minute before and after (as the answer step saw them).
     *
     * @return list<array{start: int, end: int, text: string, title: string, lang: string, code: string}>
     */
    private static function passages(array $ids): array
    {
        $out = [];
        foreach (MitraChunk::with('video')->whereIn('id', $ids)->get()->sortBy(fn ($c) => array_search($c->id, $ids)) as $c) {
            $parts = collect([$c]);
            if ($c->source === 'transcript') {
                $before = MitraChunk::where('video_id', $c->video_id)->where('source', 'transcript')->where('end_s', '<=', $c->start_s)->orderByDesc('start_s')->first();
                $after = MitraChunk::where('video_id', $c->video_id)->where('source', 'transcript')->where('start_s', '>=', $c->end_s)->orderBy('start_s')->first();
                $parts = collect([$before, $c, $after])->filter();
            }
            $out[] = ['start' => (int) $parts->min('start_s'), 'end' => (int) $parts->max('end_s'), 'text' => $parts->map->passageText()->implode("\n"), 'title' => $c->video->title, 'lang' => $c->video->language, 'code' => $c->video->code];
        }

        return $out;
    }
}
