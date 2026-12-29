<?php

namespace App\Http\Controllers\Api\Admin\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAnswerAlias;
use App\Models\Mitra\MitraChunk;
use App\Models\Mitra\MitraShare;
use App\Models\Mitra\MitraVideo;
use App\Models\People\Member;
use App\Models\Reports\ActivityLog;
use App\Services\Mitra\Embeddings;
use App\Services\Mitra\Llm\LlmUnavailable;
use App\Services\Mitra\Mitra;
use App\Services\Mitra\Speech;
use App\Services\Mitra\Spend;
use App\Services\Mitra\TopicCheck;
use App\Services\Mitra\WordOfMouth;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin → Dhyana Mitra: what people ask, which answers to approve or hide, which talks are searched. */
class MitraAdminController extends Controller
{
    public function stats()
    {
        $today = Carbon::today();
        $week = Carbon::today()->subDays(6);
        $all = MitraAnswer::query();
        $byDay = MitraAnswer::where('created_at', '>=', Carbon::today()->subDays(13))
            ->get(['created_at', 'found', 'asks'])->groupBy(fn ($a) => $a->created_at->toDateString());
        $days = [];
        for ($d = Carbon::today()->subDays(13); $d->lte($today); $d->addDay()) {
            $rows = $byDay->get($d->toDateString(), collect());
            $days[] = ['day' => $d->toDateString(), 'asked' => (int) $rows->sum('asks'), 'answered' => (int) $rows->where('found', true)->sum('asks')];
        }
        $byLang = MitraAnswer::select('lang', DB::raw('count(*) as n'))->groupBy('lang')->pluck('n', 'lang');
        $byCat = MitraAnswer::where('found', true)->select('category', DB::raw('count(*) as n'))->groupBy('category')->pluck('n', 'category');

        return response()->json([
            'enabled' => Mitra::enabled(),
            'llm' => config('mitra.llm'),
            'model' => config('mitra.model'),
            'speech' => Speech::enabled(),
            'cap' => ['limit' => (int) config('mitra.daily_cap'), 'used_today' => MitraAnswer::where('created_at', '>=', $today)->where('llm_calls', '>', 0)->count()],
            'totals' => [
                'questions' => (int) $all->clone()->sum('asks'),
                'distinct' => $all->clone()->count(),
                'answered' => $all->clone()->where('found', true)->count(),
                'gaps' => $all->clone()->where('found', false)->whereIn('reason', ['not_in_talks', 'unclear'])->count(),
                'approved' => $all->clone()->where('status', 'approved')->count(),
                'waiting_review' => $all->clone()->where('found', true)->where('status', 'new')->count(),
                'checked' => $all->clone()->where('status', 'checked')->count(),
                'improved' => $all->clone()->where('check_verdict', 'improved')->count(),
                'flagged' => $all->clone()->where('check_verdict', 'partial')->where('status', 'new')->count(),
                'hidden_by_checker' => $all->clone()->where('check_verdict', 'wrong')->count(),
                'reported' => $all->clone()->whereHas('reports', fn ($r) => $r->whereNull('resolved_at'))->count(),
                'today' => (int) MitraAnswer::where('updated_at', '>=', $today)->sum('asks'),
                'this_week' => (int) MitraAnswer::where('updated_at', '>=', $week)->sum('asks'),
                'up' => (int) $all->clone()->sum('up'),
                'down' => (int) $all->clone()->sum('down'),
                'shares' => MitraShare::count(),
                'share_opens' => (int) MitraShare::sum('opens'),
                'longest_chain' => (int) MitraShare::max('hops'),
                'tokens_in' => (int) $all->clone()->sum('tokens_in'),
                'tokens_out' => (int) $all->clone()->sum('tokens_out'),
                'tickets' => $all->clone()->whereNotNull('ticket_id')->count(),
                // Questions answered by reusing an earlier answer asked in other words (no new answer written).
                'reused' => (int) MitraAnswerAlias::whereNull('rejected_at')->sum('asks'),
            ],
            'spend' => Spend::summary(),
            'topic_check' => TopicCheck::last(),
            'days' => $days,
            'by_lang' => $byLang,
            'by_category' => $byCat,
            'library' => [
                'videos' => MitraVideo::count(),
                'included' => MitraVideo::where('included', true)->count(),
                'passages' => MitraChunk::count(),
                'qa_rows' => MitraChunk::where('source', 'qa')->count(),
                'meaning_search' => Embeddings::status(),
                'qr_opens' => (int) Cache::get('mitra.qr_opens', 0), // opened by scanning the "Scan to ask" QR
            ],
            'top' => MitraAnswer::where('found', true)->where('status', '!=', 'hidden')->orderByDesc('asks')->limit(8)->get()->map(fn ($a) => $this->row($a))->values(),
            'gaps_recent' => MitraAnswer::where('found', false)->whereIn('reason', ['not_in_talks', 'unclear'])->where('status', '!=', 'hidden')->orderByDesc('id')->limit(12)->get()->map(fn ($a) => $this->row($a))->values(),
        ]);
    }

