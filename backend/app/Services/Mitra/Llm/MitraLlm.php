<?php

namespace App\Services\Mitra\Llm;

/**
 * The two model calls behind an answer. `understand` reads the question (language, script, search words);
 * `answer` composes the reply from the passages only. Both return plain arrays so the fake driver can stand in.
 */
interface MitraLlm
{
    /**
     * @return array{lang: string, script: string, question_en: string, keywords: list<string>, intent: string, region: string, mind_topic: bool, usage: array{model: string, in: int, out: int}}
     *                                                                                                                                                                          intent: teaching | health | personal | crisis | offtopic | chitchat · region: in | us | unknown · mind_topic: Master Sreedhar leads
     */
    public function understand(string $question, ?string $langHint): array;

    /**
     * @param  array  $u  the understanding above (+ lang/script finally chosen)
     * @param  list<array{start: int, end: int, text: string, title: string, lang: string, code: string}>  $passages
     * @return array{found: bool, reason: string, category: ?string, confidence: int, flags: array{health: bool, personal: bool, crisis: bool}, question_native: ?string, summary_native: ?string, summary_latin: ?string, summary_en: ?string, captions: list<array{t: int, text: string}>, clip: ?array{passage: int, start: int, end: int}, usage: array{model: string, in: int, out: int}}
     */
    public function answer(array $u, array $passages): array;

    /**
     * Is the new question the same question as one already answered, so that its answer fully answers it?
     * Same topic is not enough ("Is sleep in meditation bad?" ≠ "How do I stop falling asleep?").
     *
     * @param  list<array{question: string, question_en: ?string, similarity: float}>  $candidates  best first
     * @return array{match: ?int, usage: array{model: string, in: int, out: int}} match = index into $candidates
     */
    public function sameQuestion(string $question, array $candidates): array;

    /**
     * The automatic checker: does the answer say what the passages say, and give Sir's main point for this question?
     *
     * @param  array  $u  question (as asked) and question_en
     * @param  list<array{start: int, end: int, text: string, title: string, lang: string, code: string}>  $passages
     * @param  array{summary_en: ?string, summary_native: ?string}  $answer
     * @return array{verdict: string, main_point: string, why: string, usage: array{model: string, in: int, out: int}} verdict: good | partial | wrong
     */
    public function check(array $u, array $passages, array $answer): array;
}
