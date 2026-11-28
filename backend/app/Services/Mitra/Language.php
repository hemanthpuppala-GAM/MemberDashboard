<?php

namespace App\Services\Mitra;

/** Which language a question is in, from its script (or, typed in English letters, from tell-tale words). */
class Language
{
    public const LANGS = ['en', 'te', 'ta', 'kn', 'hi'];

    private const SCRIPTS = [
        'te' => '/[\x{0C00}-\x{0C7F}]/u',
        'ta' => '/[\x{0B80}-\x{0BFF}]/u',
        'kn' => '/[\x{0C80}-\x{0CFF}]/u',
        'hi' => '/[\x{0900}-\x{097F}]/u',
    ];

    /** Romanised words people type when they write their language in English letters. */
    private const ROMAN = [
        'te' => ['dhyanam', 'dhyananlo', 'enduku', 'vastundi', 'vastunda', 'nidra', 'chemata', 'bhayam', 'ela', 'ante', 'nenu', 'naku', 'untundi', 'avutundi', 'kurchun', 'ralut', 'chepp', 'ledu', 'undi', 'cheyali', 'emi', 'emiti', 'avuna', 'kada', 'manchidi', 'telusu', 'ayyindi', 'ayindi', 'ninda', 'kuda'],
        'ta' => ['enna', 'thookam', 'varuthu', 'varudhu', 'epdi', 'eppadi', 'enakku', 'naan', 'dhyanathil', 'sollunga', 'irukku', 'pannum', 'illa', 'yaen', 'nalla', 'seiya', 'podhum', 'mudiyum'],
        'kn' => ['yake', 'nidde', 'nidre', 'baruthe', 'barutte', 'nanage', 'madu', 'heege', 'enu', 'aguthe', 'agutte', 'bevaru', 'kudalu', 'hege', 'bekku', 'madabeku', 'ide', 'illa'],
        'hi' => ['kyon', 'kyun', 'hota hai', 'hoti hai', 'neend', 'aati', 'aata', 'mujhe', 'kaise', 'dhyan me', 'dhyan mein', 'pasina', 'baal', 'kya ', 'hai?', 'hai ', 'karna', 'karte', 'chahiye', 'lagta', 'nahi'],
    ];

    /** @return array{lang: string, script: string} script = native | latin */
    public static function detect(string $text): array
    {
        foreach (self::SCRIPTS as $lang => $rx) {
            if (preg_match($rx, $text)) {
                return ['lang' => $lang, 'script' => 'native'];
            }
        }
        $t = ' '.mb_strtolower($text).' ';
        $best = 'en';
        $bestN = 0;
        foreach (self::ROMAN as $lang => $words) {
            $n = 0;
            foreach ($words as $w) {
                if (str_contains($t, $w)) {
                    $n++;
                }
            }
            if ($n > $bestN) {
                $best = $lang;
                $bestN = $n;
            }
        }

        return $bestN > 0 ? ['lang' => $best, 'script' => 'latin'] : ['lang' => 'en', 'script' => 'native'];
    }

    /** "te_latn" (the UI's choice) → lang + script; "auto"/null → nothing chosen. */
    public static function fromChoice(?string $choice): ?array
    {
        if (! $choice || $choice === 'auto') {
            return null;
        }
        if ($choice === 'te_latn') {
            return ['lang' => 'te', 'script' => 'latin'];
        }

        return in_array($choice, self::LANGS, true) ? ['lang' => $choice, 'script' => 'native'] : null;
    }

    public static function bcp(string $lang): string
    {
        return match ($lang) {
            'te' => 'te-IN', 'ta' => 'ta-IN', 'kn' => 'kn-IN', 'hi' => 'hi-IN', default => 'en-IN',
        };
    }

    public static function name(string $lang): string
    {
        return match ($lang) {
            'te' => 'Telugu', 'ta' => 'Tamil', 'kn' => 'Kannada', 'hi' => 'Hindi', default => 'English',
        };
    }
}
