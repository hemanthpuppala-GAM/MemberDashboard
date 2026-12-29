<?php

namespace App\Services\Mitra\Llm;

use App\Services\Mitra\Language;

/**
 * Offline stand-in (MITRA_LLM=fake): tests and local previews. Detects the script, splits words into search
 * terms (with a few Telugu/Kannada equivalents), and "answers" with the first passage found.
 */
class FakeLlm implements MitraLlm
{
    /** English → Telugu/Kannada words, enough for the fixtures and a local demo. */
    private const WORDS = [
        'sleep' => ['నిద్ర', 'ನಿದ್ರೆ', 'ನಿದ್ದೆ'], 'sleepy' => ['నిద్ర'], 'asleep' => ['నిద్ర'], 'nidra' => ['నిద్ర', 'sleep'], 'neend' => ['నిద్ర', 'sleep'],
        'fear' => ['భయం', 'ಭಯ'], 'bhayam' => ['భయం', 'fear'], 'dar' => ['భయం', 'fear'],
        'sweat' => ['చెమట', 'ಬೆವರು'], 'sweating' => ['చెమట'], 'chemata' => ['చెమట', 'sweat'],
        'enlightenment' => ['జ్ఞానోదయం'], 'kundalini' => ['కుండలిని'], 'thoughts' => ['ఆలోచనలు'],
    ];

    public function understand(string $question, ?string $langHint): array
    {
        if (str_contains($question, '[busy]')) {
            throw new LlmUnavailable('busy'); // tests: the model cannot be reached
        }
        $d = Language::detect($question);
        $lower = mb_strtolower($question);
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $keywords = [];
        foreach ($words as $w) {
            if (mb_strlen($w) >= 3) {
                $keywords[] = $w;
            }
            foreach (self::WORDS[$w] ?? [] as $alt) {
                $keywords[] = $alt;
            }
        }
        $intent = 'teaching';
        if (preg_match('/suicide|kill myself|end my life|చనిపోవాలని|ಸಾಯಬೇಕು|आत्महत्या/u', $lower)) {
            $intent = 'crisis';
        } elseif (preg_match('/horoscope|cricket|politic|election|stock market|lottery/u', $lower)) {
            $intent = 'offtopic';
        } elseif (preg_match('/sweat|hair|pain|headache|bp|sugar|medicine|doctor|చెమట|నొప్పి/u', $lower)) {
            $intent = 'health';
        }

        return [
            'lang' => $d['lang'],
            'script' => $d['script'],
            'question_en' => $question,
            'keywords' => array_values(array_unique($keywords)),
            'intent' => $intent,
            'region' => 'unknown',
            'mind_topic' => (bool) preg_match('/anxiety|stress|ఆందోళన/u', $lower),
            'usage' => ['model' => 'fake', 'in' => 0, 'out' => 0],
        ];
    }

    public function answer(array $u, array $passages): array
    {
        $usage = ['model' => 'fake', 'in' => 0, 'out' => 0];
        if ($passages === []) {
            return ['found' => false, 'reason' => 'not_in_talks', 'category' => null, 'confidence' => 0, 'flags' => ['health' => false, 'personal' => false, 'crisis' => false],
                'question_native' => $u['question'] ?? null, 'summary_native' => null, 'summary_latin' => null, 'summary_en' => null, 'captions' => [], 'clip' => null, 'also' => null, 'usage' => $usage];
        }
        $p = $passages[0];
        $text = preg_replace('/^(Q:.*\n)?A:\s*/u', '', $p['text']) ?? $p['text'];
        $summary = mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 0, 320);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\n|(?<=[.?!।])\s+/u', $text) ?: [])));
        $caps = [];
        foreach (array_slice($lines, 0, 4) as $i => $line) {
            $caps[] = ['t' => $i * 8, 'text' => mb_substr($line, 0, 140)];
        }
        $health = $u['intent'] === 'health';

        return [
            'found' => true,
            'reason' => 'answered',
            'category' => $health ? 'health' : (preg_match('/నిద్ర|sleep/u', $u['question'] ?? '') ? 'practice' : 'wisdom'),
            'confidence' => 70,
            'flags' => ['health' => $health, 'personal' => false, 'crisis' => false, 'partial' => false],
            'question_native' => $u['question'] ?? null,
            'summary_native' => $summary,
            'summary_latin' => ($u['script'] ?? 'native') === 'latin' ? 'Latin: '.$summary : null,
            'summary_en' => 'In short: '.$summary,
            'captions' => $caps,
            'clip' => ['passage' => 0, 'start' => $p['start'], 'end' => min($p['end'], $p['start'] + 90)],
            'also' => (function () use ($passages, $p) {
                foreach ($passages as $i => $q) {
                    if (($q['title'] ?? '') !== ($p['title'] ?? '')) {
                        return ['passage' => $i, 'start' => $q['start'], 'end' => min($q['end'], $q['start'] + 60)];
                    }
                }

                return null;
            })(),
            'usage' => $usage,
        ];
    }

    /** Tests: a candidate counts as the same question when its meaning score is at least 0.95. */
    public function sameQuestion(string $question, array $candidates): array
    {
        foreach ($candidates as $i => $c) {
            if ($c['similarity'] >= 0.95) {
                return ['match' => $i, 'usage' => ['model' => 'fake', 'in' => 0, 'out' => 0]];
            }
        }

        return ['match' => null, 'usage' => ['model' => 'fake', 'in' => 0, 'out' => 0]];
    }

    /** Tests: "[partial]" or "[wrong]" in the question decides the first verdict; a second try (with a hint) is good. */
    public function check(array $u, array $passages, array $answer): array
    {
        $q = $u['question'] ?? '';
        $verdict = ! empty($answer['hinted']) ? 'good' : (str_contains($q, '[wrong]') ? 'wrong' : (str_contains($q, '[partial]') ? 'partial' : 'good'));
        if (str_contains($q, '[always-wrong]')) {
            $verdict = 'wrong';
        }
        if (str_contains($q, '[always-partial]')) {
            $verdict = 'partial';
        }

        return ['verdict' => $verdict, 'main_point' => $verdict === 'good' ? '' : 'Sir says sleep in meditation is natural.', 'why' => 'fake', 'usage' => ['model' => 'fake', 'in' => 0, 'out' => 0]];
    }
}