    public function answers(Request $request)
    {
        $q = MitraAnswer::query()->orderByDesc('id');
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }
        if ($request->query('found') === '1') {
            $q->where('found', true);
        } elseif ($request->query('found') === '0') {
            $q->where('found', false);
        }
        if ($request->filled('lang')) {
            $q->where('lang', $request->query('lang'));
        }
        if ($request->query('check') === 'reported') {
            $q->whereHas('reports', fn ($r) => $r->whereNull('resolved_at')); // 👎 "What's wrong?" not yet looked at
        } elseif ($request->query('check') === 'flagged') {
            $q->where('check_verdict', 'partial')->where('status', 'new'); // the checker could not fix it: a person should look
        } elseif ($request->query('check') === 'hidden') {
            $q->where('check_verdict', 'wrong');
        }
        if ($request->filled('q')) {
            $s = '%'.str_replace(['%', '_'], '', (string) $request->query('q')).'%';
            $q->where(fn ($w) => $w->where('question', 'like', $s)->orWhere('question_en', 'like', $s)->orWhere('summary_en', 'like', $s));
        }
        $page = $q->paginate(25);

        return response()->json(['data' => collect($page->items())->map(fn ($a) => $this->row($a, true))->values(), 'total' => $page->total(), 'per_page' => $page->perPage(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]);
    }

