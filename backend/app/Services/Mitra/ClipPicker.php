<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraChunk;
use App\Models\Settings\Setting;
use Illuminate\Support\Facades\Http;

/**
 * When Claude cannot answer, Gemini (the meaning-search key) picks which of the closest passages has Sir actually
 * addressing the question, and where in it he starts: so the "may help" clip is Sir speaking to the point, not a
 * member's unrelated question that happened to sound similar. Returns null when none does.
 */
class ClipPicker
{
    /**
     * @param  list<array{chunk: MitraChunk, start: int, end: int, text: string}>  $passages
     * @return array{passage: int, start: int}|null
     */
    public static function pick(string $question, array $passages): ?array
    {
        $key = Setting::geminiKey();
        if ($key === null || $passages === []) {
            return null;
        }
        $lines = ["A meditation member asked: {$question}", '', 'Passages from talks by Dr. HariKrishna ("Sir"); transcripts may mix Telugu, Kannada and English, and members also speak in them:'];
        foreach ($passages as $i => $p) {
            $lines[] = "[{$i}] from {$p['start']}s to {$p['end']}s";
            $lines[] = mb_substr($p['text'], 0, 1800);
            $lines[] = '';
        }
        $lines[] = 'Which passage has SIR HIMSELF speaking to this question (not a member asking something else, not just the same topic, and not him leading a guided meditation, unless one is asked for)? '
            .'Return JSON {"passage": number, or -1 if none really does, "start": the second where Sir starts addressing it, within that passage}.';

        $model = (string) config('services.gemini.pick_model', 'gemini-3.8-flash');
        $res = Http::withHeaders(['x-goog-api-key' => $key])->timeout(30)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => [['text' => implode("\n", $lines)]]]],
                // A quick choice, not deep reasoning: light thinking keeps it to a few seconds.
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0, 'thinkingConfig' => ['thinkingLevel' => 'low']],
            ]);
        $out = json_decode((string) $res->json('candidates.0.content.parts.0.text'), true);
        if (! $res->successful() || ! is_array($out)) {
            return null;
        }
        $i = (int) ($out['passage'] ?? -1);
        if (! isset($passages[$i])) {
            return null;
        }
        $p = $passages[$i];

        return ['passage' => $i, 'start' => max($p['start'], min((int) ($out['start'] ?? $p['start']), $p['end'] - 20))];
    }
}
