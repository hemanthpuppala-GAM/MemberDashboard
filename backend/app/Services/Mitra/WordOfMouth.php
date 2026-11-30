<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraShare;
use App\Models\People\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Admin → Dhyana Mitra → Word of mouth: how Sir's teachings travel from person to person.
 *
 * Each share link is a node; "Pass it on" makes a child link one hop further. A sharer's reach is every person
 * (unique device) who opened their links or any link further down their chains. Counts are per link, never per
 * receiver: no one who opened a link is identified.
 */
class WordOfMouth
{
    /** @var Collection<int, MitraShare> */
    private Collection $shares;

    /** @var array<int, list<int>> share id => child ids */
    private array $children = [];

    public function __construct()
    {
        $this->shares = MitraShare::query()
            ->get(['id', 'answer_id', 'parent_id', 'auto_parent', 'member_id', 'sharer_name', 'hops', 'channel', 'lang', 'opens', 'unique_opens', 'passes', 'askers', 'plays', 'subscribes', 'created_at'])
            ->keyBy('id');
        foreach ($this->shares as $s) {
            if ($s->parent_id && isset($this->shares[$s->parent_id])) {
                $this->children[$s->parent_id][] = $s->id;
            }
        }
    }

    /** @param  list<int>  $roots  @return array<int, true> every link in the chains below (and including) these */
    private function below(array $roots): array
    {
        $seen = [];
        $stack = $roots;
        while ($stack !== []) {
            $id = array_pop($stack);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($this->children[$id] ?? [] as $c) {
                $stack[] = $c;
            }
        }

        return $seen;
    }

    /** @param  array<int, true>  $ids */
    private function sum(array $ids, string $col): int
    {
        $n = 0;
        foreach (array_keys($ids) as $id) {
            $n += (int) $this->shares[$id]->{$col};
        }

        return $n;
    }

    /** @param  array<int, true>  $ids */
    private function deepest(array $ids): int
    {
        $max = 0;
        foreach (array_keys($ids) as $id) {
            $max = max($max, (int) $this->shares[$id]->hops);
        }

        return $max;
    }

    public function overview(): array
    {
        $s = $this->shares;
        $weeks = [];
        $start = Carbon::now()->startOfWeek()->subWeeks(11);
        for ($w = 0; $w < 12; $w++) {
            $from = $start->copy()->addWeeks($w);
            $to = $from->copy()->addWeek();
            $in = $s->filter(fn ($x) => $x->created_at >= $from && $x->created_at < $to);
            $weeks[] = ['week' => $from->toDateString(), 'links' => $in->count(), 'passed_on' => $in->whereNotNull('parent_id')->count()];
        }

        // Members who shared, with the reach of everything below their links.
        $sharers = $s->whereNotNull('member_id')->groupBy('member_id')->map(function (Collection $mine, $memberId) {
            $below = $this->below($mine->pluck('id')->all());

            return [
                'member_id' => (int) $memberId,
                'links' => $mine->count(),
                'reached' => $this->sum($below, 'unique_opens'),
                'opens' => $this->sum($below, 'opens'),
                'passed_on_by_others' => count($below) - $mine->count(),
                'new_askers' => $this->sum($below, 'askers'),
                'plays' => $this->sum($below, 'plays'),
                'longest_chain' => $this->deepest($below),
                'last_shared' => $mine->max('created_at')?->toIso8601String(),
            ];
        })->sortByDesc('reached')->values()->take(50);
        $names = Member::whereIn('id', $sharers->pluck('member_id'))->pluck('name', 'id');
        $sharers = $sharers->map(fn ($r) => $r + ['name' => $names[$r['member_id']] ?? 'Member #'.$r['member_id']])->values();

        $answers = $s->groupBy('answer_id')->map(function (Collection $links, $answerId) {
            $ids = array_fill_keys($links->pluck('id')->all(), true);

            return [
                'answer_id' => (int) $answerId,
                'links' => $links->count(),
                'opens' => $this->sum($ids, 'opens'),
                'reached' => $this->sum($ids, 'unique_opens'),
                'passes' => $links->whereNotNull('parent_id')->count(),
                'new_askers' => $this->sum($ids, 'askers'),
                'plays' => $this->sum($ids, 'plays'),
                'longest_chain' => $this->deepest($ids),
            ];
        })->sortByDesc('reached')->values()->take(20);
        $rows = MitraAnswer::whereIn('id', $answers->pluck('answer_id'))->get(['id', 'code', 'question', 'question_native', 'question_en', 'lang'])->keyBy('id');
        $answers = $answers->map(fn ($r) => $r + [
            'code' => $rows[$r['answer_id']]->code ?? null,
            'question' => ($rows[$r['answer_id']] ?? null)?->question_native ?: ($rows[$r['answer_id']]->question ?? ''),
            'question_en' => $rows[$r['answer_id']]->question_en ?? null,
        ])->values();

        return [
            'totals' => [
                'links' => $s->count(),
                'opens' => (int) $s->sum('opens'),
                'reached' => (int) $s->sum('unique_opens'),
                'passed_on' => $s->whereNotNull('parent_id')->count(),
                'auto_linked' => $s->where('auto_parent', true)->count(), // chained without the button
                'new_askers' => (int) $s->sum('askers'),
                'plays' => (int) $s->sum('plays'),
                'subscribes' => (int) $s->sum('subscribes'),
                'longest_chain' => (int) $s->max('hops'),
                'sharers' => $s->whereNotNull('member_id')->pluck('member_id')->unique()->count(),
                'visitor_links' => $s->whereNull('member_id')->count(),
            ],
            'by_channel' => $s->countBy('channel')->sortDesc(),
            'by_lang' => $s->countBy('lang')->sortDesc(),
            'weeks' => $weeks,
            'top_sharers' => $sharers,
            'top_answers' => $answers,
        ];
    }

