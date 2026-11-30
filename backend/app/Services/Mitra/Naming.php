<?php

namespace App\Services\Mitra;

/**
 * How Mitra names Dr. HariKrishna, the same for everyone: "Guruji Dr. HariKrishna" the first time in an answer,
 * "Guruji" after that and on buttons. Stored answers (and the passages' own wording) say "Sir"; this turns it into
 * the common name when an answer is shown, read aloud or shared. One honorific only: no "garu"/"ji" on top.
 * Mirrors publicize() in frontend/src/mitra/copy.js.
 */
class Naming
{
    private const FORMS = [
        // [pattern for "Sir", full name, short name]
        ['/\bSir\b/u', 'Guruji Dr. HariKrishna', 'Guruji'],
        ['/సర్(?=[\s\p{P}\x{200C}]|$)/u', 'గురూజీ డా. హరికృష్ణ', 'గురూజీ'],
        ['/ಸರ್(?=[\s\p{P}\x{200C}]|$)/u', 'ಗುರೂಜಿ ಡಾ. ಹರಿಕೃಷ್ಣ', 'ಗುರೂಜಿ'],
        ['/सर(?=[\s\p{P}\x{200C}]|$)/u', 'गुरुजी डॉ. हरिकृष्ण', 'गुरुजी'],
        ['/சாரின்|சாருடைய/u', 'குருஜி டாக்டர் ஹரிகிருஷ்ணாவின்', 'குருஜியின்'],
        ['/சார்(?=[\s\p{P}\x{200C}]|$)/u', 'குருஜி டாக்டர் ஹரிகிருஷ்ணா', 'குருஜி'],
    ];

    /** @param  bool  $full  true for an answer (full name once, then short); false for labels (short only) */
    public static function publicize(?string $text, bool $full = true): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $named = ! $full;
        foreach (self::FORMS as [$re, $long, $short]) {
            $text = preg_replace_callback($re, function () use (&$named, $long, $short) {
                if (! $named) {
                    $named = true;

                    return $long;
                }

                return $short;
            }, $text) ?? $text;
        }

        return $text;
    }
}
