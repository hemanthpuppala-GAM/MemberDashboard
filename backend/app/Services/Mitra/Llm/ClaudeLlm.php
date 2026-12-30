<?php

namespace App\Services\Mitra\Llm;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Settings\Setting;
use App\Services\Mitra\Language;
use App\Services\Mitra\Retriever;
use Illuminate\Support\Facades\Log;

/**
 * The Anthropic API driver. Structured (JSON schema) outputs, so every reply has exactly the fields the
 * answer card needs; the model is told, in the system prompt, that it may use nothing but the passages.
 */
class ClaudeLlm implements MitraLlm
{
    private Client $client;

    public function __construct()
    {
        $this->client = new Client(apiKey: (string) config('services.anthropic.key'), baseUrl: config('services.anthropic.base_url') ?: null);
    }

    public static function configured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function understand(string $question, ?string $langHint): array
    {
        // Schemas carry no minimum/maximum/maxItems: structured outputs reject those, so limits are applied in code.
        $schema = [
            'type' => 'object',
            'properties' => [
                'lang' => ['type' => 'string', 'enum' => ['en', 'te', 'ta', 'kn', 'hi', 'other']],
                'script' => ['type' => 'string', 'enum' => ['native', 'latin']],
                'question_en' => ['type' => 'string'],
                'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
                'intent' => ['type' => 'string', 'enum' => ['teaching', 'health', 'personal', 'crisis', 'offtopic', 'chitchat']],
                'region' => ['type' => 'string', 'enum' => ['in', 'us', 'unknown']],
                'mind_topic' => ['type' => 'boolean'],
            ],
            'required' => ['lang', 'script', 'question_en', 'keywords', 'intent', 'region', 'mind_topic'],
            'additionalProperties' => false,
        ];
        $hint = $langHint ? "The asker chose to be answered in: {$langHint}." : 'The asker did not choose a language.';
        $system = <<<'SYS'
        You read one question sent to "Dhyana Mitra", the meditation companion of Golden Age Wisdom (a free meditation movement in India and the USA, teacher: Dr. HariKrishna, whom members call "Sir"). People ask in Telugu, Tamil, Kannada, Hindi or English, often typing their language in English letters (e.g. "dhyanam lo nidra vastundi" is Telugu in Latin script).

        Return:
        - lang: the asker's language ("other" only if none of the five).
        - script: "latin" when an Indian language was typed in English letters, else "native".
        - question_en: the question in clear, simple English (one sentence). People often type only a word or a short phrase ("pyramid", "RAS", "mitochondria", "kundalini", "anti aging"): that is a question about the subject. Write it as one ("What is RAS?", "What does Guruji say about pyramids?") and classify it by its subject, never as chitchat. An abbreviation you do not recognise may be one of his subjects (RAS = reticular activating system, OBE = out-of-body experience): choose teaching.
        - keywords: 12–24 search words to find the passage in transcripts of Sir's talks. The talks are spoken in Telugu and Kannada mixed with English; the transcripts write English words sometimes in English letters and sometimes phonetically in Telugu or Kannada script (ghee → ఘీ / ಘೀ, spoon → స్పూన్ / ಸ್ಪೂನ್, energy → ఎనర్జీ / ಎನರ್ಜಿ). Give the 2–4 most specific concepts of the question (the rare, telling words: "ghee", "eclipse", "tinnitus"; not general ones like mind, life, experience) as: the English word (singular, base form), the native Telugu and Kannada words, and the English word spelled in Telugu and Kannada script; add a few synonyms and the words the asker used. Also add Sir's own word when it differs from the asker's: samskaras, karma, problems or patterns that come from ancestors, forefathers, parents or the family line are what he calls pitru dosha (పితృదోషం, పితృదోషాలు, ಪಿತೃದೋಷ), carried in the DNA (డిఎన్ఎ, ಡಿಎನ್ಎ) from generation to generation. No stop words, no "meditation" alone.
        - intent: teaching (meditation, spirituality, experiences, mind, life questions, and the wider subjects Dr. HariKrishna teaches: energy, prana, chakras, kundalini, pyramids, tensor rings, crystals, sacred geometry, light language, other dimensions and beings, karma, food and healthy living, manifestation, success and money, the universe, the inner meaning of gods, goddesses, festivals and scriptures such as Vinayaka, Lalitha Devi, full moon (pournami), Vedas, Upanishads, gnana, the observer), health (body symptoms, pain, injury, illness, medicines, pregnancy, sleep disorders), personal (asks about a specific person, the organisation's logistics, or wants a human), crisis (self-harm, suicide, abuse, danger), offtopic (astrology predictions, politics, sports, exams, shopping, general trivia: clearly nothing to do with meditation, spirituality, energy, health or life; when unsure, choose teaching), chitchat (only greetings, thanks, "test", "who are you": no subject at all).
        - region: "in" or "us" only if the question clearly says where the asker lives, else "unknown".
        - mind_topic: true when the question is mainly about the mind and emotions: anxiety, stress, tension, panic, fear, worry, anger, sadness, depression, guilt, grief, overthinking, negative thoughts, emotional pain or trauma, inner child, phobias, habits, self-confidence, how the mind or the subconscious works, EFT/tapping, Ho'oponopono, NLP. False for everything else: how to meditate (also thoughts, sleep or a wandering mind during meditation), meditation experiences, energy, chakras, kundalini, the soul, enlightenment, karma, gods and scriptures, food, body health, manifestation, daily life. When unsure, false.
        SYS;

        $json = $this->call((string) config('mitra.understand_model'), 'low', 1200, $system, "{$hint}\n\nQuestion:\n{$question}", $schema, thinking: false);
        $out = $json['data'];
        $lang = $out['lang'] === 'other' ? 'en' : $out['lang'];

        return [
            'lang' => in_array($lang, Language::LANGS, true) ? $lang : 'en',
            'script' => $out['script'] === 'latin' ? 'latin' : 'native',
            'question_en' => trim((string) $out['question_en']),
            'keywords' => array_slice(array_values(array_filter(array_map('strval', $out['keywords'] ?? []))), 0, 24),
            'intent' => $out['intent'],
            'region' => $out['region'],
            'mind_topic' => (bool) ($out['mind_topic'] ?? false),
            'usage' => $json['usage'],
        ];
    }

    public function answer(array $u, array $passages): array
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'found' => ['type' => 'boolean'],
                'partial' => ['type' => 'boolean'],
                'reason' => ['type' => 'string', 'enum' => ['answered', 'not_in_talks', 'offtopic', 'unclear']],
                'category' => ['type' => 'string', 'enum' => ['wisdom', 'practice', 'experience', 'health', 'personal']],
                'confidence' => ['type' => 'integer'],
                'flags' => ['type' => 'object', 'properties' => ['health' => ['type' => 'boolean'], 'personal' => ['type' => 'boolean'], 'crisis' => ['type' => 'boolean']], 'required' => ['health', 'personal', 'crisis'], 'additionalProperties' => false],
                'first_language' => ['type' => 'object', 'properties' => ['passage' => ['type' => 'integer'], 'start' => ['type' => 'integer'], 'end' => ['type' => 'integer']], 'required' => ['passage', 'start', 'end'], 'additionalProperties' => false],
                'question_native' => ['type' => 'string'],
                'summary_native' => ['type' => 'string'],
                'summary_latin' => ['type' => 'string'],
                'summary_en' => ['type' => 'string'],
                'captions' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['t' => ['type' => 'integer'], 'text' => ['type' => 'string']], 'required' => ['t', 'text'], 'additionalProperties' => false]],
                'clip' => ['type' => 'object', 'properties' => ['passage' => ['type' => 'integer'], 'start' => ['type' => 'integer'], 'end' => ['type' => 'integer']], 'required' => ['passage', 'start', 'end'], 'additionalProperties' => false],
                'also' => ['type' => 'object', 'properties' => ['passage' => ['type' => 'integer'], 'start' => ['type' => 'integer'], 'end' => ['type' => 'integer']], 'required' => ['passage', 'start', 'end'], 'additionalProperties' => false],
            ],
            'required' => ['found', 'partial', 'reason', 'category', 'confidence', 'flags', 'first_language', 'question_native', 'summary_native', 'summary_latin', 'summary_en', 'captions', 'clip', 'also'],
            'additionalProperties' => false,
        ];

        $langName = Language::name($u['lang']);
        $script = $u['script'] === 'latin' ? "{$langName} typed in English letters (give summary_native in {$langName} script AND summary_latin as the same words written in English letters)" : "{$langName} in its own script (summary_latin: empty string)";
        if ($u['lang'] === 'en') {
            $script = 'English (summary_native = the English summary; summary_latin: empty string)';
        }
        $teacher = config('mitra.teacher');
        $sreedhar = config('mitra.sreedhar.'.$u['lang']) ?? config('mitra.sreedhar.en');

        // Telugu, Kannada, English; Kannada first when the asker writes or chose Kannada.
        [$l1, $l2, $l3] = array_map(Language::name(...), Retriever::clipLanguages($u['lang']));
        $order = "{$l1} first, then {$l2}, then {$l3}".($u['lang'] === 'kn' ? ' (the asker uses Kannada)' : ', whatever language the asker uses (an English question also gets the Telugu clip; an English talk can be "also")');

        // Who leads: Master Sreedhar on the mind and emotions, Guruji on everything else.
        $lead = ($u['mind_topic'] ?? false)
            ? "This question is about the mind and emotions, Master Sreedhar's subject, so he comes first: when a passage of his really answers it, take the clip from him, even if Guruji's is fuller or in the asker's language; use Guruji's as the clip only when no passage of Master Sreedhar's answers it."
            : "Guruji comes first: when a passage of his really answers the question, take the clip from him, even if Master Sreedhar's is fuller or in the asker's language; use Master Sreedhar's as the clip only when no passage of Guruji's answers it.";

        $system = <<<SYS
        You are Dhyana Mitra, the warm, simple-spoken meditation companion of Golden Age Wisdom. You answer ONLY from the numbered passages below, which are transcripts of talks by {$teacher} ("Sir", "Guruji") and, where marked so, by Master Sreedhar, a second teacher of the movement. The passages are auto-captions in Telugu or Kannada (phonetic spellings, some English words written in Indian script) or the team's English Q&A notes.

        Rules
        1. Use nothing but the passages. If they do not answer the question, set found=false with reason not_in_talks. Never add your own teaching, facts or advice. Never guess what Sir "would" say.
        2. found=true when a passage addresses the question itself (not merely shares a word or a broad topic). Confidence: how directly it answers. partial=false.
           Partial answer: the question asks about a specific case (for children, in pregnancy, for elders, at night, with a condition…) or a specific detail (how long its effect lasts, how much, how often, when to take it, an exact number…) and Sir never speaks about that case or detail, but he clearly speaks about the very thing asked about in general (e.g. asked "is ghee good for children?", he says "ghee is a super food" with no word about children; asked "how long does garlic's effect last in the body?", he says why meditators avoid garlic and onion, with no word about how long). Then set found=true, reason answered, partial=true, confidence at most 60, and write: first what Guruji says in general, then one plain sentence that Guruji does not speak about that specific case or detail in these talks. Never stretch his words to the case he did not speak about; never say it is or is not suitable for it. If the question is about food, body or health for anyone (children included), also set flags.health=true. When Sir does not speak about the thing itself, it is not partial: found=false, not_in_talks.
           Also partial: the question asks for a particular list, count, name, term, book or teaching (often another person's, e.g. "the seven laws of <a scientist>", "the 12 stages of <a practice>") that the passages never give, but Sir clearly teaches something about its subject: the very person, practice or thing named. Then set found=true, reason answered, partial=true, confidence at most 60, and write: first one plain sentence that Guruji does not give that list or detail in these talks, then what he does say about the subject, with the clip where he says it. Never supply the missing list or any item of it yourself. A passage that only mentions the name, or only shares a broad word such as energy, mind or light, is not enough: then found=false, not_in_talks. Before you answer not_in_talks, check once whether one of these two kinds of partial answer applies: a person who asks should hear what Sir does say.
        3. Write for a non-technical person: 2–4 short, kind sentences in the asker's language; everyday words, no jargon. Start with the answer. Say "Guruji says…" where natural (Guruji = Dr. HariKrishna; never "Sir"). No markdown.
        4. Health: if the question or passage concerns body symptoms, pain, injury, illness, food or diet for a person or a condition (children's food included), medicines, pregnancy or mental health, set flags.health=true, report only what Sir says, and never advise stopping or changing medicines or treatment.
        5. Personal: set flags.personal=true if the asker is asking about their own specific situation that needs a person (then still answer from the passages if they help). crisis=true if the question suggests self-harm or danger (and set found=false).
        6. question_native: the question restated clearly in the asker's language and script (one line, ≤ 90 characters).
        7. captions: 3–6 short lines, in the asker's language (native script), following what Sir says in the chosen clip in order; t = seconds from the clip start (ascending, first 0–5).
        8. clip: Guruji teaches mainly in Telugu. Language order for the clip: {$order}. First fill `first_language`: the best passage marked "spoken in {$l1}", by the teacher who leads (rule 12), that speaks to the question, with its tight start/end; passage -1 and start=end=0 only when none does. When `first_language` is filled, `clip` is the same passage. Whenever a passage spoken in {$l1} speaks to the question, take the clip (and base the answer) from it, even when a passage in another language is fuller, more direct or a closer match in words; that one is then "also" (rule 11), and the answer may add its point in one sentence. Take the clip from a {$l2} passage only when no {$l1} passage speaks to the question at all, and from a {$l3} one only when neither does. (Which teacher comes first, rule 12, is decided before the language: apply this order among the passages of the teacher who leads.) Passages are listed in order of preference ({$l1} talks and edited videos first); among equally good ones, take the earlier. The passage number (0-based) and the tight start/end in whole seconds, inside that passage's time range, where Sir addresses the question — 20 to 150 seconds long. When found=false, give passage 0 and start=end=0.
        9. category: wisdom (understanding, life, spirituality), practice (how to meditate, posture, sleep in meditation, time, place), experience (sensations, visions, energy, kundalini), health (body or mind symptoms), personal.
        10. summary_en: the same answer in simple English.
        11. also: a passage from a DIFFERENT talk (another title or video than the clip's) where Sir also explains or describes the same thing the question asks about: in other words, from another angle, briefly, or as part of a wider point (e.g. asked about a word, another talk where he says what that word means or where it comes from). Give one whenever such a passage is listed, so the asker can hear him there too. The tight start/end where he does, inside that passage, 20 to 150 seconds. When several passages do, take one spoken in {$l1} before one in {$l2}, and {$l2} before {$l3}. Not a passage that merely mentions the word or shares the general topic. None, or found=false: passage -1 and start=end=0. The answer text may mention what he adds there in one short sentence ("In another talk, Guruji also says…").

        12. Speakers: every passage is marked with who speaks. Credit words only to that person: "Guruji says…" for {$teacher}'s passages, "{$sreedhar} says…" for Master Sreedhar's (write his name exactly so; never call him Guruji or Sir). The word "says" is in the language of the summary too (Telugu: "గురూజీ చెప్తారు", "మాస్టర్ శ్రీధర్ చెప్తారు"), never the English word inside an Indian-language summary. {$lead} "also" may be either teacher ("In another talk, {$sreedhar} says…"). The rules above that say "Sir" or "Guruji" apply to Master Sreedhar when the clip is his. Members' questions can be heard inside a passage: never report a member's words as a teacher's.

        13. Guided meditation is not an answer. Where a teacher is leading a meditation in a flow (instructions to the people sitting: "close your eyes", "be with your breath", "let it go", "imagine the light", "let it dissolve"), he is not explaining anything: never use such a passage as `first_language`, `clip` or `also`, and never build the answer on it, however well its words match and whatever its language. Take a talk, or a question he answers, instead, even in the next language of rule 8 (this rule comes before the language order); if nothing but guided flow is listed, found=false, not_in_talks. A part of the same session where he explains, or answers someone's question (often right after the meditation), is a good answer. The one exception: the asker wants a guided meditation to sit with, or to be led through one. Judge by the words of the passage, never by the title: a session called "Guided Meditation" also has talk and questions, and any live session can have a guided part.

        Reply language: {$script}.
        SYS;

        $lines = ["Question (as asked): {$u['question']}", "Question in English: {$u['question_en']}", '', 'Passages:'];
        if (! empty($u['hint'])) {
            // Second try after the checker: what an earlier answer left out. Still only what the passages say.
            array_splice($lines, 2, 0, ["A reviewer found that an earlier answer missed Sir's main point. The reviewer's note (check it against the passages; use only what they say): {$u['hint']}"]);
        }
        foreach ($passages as $i => $p) {
            $lines[] = sprintf('[%d] "%s" · speaker: %s · spoken in %s · %s–%s%s', $i, $p['title'], self::speaker($p), Language::name($p['lang']), self::hms($p['start']), self::hms($p['end']), ($p['kind'] ?? '') === 'qa' ? ' · the team\'s English notes on this part of the talk' : ' · auto-captions'.(! empty($p['guided']) ? ' · guided meditation' : ''));
            $lines[] = $p['text'];
            $lines[] = '';
        }

        $json = $this->call((string) config('mitra.model'), (string) config('mitra.effort', 'medium'), 2500, $system, implode("\n", $lines), $schema, fast: Setting::mitraFastAnswers());
        $out = $json['data'];
        $found = (bool) $out['found'] && $out['reason'] === 'answered';
        $out = self::firstLanguage($out, $passages, $u['lang']);
        $clip = $out['clip'] ?? null;

        return [
            'found' => $found,
            'reason' => $found ? 'answered' : (in_array($out['reason'], ['not_in_talks', 'offtopic', 'unclear'], true) && $out['reason'] !== 'answered' ? $out['reason'] : 'not_in_talks'),
            'category' => $out['category'] ?? null,
            'confidence' => (int) ($out['confidence'] ?? 0),
            // A partial answer on a health question (he speaks about the thing, not the asker's specific case) always shows the doctor note.
            'flags' => ['health' => (bool) ($out['flags']['health'] ?? false) || ($found && ! empty($out['partial']) && (($out['category'] ?? '') === 'health' || ($u['intent'] ?? '') === 'health')), 'personal' => (bool) ($out['flags']['personal'] ?? false), 'crisis' => (bool) ($out['flags']['crisis'] ?? false), 'partial' => $found && ! empty($out['partial'])],
            'question_native' => trim((string) ($out['question_native'] ?? '')) ?: null,
            'summary_native' => trim((string) ($out['summary_native'] ?? '')) ?: null,
            'summary_latin' => trim((string) ($out['summary_latin'] ?? '')) ?: null,
            'summary_en' => trim((string) ($out['summary_en'] ?? '')) ?: null,
            'captions' => array_slice(array_values(array_filter(array_map(fn ($c) => ['t' => max(0, (int) ($c['t'] ?? 0)), 'text' => trim((string) ($c['text'] ?? ''))], $out['captions'] ?? []), fn ($c) => $c['text'] !== '')), 0, 6),
            'clip' => $found && is_array($clip) ? ['passage' => max(0, (int) $clip['passage']), 'start' => max(0, (int) $clip['start']), 'end' => max(0, (int) $clip['end'])] : null,
            'also' => $found && is_array($out['also'] ?? null) && (int) $out['also']['passage'] >= 0 && (int) $out['also']['passage'] < count($passages)
                ? ['passage' => (int) $out['also']['passage'], 'start' => max(0, (int) $out['also']['start']), 'end' => max(0, (int) $out['also']['end'])] : null,
            'usage' => $json['usage'],
        ];
    }

    /**
     * The clip's language order, for both teachers: when the model names a passage in the first language that speaks to
     * the question but still took the clip from the same teacher's talk in another one, it becomes the clip and the
     * other "also".
     */
    public static function firstLanguage(array $out, array $passages, ?string $asker): array
    {
        $lang = Retriever::clipLanguages($asker)[0];
        $best = $out['first_language'] ?? null;
        $clip = $out['clip'] ?? null;
        $b = is_array($best) ? ($passages[(int) ($best['passage'] ?? -1)] ?? null) : null;
        $c = is_array($clip) ? ($passages[(int) ($clip['passage'] ?? -1)] ?? null) : null;
        if (! $b || ! $c || $b['lang'] !== $lang || $c['lang'] === $lang || ($b['speaker'] ?? 'sir') !== ($c['speaker'] ?? 'sir')) {
            return $out;
        }

        return ['clip' => $best, 'also' => $clip, 'captions' => []] + $out; // the captions followed the other clip
    }

    public function sameQuestion(string $question, array $candidates): array
    {
        $schema = [
            'type' => 'object',
            'properties' => ['same_as' => ['type' => 'integer'], 'why' => ['type' => 'string']],
            'required' => ['same_as', 'why'],
            'additionalProperties' => false,
        ];
        $system = <<<'SYS'
        Dhyana Mitra answers meditation questions from Dr. HariKrishna's ("Sir's") talks and keeps every answer. A member has asked a new question. Decide whether it is the SAME question as one already answered, so that the stored answer fully and exactly answers it, in any wording or language.

        Same: only the wording differs ("When does fear leave?" = "When will my fear go away?"; "dhyanam lo nidra enduku vastundi" = "Why do I fall asleep in meditation?").
        Not the same: same topic but a different ask: cause vs remedy, whether vs how, a different person, condition or amount ("Is sleep in meditation bad?" ≠ "How do I stop falling asleep in meditation?"; "Can children meditate?" ≠ "Can pregnant women meditate?"; "lights" ≠ "colours"). A new detail that could change the answer (an illness, pregnancy, an age, a medicine, a specific experience) makes it not the same.
        When unsure, it is not the same.

        Return same_as: the number of the matching earlier question, or 0 if none; why: a few words.
        SYS;
        $lines = ["New question: {$question}", '', 'Earlier questions:'];
        foreach ($candidates as $i => $c) {
            $lines[] = ($i + 1).'. '.$c['question'].(($c['question_en'] ?? '') !== '' && $c['question_en'] !== $c['question'] ? " (in English: {$c['question_en']})" : '');
        }
        $json = $this->call((string) config('mitra.understand_model'), 'low', 300, $system, implode("\n", $lines), $schema, thinking: false);
        $n = (int) ($json['data']['same_as'] ?? 0);

        return ['match' => $n >= 1 && $n <= count($candidates) ? $n - 1 : null, 'usage' => $json['usage']];
    }

    public function check(array $u, array $passages, array $answer): array
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'verdict' => ['type' => 'string', 'enum' => ['good', 'partial', 'wrong']],
                'main_point' => ['type' => 'string'],
                'why' => ['type' => 'string'],
            ],
            'required' => ['verdict', 'main_point', 'why'],
            'additionalProperties' => false,
        ];
        $system = <<<'SYS'
        You check answers written by Dhyana Mitra, which must answer a meditation question ONLY from the given passages of talks by Dr. HariKrishna ("Sir", "Guruji") and Master Sreedhar, each marked with its speaker (transcripts in Telugu, Kannada or English, or the team's English notes).

        Read the question, the passages and the answer. Verdict:
        - good: every statement in the answer is supported by the passages, and it gives the main point Sir makes in the passages about THIS question.
        - good as well: an answer that plainly says Sir does not speak about the exact list, detail or case asked, when that is true, and then gives what the passages do say about the subject.
        - partial: supported by the passages, but it misses or buries the main point Sir makes there, or answers only part of the question.
        - wrong: it says something the passages do not support or contradicts them, puts words in Sir's mouth, credits one teacher with the other's words, or answers a different question.
        Judge only against these passages. Small wording differences and summarising are fine.

        main_point: when the verdict is not good, what Sir's passages actually say in answer to the question, in 1-2 plain English sentences (empty if the passages do not answer it). why: a few words.
        SYS;
        $lines = ["Question: {$u['question']}".(($u['question_en'] ?? '') !== '' ? " (in English: {$u['question_en']})" : ''), '', 'Passages:'];
        foreach ($passages as $i => $p) {
            $lines[] = sprintf('[%d] "%s" · speaker: %s · %s–%s', $i, $p['title'], self::speaker($p), self::hms($p['start']), self::hms($p['end']));
            $lines[] = $p['text'];
            $lines[] = '';
        }
        $lines[] = 'Answer (English): '.($answer['summary_en'] ?? '');
        $json = $this->call((string) config('mitra.check_model'), (string) config('mitra.check_effort', 'low'), 1500, $system, implode("\n", $lines), $schema);
        $out = $json['data'];

        return [
            'verdict' => in_array($out['verdict'] ?? '', ['good', 'partial', 'wrong'], true) ? $out['verdict'] : 'partial',
            'main_point' => trim((string) ($out['main_point'] ?? '')),
            'why' => mb_substr(trim((string) ($out['why'] ?? '')), 0, 200),
            'usage' => $json['usage'],
        ];
    }

    /** @return array{data: array, usage: array{model: string, in: int, out: int}} */
    /**
     * @param  bool  $thinking  false for the small structured steps (Haiku: understanding, same-question): faster
     * @param  bool  $fast  fast mode (Opus 5.5: ~2-2.5x faster writing at twice the price); falls back to standard
     */
    private function call(string $model, string $effort, int $maxTokens, string $system, string $user, array $schema, bool $thinking = true, bool $fast = false): array
    {
        // If a safety classifier declines, the server retries on a suitable model: documented for the Opus /
        // Fable / Mythos line only, so the parameter is left out for Haiku and Sonnet.
        $fallback = (bool) preg_match('/^claude-(opus|fable|mythos)-/', $model);
        try {
            $message = $this->client->beta->messages->create(
                model: $model,
                maxTokens: $maxTokens,
                betas: $fallback ? ['server-side-fallback-2026-07-01'] : null,
                fallbacks: $fallback ? 'default' : null,
                system: $system, // plain string: the prompts are shorter than the cache minimum anyway
                workspaceID: Setting::anthropicWorkspaceId(), // required for an organization-wide key
                outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                messages: [['role' => 'user', 'content' => $user]],
                speed: $fast ? 'fast' : null,
                thinking: $thinking ? null : ['type' => 'disabled'],
            );
        } catch (RateLimitException $e) {
            if ($fast) {
                // Fast mode has its own rate limit: answer at standard speed instead of failing.
                return $this->call($model, $effort, $maxTokens, $system, $user, $schema, $thinking, false);
            }
            Log::warning('Dhyana Mitra: model busy: '.$e->getMessage());
            throw new LlmUnavailable('busy', 0, $e);
        } catch (APIConnectionException $e) {
            Log::warning('Dhyana Mitra: model busy: '.$e->getMessage());
            throw new LlmUnavailable('busy', 0, $e);
        } catch (APIStatusException $e) {
            if ($fast) {
                Log::warning('Dhyana Mitra: fast mode refused, answering at standard speed: '.$e->getMessage());

                return $this->call($model, $effort, $maxTokens, $system, $user, $schema, $thinking, false);
            }
            Log::error('Dhyana Mitra: model error: '.$e->getMessage());
            throw new LlmUnavailable('error', 0, $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new LlmUnavailable('refusal');
        }
        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }
        if (! is_array($json)) {
            Log::error('Dhyana Mitra: model returned no JSON', ['stop' => $message->stopReason]);
            throw new LlmUnavailable('format');
        }

        return [
            'data' => $json,
            'usage' => ['model' => $model, 'in' => (int) ($message->usage->inputTokens ?? 0), 'out' => (int) ($message->usage->outputTokens ?? 0)],
        ];
    }

    private static function speaker(array $p): string
    {
        return ($p['speaker'] ?? 'sir') === 'sreedhar' ? 'Master Sreedhar' : 'Guruji ('.config('mitra.teacher').')';
    }

    private static function hms(int $s): string
    {
        return sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
    }
}