    /** One answer's share tree, root links first (at most $limit links). */
    public function tree(MitraAnswer $answer, int $limit = 500): array
    {
        $links = $this->shares->where('answer_id', $answer->id);
        $names = Member::whereIn('id', $links->pluck('member_id')->filter()->unique())->pluck('name', 'id');
        $count = 0;
        $node = function (MitraShare $x) use (&$node, &$count, $names, $limit) {
            $count++;
            $kids = [];
            foreach ($this->children[$x->id] ?? [] as $c) {
                if ($count >= $limit) {
                    break;
                }
                $kids[] = $node($this->shares[$c]);
            }

            return [
                'id' => $x->id, 'sharer' => $x->sharer_name ?: ($x->member_id ? ($names[$x->member_id] ?? 'A member') : 'Someone'),
                'member_id' => $x->member_id, 'hops' => (int) $x->hops, 'channel' => $x->channel, 'lang' => $x->lang,
                'opens' => (int) $x->opens, 'reached' => (int) $x->unique_opens, 'passes' => (int) $x->passes,
                'new_askers' => (int) $x->askers, 'plays' => (int) $x->plays, 'auto' => (bool) $x->auto_parent,
                'at' => $x->created_at?->toIso8601String(), 'children' => $kids,
            ];
        };
        $roots = [];
        foreach ($links->sortBy('id') as $x) {
            if ($count >= $limit) {
                break;
            }
            if (! $x->parent_id || ! isset($this->shares[$x->parent_id])) {
                $roots[] = $node($x);
            }
        }

        return [
            'answer' => ['id' => $answer->id, 'code' => $answer->code, 'question' => $answer->question_native ?: $answer->question, 'question_en' => $answer->question_en],
            'links' => $links->count(), 'shown' => $count, 'roots' => $roots,
        ];
    }

    /** The card on a member's profile: what they passed on and how far it travelled. */
    public function member(Member $member): array
    {
        $mine = $this->shares->where('member_id', $member->id);
        $below = $this->below($mine->pluck('id')->all());
        $top = $mine->groupBy('answer_id')->map(fn (Collection $l, $a) => ['answer_id' => (int) $a, 'reached' => $this->sum($this->below($l->pluck('id')->all()), 'unique_opens')])
            ->sortByDesc('reached')->take(5)->values();
        $q = MitraAnswer::whereIn('id', $top->pluck('answer_id'))->get(['id', 'code', 'question', 'question_native'])->keyBy('id');

        return [
            'links' => $mine->count(),
            'reached' => $this->sum($below, 'unique_opens'),
            'opens' => $this->sum($below, 'opens'),
            'passed_on_by_others' => count($below) - $mine->count(),
            'new_askers' => $this->sum($below, 'askers'),
            'plays' => $this->sum($below, 'plays'),
            'longest_chain' => $this->deepest($below),
            'last_shared' => $mine->max('created_at')?->toIso8601String(),
            'top' => $top->map(fn ($r) => $r + ['code' => $q[$r['answer_id']]->code ?? null, 'question' => ($q[$r['answer_id']] ?? null)?->question_native ?: ($q[$r['answer_id']]->question ?? '')])->values(),
        ];
    }
}