    public function update(Request $request, MitraAnswer $answer)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(MitraAnswer::STATUSES)],
            'summary_native' => ['nullable', 'string', 'max:2000'],
            'summary_latin' => ['nullable', 'string', 'max:2000'],
            'summary_en' => ['nullable', 'string', 'max:2000'],
            'question_native' => ['nullable', 'string', 'max:300'],
            'category' => ['nullable', Rule::in(MitraAnswer::CATEGORIES)],
            'clip_start' => ['nullable', 'integer', 'min:0'],
            'clip_end' => ['nullable', 'integer', 'min:0'],
        ]);
        foreach (['summary_native', 'summary_latin', 'summary_en', 'question_native', 'category', 'clip_start', 'clip_end'] as $k) {
            if (array_key_exists($k, $data) && $data[$k] !== null) {
                $answer->{$k} = $data[$k];
            }
        }
        if (isset($data['clip_end'], $data['clip_start']) || $answer->isDirty(['clip_start', 'clip_end'])) {
            if ($answer->clip_end !== null && $answer->clip_start !== null && $answer->clip_end <= $answer->clip_start) {
                return response()->json(['message' => 'The clip must end after it starts.'], 422);
            }
        }
        if (! empty($data['status'])) {
            $answer->status = $data['status'];
            $answer->reviewed_by = auth('sanctum')->id();
            $answer->reviewed_at = Carbon::now();
        } elseif ($answer->isDirty()) {
            $answer->reviewed_by = auth('sanctum')->id();
            $answer->reviewed_at = Carbon::now();
        }
        $answer->save();
        // The team has looked at it (approved, hid or corrected it): its open 👎 reports are resolved.
        $answer->reports()->whereNull('resolved_at')->update(['resolved_at' => now()]);
        ActivityLog::create(['user_id' => auth('sanctum')->id(), 'action' => 'reviewed dhyana mitra answer', 'target_type' => 'MitraAnswer', 'target_id' => $answer->id, 'meta' => ['status' => $answer->status], 'ip_address' => request()->ip()]);

        return response()->json($this->row($answer->refresh(), true));
    }

    /** "Test the model": one short understand call, with the real error shown to admins when it fails. */
    public function test()
    {
        if (! Mitra::enabled()) {
            return response()->json(['ok' => false, 'error' => 'Not switched on: ANTHROPIC_API_KEY is missing on the server (or MITRA_ENABLED=false).']);
        }
        $t0 = microtime(true);
        try {
            $u = Mitra::llm()->understand('ధ్యానంలో నిద్ర ఎందుకు వస్తుంది?', null);
        } catch (LlmUnavailable $e) {
            $prev = $e->getPrevious();
            $detail = Mitra::whyUnavailable($e).' · '.($prev ? get_class($prev).': '.$prev->getMessage() : $e->getMessage());

            return response()->json(['ok' => false, 'error' => mb_substr(preg_replace('/sk-ant-[\w-]+/', 'sk-ant-…', $detail) ?? $detail, 0, 1200), 'ms' => (int) ((microtime(true) - $t0) * 1000)]);
        }

        return response()->json(['ok' => true, 'ms' => (int) ((microtime(true) - $t0) * 1000), 'model' => $u['usage']['model'], 'lang' => $u['lang'], 'script' => $u['script'], 'intent' => $u['intent'], 'question_en' => $u['question_en'], 'keywords' => $u['keywords'], 'tokens' => ['in' => $u['usage']['in'], 'out' => $u['usage']['out']]]);
    }

    public function videos()
    {
        $counts = MitraChunk::select('video_id', DB::raw('count(*) as n'))->groupBy('video_id')->pluck('n', 'video_id');

        return response()->json(MitraVideo::orderByDesc('included')->orderBy('type')->orderBy('title')->get()->map(fn (MitraVideo $v) => [
            'id' => $v->id, 'code' => $v->code, 'title' => $v->title, 'url' => $v->url, 'language' => $v->language, 'type' => $v->type, 'speaker' => $v->speaker,
            'included' => $v->included, 'duration_min' => (int) round($v->duration_s / 60), 'passages' => (int) ($counts[$v->id] ?? 0), 'notes' => $v->notes,
        ])->values());
    }

    public function updateVideo(Request $request, MitraVideo $video)
    {
        $data = $request->validate([
            'included' => ['nullable', 'boolean'],
            'type' => ['nullable', Rule::in(MitraVideo::TYPES)],
            'speaker' => ['nullable', Rule::in(MitraVideo::SPEAKERS)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $was = $video->mainSpeaker();
        $video->fill(array_filter($data, fn ($v) => $v !== null))->save();
        if ($was !== $video->mainSpeaker()) {
            // The team corrected who speaks: the video's own passages follow at once.
            MitraChunk::where('video_id', $video->id)->where('speaker', $was)->update(['speaker' => $video->mainSpeaker()]);
        }
        ActivityLog::create(['user_id' => auth('sanctum')->id(), 'action' => 'changed dhyana mitra talk', 'target_type' => 'MitraVideo', 'target_id' => $video->id, 'meta' => ['included' => $video->included, 'type' => $video->type], 'ip_address' => request()->ip()]);

        return response()->json(['ok' => true, 'included' => $video->included, 'type' => $video->type, 'speaker' => $video->speaker]);
    }

    /** A wording wrongly matched to this answer: unlink it, and the next person asking it gets a fresh answer. */
    public function unlinkAlias(MitraAnswerAlias $alias)
    {
        ActivityLog::create(['user_id' => auth('sanctum')->id(), 'action' => 'unlinked dhyana mitra question', 'target_type' => 'MitraAnswer', 'target_id' => $alias->answer_id, 'meta' => ['question' => $alias->question], 'ip_address' => request()->ip()]);
        $alias->update(['rejected_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Word of mouth: totals, top sharers, most-shared answers, channels, languages, weeks. */
    public function sharing()
    {
        return response()->json((new WordOfMouth)->overview());
    }

    /** One answer's pass-it-on tree. */
    public function sharingTree(MitraAnswer $answer)
    {
        return response()->json((new WordOfMouth)->tree($answer));
    }

    public function memberShares(Member $member)
    {
        return response()->json((new WordOfMouth)->member($member));
    }

    private function row(MitraAnswer $a, bool $full = false): array
    {
        $row = [
            'id' => $a->id, 'code' => $a->code, 'question' => $a->question, 'question_native' => $a->question_native, 'question_en' => $a->question_en,
            'lang' => $a->lang, 'script' => $a->script, 'found' => $a->found, 'reason' => $a->reason, 'category' => $a->category, 'confidence' => $a->confidence,
            'flags' => $a->flags ?? [], 'status' => $a->status, 'asks' => $a->asks, 'up' => $a->up, 'down' => $a->down, 'shares' => $a->shares()->count(),
            'clip' => $a->clip_video ? ['video' => $a->clip_video, 'start' => $a->clip_start, 'end' => $a->clip_end, 'title' => $a->clip_title, 'url' => "https://www.youtube.com/watch?v={$a->clip_video}&t={$a->clip_start}s"] : null,
            'summary_en' => $a->summary_en, 'ticket' => $a->ticket_id ? $a->ticket?->ref : null, 'created_at' => $a->created_at?->toIso8601String(),
            'reports' => $a->reports()->orderByDesc('id')->limit(20)->get()->map(fn ($r) => ['id' => $r->id, 'reason' => $r->reason, 'note' => $r->note, 'lang' => $r->lang, 'open' => $r->resolved_at === null, 'at' => $r->created_at?->toIso8601String()])->values(),
            'check' => $a->checked_at ? ['verdict' => $a->check_verdict, 'note' => $a->check_note, 'at' => $a->checked_at->toIso8601String()] : null,
            'aliases' => $a->aliases()->whereNull('rejected_at')->orderByDesc('asks')->limit(20)->get()->map(fn (MitraAnswerAlias $x) => ['id' => $x->id, 'question' => $x->question, 'asks' => $x->asks, 'similarity' => $x->similarity])->values(),
        ];
        if ($full) {
            $row += ['summary_native' => $a->summary_native, 'summary_latin' => $a->summary_latin, 'captions' => $a->captions ?? [], 'model' => $a->model, 'tokens_in' => $a->tokens_in, 'tokens_out' => $a->tokens_out, 'llm_calls' => $a->llm_calls, 'reviewed_at' => $a->reviewed_at?->toIso8601String()];
        }

        return $row;
    }
}
