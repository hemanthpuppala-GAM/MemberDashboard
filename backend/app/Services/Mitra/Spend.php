<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAnswerAlias;
use Illuminate\Support\Carbon;

/**
 * What Dhyana Mitra has spent on the Claude API, from the token counts stored with every answer. An answer that was
 * written (two or more model calls: understand, answer, check) is priced at the answering model's rates; a reply that
 * needed only the first step (off topic, nothing found) and "same question?" checks for reuse at the first step's.
 * An estimate at list prices: fast mode (2x on the answering step) and Gemini (meaning search, transcription) are
 * not included. Exact figures are in the Anthropic Console.
 */
class Spend
{
    /** @return array{usd: float, inr: int} */
    public static function since(?Carbon $from): array
    {
        $p = config('mitra.prices');
        $answers = MitraAnswer::query()->when($from, fn ($q) => $q->where('created_at', '>=', $from));
        $rate = fn (array $m, $in, $out) => ((int) $in * $m['in'] + (int) $out * $m['out']) / 1_000_000;

        $written = $answers->clone()->where('llm_calls', '>=', 2)->selectRaw('sum(tokens_in) i, sum(tokens_out) o')->first();
        $first = $answers->clone()->where('llm_calls', 1)->selectRaw('sum(tokens_in) i, sum(tokens_out) o')->first();
        $reuse = MitraAnswerAlias::query()->when($from, fn ($q) => $q->where('created_at', '>=', $from))->selectRaw('sum(tokens_in) i, sum(tokens_out) o')->first();

        $usd = $rate($p['answer'], $written->i, $written->o) + $rate($p['understand'], $first->i, $first->o) + $rate($p['understand'], $reuse->i, $reuse->o);

        return ['usd' => round($usd, 2), 'inr' => (int) round($usd * (float) config('mitra.usd_inr'))];
    }

    /** @return array{today: array, month: array, total: array, usd_inr: float} */
    public static function summary(): array
    {
        // "Today" and "this month" start at midnight India time (the database keeps UTC).
        $tz = (string) config('mitra.spend_timezone', 'Asia/Kolkata');

        return [
            'today' => self::since(Carbon::today($tz)->utc()),
            'month' => self::since(Carbon::today($tz)->startOfMonth()->utc()),
            'total' => self::since(null),
            'usd_inr' => (float) config('mitra.usd_inr'),
        ];
    }
}
