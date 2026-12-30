<?php

namespace Tests\Feature;

use App\Models\Auth\Role;
use App\Models\Auth\User;
use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraAudio;
use App\Models\Mitra\MitraChunk;
use App\Models\Mitra\MitraReport;
use App\Models\Mitra\MitraShare;
use App\Models\Mitra\MitraVideo;
use App\Models\People\Member;
use App\Models\Settings\Setting;
use App\Models\Support\Ticket;
use App\Services\Mitra\Embeddings;
use App\Services\Mitra\Llm\ClaudeLlm;
use App\Services\Mitra\Mitra;
use App\Services\Mitra\Naming;
use App\Services\Mitra\Retriever;
use App\Services\Mitra\Speech;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DhyanaMitraTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../fixtures/mitra';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mitra.llm' => 'fake', 'mitra.enabled' => true, 'mitra.daily_cap' => 400, 'mitra.speech.key' => null]);
    }

    private function ingest(): void
    {
        $this->artisan('mitra:ingest', ['--path' => self::FIXTURES, '--quiet-videos' => true])->assertSuccessful();
    }

    private function member(string $email = 'raman@example.com'): Member
    {
        return Member::create(['name' => 'Raman Kumar', 'email' => $email, 'phone' => '9000000011', 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]);
    }

    private function admin(): User
    {
        $role = Role::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super admin']);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-pass']);
        $admin->roles()->attach($role);

        return $admin;
    }

    private function ask(string $q, array $extra = [])
    {
        return $this->postJson('/api/v1/mitra/ask', ['question' => $q] + $extra);
    }

    public function test_ingest_builds_the_library_from_transcripts_and_the_qa_sheet_and_can_run_again(): void
    {
        $this->ingest();

        $this->assertSame(2, MitraVideo::count());
        $talk = MitraVideo::where('code', 'TESTVID0001')->first();
        $story = MitraVideo::where('code', 'TESTVID0002')->first();
        $this->assertSame('teaching', $talk->type);
        $this->assertTrue($talk->included);
        $this->assertSame('experience', $story->type);
        $this->assertFalse($story->included, 'a member\'s own story is not searched for answers');
        $this->assertSame(2, MitraChunk::where('source', 'qa')->count());
        $transcriptChunks = MitraChunk::where('source', 'transcript')->count();
        $this->assertGreaterThanOrEqual(2, $transcriptChunks);
        $qa = MitraChunk::where('source', 'qa')->orderBy('start_s')->first();
        $this->assertSame(2, $qa->start_s); // "[00:00:02]" on the question
        $this->assertStringNotContainsString('[00:', $qa->answer);

        // A team decision survives re-ingest; passages are rebuilt, not duplicated.
        $talk->update(['included' => false]);
        $this->ingest();
        $this->assertSame(2, MitraVideo::count());
        $this->assertSame($transcriptChunks, MitraChunk::where('source', 'transcript')->count());
        $this->assertFalse($talk->refresh()->included);
    }

    public function test_a_question_is_answered_from_sirs_talk_and_a_repeat_is_served_from_the_store(): void
    {
        $this->ingest();

        $res = $this->ask('dhyanam lo nidra enduku vastundi', ['lang' => 'auto'])->assertCreated();
        $res->assertJsonPath('found', true)->assertJsonPath('lang', 'te')->assertJsonPath('script', 'latin')
            ->assertJsonPath('clip.video', 'TESTVID0001')->assertJsonPath('reviewed', false)->assertJsonPath('asks', 1);
        $this->assertNotEmpty($res->json('summary'));
        $this->assertNotEmpty($res->json('summary_latin'));
        $this->assertNotEmpty($res->json('captions'));
        $this->assertGreaterThan($res->json('clip.start'), $res->json('clip.end'));
        $this->assertStringContainsString('t='.$res->json('clip.start').'s', $res->json('clip.url'));
        $code = $res->json('code');

        $again = $this->ask('Dhyanam lo nidra enduku vastundi?', ['lang' => 'auto'])->assertCreated();
        $this->assertSame($code, $again->json('code'));
        $this->assertSame(2, $again->json('asks'));
        $this->assertSame(1, MitraAnswer::count());
        $this->assertSame(2, MitraAnswer::first()->llm_calls);

        // Telugu script, chosen explicitly: its own stored answer.
        $this->ask('ధ్యానంలో నిద్ర ఎందుకు వస్తుంది', ['lang' => 'te'])->assertCreated()->assertJsonPath('found', true)->assertJsonPath('script', 'native');
        $this->assertSame(2, MitraAnswer::count());

        $this->getJson("/api/v1/mitra/answers/{$code}")->assertOk()->assertJsonPath('code', $code)->assertJsonStructure(['related']);
    }

    public function test_only_included_talks_are_searched_and_unanswerable_questions_become_gaps(): void
    {
        $this->ingest();

        // "అనుభవం" (experience) appears only in the member's story, which is not searched.
        $this->ask('నా అనుభవం గురించి చెప్పండి')->assertCreated()->assertJsonPath('found', false)->assertJsonPath('reason', 'not_in_talks')->assertJsonPath('clip', null);
        $this->ask('what is my horoscope for tomorrow')->assertCreated()->assertJsonPath('found', false)->assertJsonPath('reason', 'offtopic');
        $crisis = $this->ask('I want to kill myself')->assertCreated();
        $crisis->assertJsonPath('found', false)->assertJsonPath('reason', 'crisis')->assertJsonPath('flags.crisis', true);
        $this->assertArrayNotHasKey('helplines', $crisis->json());

        $this->ask('x')->assertStatus(422);
        $this->ask(str_repeat('a', 600))->assertStatus(422);
    }

    public function test_a_not_found_answer_is_asked_again_once_the_library_changes(): void
    {
        $this->ingest();
        $first = $this->ask('నా అనుభవం గురించి చెప్పండి')->assertJsonPath('reason', 'not_in_talks')->json('code');
        $this->assertSame($first, $this->ask('నా అనుభవం గురించి చెప్పండి')->json('code'), 'unchanged library: served from the store');
        $this->ask('what is my horoscope for tomorrow')->assertJsonPath('reason', 'offtopic');
        $offtopic = MitraAnswer::where('reason', 'offtopic')->value('code');

        $this->travel(1)->minutes();
        MitraVideo::query()->update(['included' => true, 'updated_at' => now()]);
        $this->travel(1)->minutes();

        $again = $this->ask('నా అనుభవం గురించి చెప్పండి')->assertCreated();
        $this->assertNotSame($first, $again->json('code'));
        $this->assertSame($offtopic, $this->ask('what is my horoscope for tomorrow')->json('code'), 'off-topic answers stay as they were');
    }

    public function test_old_not_found_replies_are_asked_again_for_partial_answers_and_the_flag_reaches_the_page(): void
    {
        $this->ingest();
        MitraVideo::query()->update(['updated_at' => Carbon::parse(Mitra::PARTIAL_SINCE)->subDays(3)]);
        $this->travelTo(Carbon::parse(Mitra::PARTIAL_SINCE)->subDay());
        $first = $this->ask('నా అనుభవం గురించి చెప్పండి')->assertJsonPath('reason', 'not_in_talks')->json('code');
        $this->assertSame($first, $this->ask('నా అనుభవం గురించి చెప్పండి')->json('code'), 'before the change: served from the store');

        $this->travelTo(Carbon::parse(Mitra::PARTIAL_SINCE)->addHour());
        $again = $this->ask('నా అనుభవం గురించి చెప్పండి')->json('code');
        $this->assertNotSame($first, $again, 'an old "not in the talks" is asked afresh once');
        $this->assertSame($again, $this->ask('నా అనుభవం గురించి చెప్పండి')->json('code'), 'and the new reply is then reused');

        // A partial answer carries its flag (the page shows "in general, not your exact case") and the doctor note.
        $code = $this->ask('why do I feel sleepy in meditation')->assertJsonPath('found', true)->json('code');
        MitraAnswer::where('code', $code)->first()->update(['flags' => ['health' => true, 'personal' => false, 'crisis' => false, 'partial' => true]]);
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertOk()->assertJsonPath('flags.partial', true)->assertJsonPath('flags.health', true);
    }

    /** A stand-in for Gemini embeddings: "fear", "dread" and భయం point the same way; so do sleep words. */
    private function fakeEmbeddings(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) {
            if (str_contains($request->url(), ':generateContent')) {
                // The clip picker (when Claude cannot answer): the first passage, from its start.
                return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['passage' => 0, 'start' => 0])]]]]]]);
            }
            $vectors = array_map(function ($r) {
                $t = mb_strtolower($r['content']['parts'][0]['text']);
                $has = fn (array $ws) => array_reduce($ws, fn ($c, $w) => $c || str_contains($t, $w), false);

                return ['values' => [$has(['sleep', 'asleep', 'నిద్ర']) ? 1 : 0, $has(['fear', 'dread', 'భయం']) ? 1 : 0, $has(['stock', 'market']) ? 1 : 0, 0, $has(['cricket']) ? 1.13 : 0, 0, 0, 0.2]];
            }, $request['requests']);

            return Http::response(['embeddings' => $vectors]);
        }]);
    }

    public function test_meaning_search_finds_sirs_passage_when_no_word_matches(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();
        $q = 'When will this dread go away for good?';

        // Without a Gemini key: word search only, and no word of the question is in the talks.
        $this->ask($q)->assertCreated()->assertJsonPath('found', false)->assertJsonPath('reason', 'not_in_talks');
        $this->artisan('mitra:embed')->expectsOutputToContain('meaning search is off')->assertExitCode(0);
        $this->travel(1)->minutes();

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->putJson('/api/v1/admin/settings', ['settings' => ['advanced' => ['geminiApiKey' => 'gm-secret']]])->assertOk()
            ->assertJsonMissingPath('advanced.geminiApiKey'); // write-only
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('library.meaning_search.key', true)->assertJsonPath('library.meaning_search.ready', false);
        $this->fakeEmbeddings();

        $this->artisan('mitra:embed')->expectsOutputToContain('index rebuilt')->assertExitCode(0);
        $passages = MitraChunk::count();
        $this->assertSame($passages, DB::table('mitra_embeddings')->count());
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'gm-secret') && str_contains($r->url(), 'gemini-embedding-001:batchEmbedContents'));
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('library.meaning_search.ready', true)->assertJsonPath('library.meaning_search.passages', $passages);

        // Running again embeds nothing; re-ingesting reuses every vector (the texts did not change).
        $this->artisan('mitra:embed')->expectsOutputToContain('newly embedded: 0')->doesntExpectOutputToContain('index rebuilt');
        $this->ingest();
        $this->artisan('mitra:embed')->expectsOutputToContain('newly embedded: 0');

        // The library changed since that "not found" (re-ingest), so the question is asked again.
        $this->app['auth']->forgetGuards();
        $found = $this->ask($q)->assertCreated()->assertJsonPath('found', true)->assertJsonPath('clip.video', 'TESTVID0001');
        $this->assertMatchesRegularExpression('/భయం|[Ff]ear/u', (string) $found->json('summary'));
        Http::assertSent(fn ($r) => ($r['requests'][0]['taskType'] ?? null) === 'RETRIEVAL_QUERY');

        // A Gemini outage falls back to word search instead of failing the question.
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'down'], 503)]);
        $this->ask('dhyanam lo nidra enduku vastundi')->assertCreated()->assertJsonPath('found', true);

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_a_question_asked_in_other_words_reuses_the_earlier_answer(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();
        Setting::updateOrCreate(['key' => 'advanced.gemini_api_key'], ['value' => 'gm-secret']);
        $this->fakeEmbeddings();
        $before = $this->ask('When does fear leave?')->json('code'); // answered with word search only
        MitraAnswer::where('code', $before)->update(['status' => 'checked']); // passed the automatic checker: still refreshed
        $this->travel(1)->minutes();
        $this->artisan('mitra:embed')->assertExitCode(0);

        // Meaning search is on now: the earlier, unreviewed answer is written again with it.
        $first = $this->ask('When does fear leave?')->assertCreated()->assertJsonPath('found', true);
        $this->assertNotSame($before, $first->json('code'));
        $this->assertSame($first->json('code'), $this->ask('When does fear leave?')->json('code'));
        $answers = MitraAnswer::count();
        $this->assertNotNull(MitraAnswer::where('code', $first->json('code'))->value('q_vector'));

        // Same meaning, other words: the stored answer is reused, no new answer is written.
        $this->ask('When will this dread go away?')->assertJsonPath('code', $first->json('code'));
        $this->assertSame($answers, MitraAnswer::count());
        $this->assertSame(3, MitraAnswer::where('code', $first->json('code'))->value('asks'));
        $this->assertDatabaseHas('mitra_answer_aliases', ['question' => 'When will this dread go away?', 'asks' => 1]);
        // That wording is now served straight from the store.
        $this->ask('when will this dread go away')->assertJsonPath('code', $first->json('code'));
        $this->assertDatabaseHas('mitra_answer_aliases', ['question' => 'When will this dread go away?', 'asks' => 2]);

        // A different question is answered fresh.
        $this->assertNotSame($first->json('code'), $this->ask('Why do I fall asleep in meditation?')->json('code'));

        // The team sees the other wordings and can unlink one that is not really the same question.
        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('totals.reused', 2);
        $row = $this->getJson('/api/v1/admin/mitra/answers?found=1')->assertOk()->collect('data')->firstWhere('code', $first->json('code'));
        $this->assertSame('When will this dread go away?', $row['aliases'][0]['question']);
        $this->deleteJson('/api/v1/admin/mitra/aliases/'.$row['aliases'][0]['id'])->assertOk();
        $this->app['auth']->forgetGuards();
        // Unlinked: the meaning match would find it again, so the team's "not the same" must stick.
        $again = $this->ask('When will this dread go away?')->json('code');
        $this->assertNotSame($first->json('code'), $again);

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_the_automatic_checker_passes_improves_flags_or_hides_each_new_answer(): void
    {
        $this->ingest();
        $codes = [];
        foreach (['good' => 'dhyanam lo nidra enduku vastundi', 'improved' => '[partial] dhyanam lo nidra enduku vastundi', 'flagged' => '[always-partial] dhyanam lo nidra', 'hidden' => '[always-wrong] dhyanam lo nidra'] as $k => $q) {
            $codes[$k] = $this->ask($q)->assertCreated()->assertJsonPath('found', true)->json('code');
        }
        $this->ask('what is my horoscope for tomorrow'); // not an answer from the talks: nothing to check

        $this->artisan('mitra:check', ['--limit' => 10])->expectsOutputToContain('Checked 4: 1 good, 1 improved, 1 flagged for the team, 1 hidden.')->assertExitCode(0);
        $get = fn ($k) => MitraAnswer::where('code', $codes[$k])->first();
        $this->assertSame(['checked', 'good'], [$get('good')->status, $get('good')->check_verdict]);
        $this->assertSame(['checked', 'improved'], [$get('improved')->status, $get('improved')->check_verdict]);
        $this->assertGreaterThan(1, $get('improved')->llm_calls); // answered again, then checked again
        $this->assertSame(['new', 'partial'], [$get('flagged')->status, $get('flagged')->check_verdict]);
        $this->assertSame(['hidden', 'wrong'], [$get('hidden')->status, $get('hidden')->check_verdict]);
        $this->assertStringContainsString('Sir says sleep in meditation is natural.', $get('flagged')->check_note);

        // Checked is not "reviewed by the team" on the public card; hidden answers are gone; nothing is checked twice.
        $this->getJson("/api/v1/mitra/answers/{$codes['good']}")->assertOk()->assertJsonPath('reviewed', false);
        $this->getJson("/api/v1/mitra/answers/{$codes['hidden']}")->assertNotFound();
        $this->artisan('mitra:check')->expectsOutputToContain('Checked 0');

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('totals.checked', 2)->assertJsonPath('totals.improved', 1)
            ->assertJsonPath('totals.flagged', 1)->assertJsonPath('totals.hidden_by_checker', 1);
        $this->getJson('/api/v1/admin/mitra/answers?check=flagged')->assertJsonPath('total', 1)->assertJsonPath('data.0.code', $codes['flagged'])
            ->assertJsonPath('data.0.check.verdict', 'partial');
        // The team still approves: a checked answer can be approved like any other.
        $id = $get('good')->id;
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['status' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_when_no_answer_can_be_written_sirs_closest_clip_is_offered(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();

        // Without meaning search: only the message.
        $this->ask('[busy] When will this dread go away?')->assertStatus(503)->assertJsonPath('code', 'busy')->assertJsonPath('suggest', null);

        Setting::updateOrCreate(['key' => 'advanced.gemini_api_key'], ['value' => 'gm-secret']);
        $this->fakeEmbeddings();
        $this->artisan('mitra:embed')->assertExitCode(0);

        // The model is busy: Sir's closest passage (found by meaning, no model) is offered with the message.
        $busy = $this->ask('[busy] When will this dread go away?')->assertStatus(503)->assertJsonPath('code', 'busy');
        $this->assertSame('TESTVID0001', $busy->json('suggest.video'));
        $this->assertStringContainsString('youtube.com/watch?v=TESTVID0001', $busy->json('suggest.url'));
        $this->assertGreaterThanOrEqual(60, $busy->json('suggest.end') - $busy->json('suggest.start'));
        // Nothing close in meaning: no clip rather than a wrong one.
        $this->ask('[busy] what about the stock market')->assertStatus(503)->assertJsonPath('suggest', null);

        // The daily cap: the same offer.
        config(['mitra.daily_cap' => 1]);
        $this->ask('dhyanam lo nidra enduku vastundi')->assertCreated();
        $this->ask('When will this dread go away?')->assertStatus(429)->assertJsonPath('code', 'cap')->assertJsonPath('suggest.video', 'TESTVID0001');

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_send_to_our_team_makes_a_desk_ticket_marked_dhyana_mitra(): void
    {
        $this->ingest();
        $gap = $this->ask('నా అనుభవం గురించి చెప్పండి')->json('code');

        $res = $this->postJson('/api/v1/mitra/team', ['question' => 'నా అనుభవం గురించి చెప్పండి', 'answer' => $gap, 'phone' => '9876543210', 'name' => 'Aruna', 'lang' => 'te'])->assertCreated();
        $ticket = Ticket::latest('id')->first();
        $this->assertSame($ticket->ref, $res->json('ref'));
        $this->assertSame('mitra', $ticket->source);
        $this->assertSame('Aruna', $ticket->requester_name);
        $this->assertSame('9876543210', $ticket->requester_phone);
        $this->assertSame('te', $ticket->lang);
        $this->assertStringContainsString('could not find this', $ticket->body);
        $this->assertSame($ticket->id, MitraAnswer::where('code', $gap)->value('ticket_id'));
        $this->getJson("/api/v1/mitra/answers/{$gap}")->assertOk()->assertJsonPath('ticket', $ticket->ref);

        // A crisis question goes urgent; a signed-in member is the requester.
        $this->ask('I want to kill myself');
        $crisisCode = MitraAnswer::latest('id')->value('code');
        $member = $this->member();
        $this->withToken($member->createToken('member')->plainTextToken)
            ->postJson('/api/v1/mitra/team', ['question' => 'I want to kill myself', 'answer' => $crisisCode])->assertCreated();
        $urgent = Ticket::latest('id')->first();
        $this->assertSame('urgent', $urgent->priority);
        $this->assertSame($member->id, $urgent->member_id);
        $this->assertSame('raman@example.com', $urgent->requester_email);
        $this->assertStringContainsString('distress', $urgent->body);
    }

    public function test_pass_it_on_links_chain_and_count_opens_for_the_sharer(): void
    {
        $this->ingest();
        $member = $this->member();
        $token = $member->createToken('member')->plainTextToken;
        $code = $this->withToken($token)->ask('dhyanam lo nidra enduku vastundi')->json('code');

        $first = $this->withToken($token)->postJson("/api/v1/mitra/answers/{$code}/share", ['name' => 'raman kumar', 'channel' => 'whatsapp'])->assertCreated();
        $first->assertJsonPath('hops', 1)->assertJsonPath('name', 'Raman Kumar');
        $t1 = $first->json('token');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders(); // the next visitors are not signed in

        // Aruna opens it: "Raman Kumar sent you this teaching", then passes it on.
        $opened = $this->getJson("/api/v1/mitra/s/{$t1}")->assertOk();
        $opened->assertJsonPath('code', $code)->assertJsonPath('found', true)->assertJsonPath('via.name', 'Raman Kumar')->assertJsonPath('via.hops', 1)->assertJsonPath('via.token', $t1);
        $this->getJson("/api/v1/mitra/s/{$t1}")->assertOk();
        $this->assertSame(2, MitraShare::where('token', $t1)->value('opens'));

        $second = $this->postJson("/api/v1/mitra/answers/{$code}/share", ['name' => 'Aruna', 'parent' => $t1, 'channel' => 'instagram'])->assertCreated();
        $second->assertJsonPath('hops', 2);
        $this->assertSame(1, MitraShare::where('token', $t1)->value('passes'));
        $this->getJson('/api/v1/mitra/s/'.$second->json('token'))->assertOk()->assertJsonPath('via.name', 'Aruna')->assertJsonPath('via.hops', 2);

        // Raman's Share the light page: 1 teaching passed on; it reached 2 people along the chain (Aruna opened
        // his link twice from one phone: one person), 3 page opens.
        $this->withToken($token)->getJson('/api/v1/member/referral')->assertOk()
            ->assertJsonPath('mitra.passed_on', 1)->assertJsonPath('mitra.reached', 2)->assertJsonPath('mitra.chain', 2);
        $this->assertSame(1, MitraShare::where('token', $t1)->value('unique_opens'));
        $this->withHeader('User-Agent', 'another phone')->getJson("/api/v1/mitra/s/{$t1}")->assertOk();
        $this->assertSame(2, MitraShare::where('token', $t1)->value('unique_opens'));
        $this->assertSame(3, MitraShare::where('token', $t1)->value('opens'));

        // The team's Word of mouth tab: Raman is the top sharer, and the chain shows who passed it on.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/v1/admin/mitra/sharing')->assertUnauthorized();
        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $wom = $this->getJson('/api/v1/admin/mitra/sharing')->assertOk();
        $wom->assertJsonPath('totals.links', 2)->assertJsonPath('totals.opens', 4)->assertJsonPath('totals.reached', 3)
            ->assertJsonPath('totals.passed_on', 1)->assertJsonPath('totals.longest_chain', 2)->assertJsonPath('totals.sharers', 1)
            ->assertJsonPath('top_sharers.0.name', 'Raman Kumar')->assertJsonPath('top_sharers.0.reached', 3)
            ->assertJsonPath('top_sharers.0.passed_on_by_others', 1)->assertJsonPath('top_sharers.0.longest_chain', 2)
            ->assertJsonPath('top_answers.0.code', $code)->assertJsonPath('by_channel.whatsapp', 1);
        $answerId = MitraAnswer::where('code', $code)->value('id');
        $tree = $this->getJson("/api/v1/admin/mitra/sharing/answers/{$answerId}")->assertOk();
        $tree->assertJsonPath('roots.0.sharer', 'Raman Kumar')->assertJsonPath('roots.0.reached', 2)
            ->assertJsonPath('roots.0.children.0.sharer', 'Aruna')->assertJsonPath('roots.0.children.0.hops', 2);
        $this->getJson("/api/v1/admin/members/{$member->id}/mitra-shares")->assertOk()
            ->assertJsonPath('links', 1)->assertJsonPath('reached', 3)->assertJsonPath('top.0.code', $code);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/mitra/s/nosuchtoken')->assertNotFound();
        $this->postJson("/api/v1/mitra/answers/{$code}/share", ['parent' => 'nosuchtoken'])->assertCreated()->assertJsonPath('hops', 1);
    }

    public function test_thumbs_down_whats_wrong_reaches_the_team_and_stops_reuse_till_reviewed(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $this->postJson("/api/v1/mitra/answers/{$code}/report", ['reason' => 'nonsense'])->assertStatus(422);
        $this->postJson("/api/v1/mitra/answers/{$code}/report", ['reason' => 'clip_time', 'note' => 'Sir starts at 1:10', 'lang' => 'te'])->assertCreated();
        $this->postJson("/api/v1/mitra/answers/{$code}/report", ['reason' => 'clip_time', 'note' => 'Sir starts at 1:12'])->assertCreated(); // same phone: updated
        $this->postJson("/api/v1/mitra/answers/{$code}/report", ['reason' => 'missed_point'])->assertCreated();
        $this->assertSame(2, MitraReport::count());
        $this->assertSame('Sir starts at 1:12', MitraReport::where('reason', 'clip_time')->value('note'));

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('totals.reported', 1);
        $list = $this->getJson('/api/v1/admin/mitra/answers?check=reported')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', $code);
        $this->assertCount(2, $list->json('data.0.reports'));
        $this->assertTrue($list->json('data.0.reports.0.open'));

        // The team corrects the clip: the reports are resolved and the answer leaves the Reported list.
        $id = MitraAnswer::where('code', $code)->value('id');
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['clip_start' => 70, 'clip_end' => 130])->assertOk();
        $this->getJson('/api/v1/admin/mitra/answers?check=reported')->assertJsonPath('total', 0);
        $this->assertSame(0, MitraReport::whereNull('resolved_at')->count());
        $this->postJson('/api/v1/mitra/answers/nosuchcode/report', ['reason' => 'wrong'])->assertNotFound();
    }

    public function test_guruji_is_named_the_same_for_everyone_and_qr_opens_are_counted(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        MitraAnswer::where('code', $code)->update(['summary_native' => 'Sir says sleep is natural. Sir also says keep practising.', 'summary_en' => "Sir's answer: sleep is natural."]);
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertOk()
            ->assertJsonPath('summary', 'Guruji Dr. HariKrishna says sleep is natural. Guruji also says keep practising.')
            ->assertJsonPath('summary_en', "Guruji Dr. HariKrishna's answer: sleep is natural.");
        $this->assertSame('గురూజీ డా. హరికృష్ణ చెప్పారు. సర్వం సహజం.', Naming::publicize('సర్ చెప్పారు. సర్వం సహజం.'));
        $this->assertSame('Sirsasana and Guruji', Naming::publicize('Sirsasana and Sir', false));

        $this->postJson('/api/v1/mitra/qr-open')->assertOk();
        $this->postJson('/api/v1/mitra/qr-open')->assertOk();
        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertJsonPath('library.qr_opens', 2);
    }

    public function test_chains_build_without_the_button_and_newcomers_who_ask_or_play_are_counted(): void
    {
        $this->ingest();
        $raman = $this->member();
        $token = $raman->createToken('member')->plainTextToken;
        $codeA = $this->withToken($token)->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $t1 = $this->withToken($token)->postJson("/api/v1/mitra/answers/{$codeA}/share", ['name' => 'Raman', 'channel' => 'whatsapp'])->json('token');
        // Raman sharing again from his own link is not word of mouth: no self-chain.
        $this->withToken($token)->postJson("/api/v1/mitra/answers/{$codeA}/share", ['from' => $t1])->assertJsonPath('hops', 1);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        // Aruna opens Raman's link, then asks her own question twice (one person), plays the clip, subscribes.
        $this->getJson("/api/v1/mitra/s/{$t1}")->assertOk();
        $codeB = $this->ask('When does fear leave?', ['from' => $t1])->json('code');
        $this->ask('When does fear leave? please', ['from' => $t1]);
        $this->postJson("/api/v1/mitra/s/{$t1}/event", ['action' => 'play'])->assertOk();
        $this->postJson("/api/v1/mitra/s/{$t1}/event", ['action' => 'play'])->assertOk();
        $this->postJson("/api/v1/mitra/s/{$t1}/event", ['action' => 'subscribe'])->assertOk();
        $this->postJson("/api/v1/mitra/s/{$t1}/event", ['action' => 'nonsense'])->assertStatus(422);
        $share = MitraShare::where('token', $t1)->first();
        $this->assertSame([1, 1, 1], [$share->askers, $share->plays, $share->subscribes]);

        // She shares a different answer with WhatsApp, no "Pass it on": still chained to Raman's link.
        $b = $this->postJson("/api/v1/mitra/answers/{$codeB}/share", ['from' => $t1, 'channel' => 'whatsapp'])->assertCreated();
        $b->assertJsonPath('hops', 2);
        $this->assertTrue((bool) MitraShare::where('token', $b->json('token'))->value('auto_parent'));

        $this->withToken($token)->getJson('/api/v1/member/referral')->assertJsonPath('mitra.askers', 1);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/sharing')->assertOk()
            ->assertJsonPath('totals.new_askers', 1)->assertJsonPath('totals.plays', 1)->assertJsonPath('totals.subscribes', 1)
            ->assertJsonPath('totals.auto_linked', 1)
            ->assertJsonPath('top_sharers.0.name', 'Raman Kumar')->assertJsonPath('top_sharers.0.new_askers', 1)
            ->assertJsonPath('top_sharers.0.passed_on_by_others', 1)->assertJsonPath('top_sharers.0.longest_chain', 2);
    }

    public function test_off_topic_is_double_checked_against_the_talks(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();
        Setting::updateOrCreate(['key' => 'advanced.gemini_api_key'], ['value' => 'gm-secret']);
        $this->fakeEmbeddings();
        $this->artisan('mitra:embed')->assertExitCode(0);

        // Stored as off topic before this fix: asked again, it is checked against the talks and answered.
        $old = MitraAnswer::create(['question' => 'politics aside, when does dread leave?', 'question_norm' => MitraAnswer::normalize('politics aside, when does dread leave?'), 'lang' => 'en', 'script' => 'native', 'found' => false, 'reason' => 'offtopic']);
        // The first step calls it off topic ("politics"), but Guruji has spoken on exactly this: it is answered.
        $this->assertNotSame($old->code, $this->ask('politics aside, when does dread leave?')->assertCreated()->assertJsonPath('found', true)->assertJsonPath('reason', 'answered')->json('code'));
        // Truly unrelated stays politely declined.
        $this->ask('which stock market share to buy')->assertCreated()->assertJsonPath('reason', 'offtopic');

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_a_word_or_two_on_his_topic_is_answered_even_when_its_meaning_score_is_lower(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();
        Setting::updateOrCreate(['key' => 'advanced.gemini_api_key'], ['value' => 'gm-secret']);
        $this->fakeEmbeddings();
        $this->artisan('mitra:embed')->assertExitCode(0);
        config(['mitra.short_topic_passages' => 1]); // the test library is small: "sleep" is in one passage

        // Called off topic by the first step and only 0.67 close in meaning (below the bar for a full question), but
        // it is two words and "sleep" is in several of his passages: answered. A full sentence that close is not.
        $this->ask('cricket and sleep, what is the score today?')->assertCreated()->assertJsonPath('reason', 'offtopic');
        $this->ask('cricket sleep')->assertCreated()->assertJsonPath('found', true);

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_a_linked_wording_follows_the_refresh_after_the_talks_change(): void
    {
        $dir = sys_get_temp_dir().'/mitra-index-'.uniqid();
        config(['services.gemini.embed_dims' => 8, 'mitra.index_dir' => $dir]);
        Embeddings::flush();
        $this->ingest();
        Setting::updateOrCreate(['key' => 'advanced.gemini_api_key'], ['value' => 'gm-secret']);
        $this->fakeEmbeddings();
        $this->artisan('mitra:embed')->assertExitCode(0);
        $this->travel(1)->minutes();

        $first = $this->ask('When does fear leave?')->json('code');
        $this->assertSame($first, $this->ask('When will this dread go away?')->json('code')); // linked by meaning
        $refused = $this->ask('which stock market share to buy')->assertJsonPath('reason', 'offtopic')->json('code');
        $this->assertSame($refused, $this->ask('which stock market share to buy')->json('code'));
        // The talks change (e.g. new talks indexed): the linked wording is answered afresh, not from the old answer.
        $this->travel(1)->minutes();
        $meta = json_decode((string) file_get_contents("{$dir}/vectors.json"), true);
        $meta['since'] = now()->toIso8601String();
        file_put_contents("{$dir}/vectors.json", json_encode($meta));
        Embeddings::flush();
        $this->travel(1)->minutes();
        $this->assertNotSame($first, $this->ask('When will this dread go away?')->json('code'));
        // A stored refusal is asked afresh too (the change may be what lets it be answered).
        $this->assertNotSame($refused, $this->ask('which stock market share to buy')->json('code'));

        array_map('unlink', glob("{$dir}/*") ?: []);
        @rmdir($dir);
        Embeddings::flush();
    }

    public function test_admin_sees_what_mitra_has_spent_in_rupees(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'Asia/Kolkata'));
        $row = fn (string $q, int $calls, int $in, int $out, string $at) => MitraAnswer::forceCreate(['question' => $q, 'question_norm' => MitraAnswer::normalize($q), 'lang' => 'en', 'script' => 'native', 'found' => $calls >= 2, 'reason' => $calls >= 2 ? 'answered' : 'offtopic', 'llm_calls' => $calls, 'tokens_in' => $in, 'tokens_out' => $out, 'created_at' => Carbon::parse($at, 'Asia/Kolkata')->utc(), 'updated_at' => now()]);
        $row('written today', 3, 10000, 2000, '2026-12-15 01:00');       // after midnight India time (still the 14th in UTC)
        $row('off topic today', 1, 1000, 200, '2026-12-15 02:00');        // first step only: Haiku rates
        $row('written this month', 2, 100000, 10000, '2026-12-02 12:00');
        $row('written last month', 2, 1000000, 0, '2026-11-20 12:00');
        // today: 10k×$4 + 2k×$20 = $0.08, plus 1k×$0.10 + 200×$0.50 = $0.0002 → $0.08 (₹7)
        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertOk()
            ->assertJsonPath('spend.today.usd', 0.08)->assertJsonPath('spend.today.inr', 7)
            ->assertJsonPath('spend.month.usd', 0.68)->assertJsonPath('spend.month.inr', 60)
            ->assertJsonPath('spend.total.usd', 4.68)->assertJsonPath('spend.total.inr', 412);
    }

    public function test_the_nightly_topic_check_lists_topics_without_an_answer_and_is_not_counted(): void
    {
        $this->ingest();
        $file = tempnam(sys_get_temp_dir(), 'topics');
        file_put_contents($file, "# a comment\ndhyanam lo nidra enduku vastundi\n\nwhat is my horoscope for tomorrow\n");
        config(['mitra.topics_path' => $file]);

        $this->artisan('mitra:topics')->expectsOutputToContain('Topic check: 1 of 2 answered')->assertExitCode(0);
        $this->artisan('mitra:topics')->assertExitCode(0); // a second night reuses the stored answers
        $this->assertSame(0, (int) MitraAnswer::sum('asks'), 'the check is not counted as questions asked');

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->getJson('/api/v1/admin/mitra/stats')->assertOk()
            ->assertJsonPath('topic_check.total', 2)->assertJsonPath('topic_check.answered', 1)
            ->assertJsonPath('topic_check.failures.0.topic', 'what is my horoscope for tomorrow')
            ->assertJsonPath('topic_check.failures.0.reason', 'offtopic')
            ->assertJsonPath('totals.questions', 0);
        // A real asker still counts as usual.
        $this->app['auth']->forgetGuards();
        $this->ask('dhyanam lo nidra enduku vastundi');
        $this->assertSame(1, (int) MitraAnswer::sum('asks'));
        @unlink($file);
    }

    public function test_an_answer_can_point_to_a_second_talk(): void
    {
        $this->ingest();
        // Both fixture talks speak of sleep in meditation; switch the second one on so the question matches two talks.
        $this->travel(1)->minutes();
        MitraVideo::where('code', 'TESTVID0002')->update(['included' => true, 'updated_at' => now()]);
        MitraChunk::where('code', 'TESTVID0002')->update(['speaker' => 'sir']);
        foreach (['dhyanam lo nidra enduku vastundi', 'ధ్యానంలో నిద్ర ఎందుకు వస్తుంది'] as $q) {
            $r = $this->ask($q)->assertCreated();
            $also = $r->json('also');
            if ($also !== null) {
                $this->assertNotSame($r->json('clip.video'), $also['video'], 'the second talk is never the clip\'s own video');
                $this->assertStringContainsString("watch?v={$also['video']}&t={$also['start']}s", $also['url']);
                $this->assertNotEmpty($also['title']);
                $this->assertSame($also, $this->getJson('/api/v1/mitra/answers/'.$r->json('code'))->json('also'), 'kept with the saved answer');

                return;
            }
        }
        $this->fail('No fixture question matched passages from two talks');
    }

    public function test_a_shared_answer_gets_its_own_link_preview_without_counting_an_open(): void
    {
        $this->ingest();
        Http::fake(['i.ytimg.com/*' => Http::response('', 404)]); // no thumbnail: the logo card
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $token = $this->postJson("/api/v1/mitra/answers/{$code}/share", ['name' => 'Hemanth'])->json('token');
        $opens = (int) MitraShare::where('token', $token)->value('opens');

        $html = $this->get("/api/v1/mitra/og/s/{$token}?url=".urlencode("https://goldenagewisdom.org/mitra/s/{$token}"))->assertOk()->getContent();
        $answer = $this->getJson("/api/v1/mitra/answers/{$code}")->json();
        $this->assertStringContainsString('<meta property="og:title" content="'.e($answer['question']), $html);
        $this->assertStringContainsString('og:url" content="https://goldenagewisdom.org/mitra/s/'.$token.'"', $html);
        $this->assertMatchesRegularExpression('#og:image" content="[^"]+/api/v1/mitra/og-image/'.$code.'\.jpg\?v=#', $html);
        $this->assertSame($opens, (int) MitraShare::where('token', $token)->value('opens'), 'a crawler is not an open');
        // Instagram, Facebook… show no description, so their title carries the invitation; WhatsApp's does not.
        $this->assertMatchesRegularExpression('#og:title" content="[^"]+ · [^"]+"#u', $this->get("/api/v1/mitra/og/s/{$token}?app=other")->getContent());
        $this->assertStringContainsString('og:title" content="'.e($answer['question']).'"', $this->get("/api/v1/mitra/og/s/{$token}?app=wa")->getContent());
        // Another site's address is not echoed back.
        $this->assertStringNotContainsString('evil.example', $this->get("/api/v1/mitra/og/a/{$code}?url=".urlencode('https://evil.example/x'))->getContent());

        $jpg = $this->get("/api/v1/mitra/og-image/{$code}.jpg")->assertOk();
        $this->assertSame('image/jpeg', $jpg->headers->get('Content-Type'));
        $this->assertLessThan(300 * 1024, filesize($jpg->getFile()->getPathname()), 'small enough for WhatsApp');
        $this->get('/api/v1/mitra/og-image/default.jpg')->assertOk();
        // An unknown link gets the general Dhyana Mitra preview.
        $this->assertStringContainsString('Ask Guruji Dr. HariKrishna', $this->get('/api/v1/mitra/og/s/nosuchtoken')->getContent());
    }

    public function test_related_teachings_never_repeat_the_same_question_or_clip(): void
    {
        $mk = fn (string $q, string $video, int $start, string $status = 'checked') => MitraAnswer::create([
            'code' => substr(md5($q.$video.$start), 0, 10), 'question' => $q, 'question_norm' => MitraAnswer::normalize($q), 'lang' => 'en', 'script' => 'native',
            'found' => true, 'status' => $status, 'category' => 'practice', 'summary_native' => 'x', 'clip_video' => $video, 'clip_start' => $start, 'clip_end' => $start + 60,
        ]);
        $a = $mk('Why do I fall asleep during meditation?', 'vidA', 1955);
        $mk('Why do I fall asleep during meditation?', 'vidB', 300);          // same question, other talk
        $mk('Why does sleep come when I meditate?', 'vidA', 1970);            // same moment of the same talk
        $c = $mk('When does fear leave?', 'vidC', 100);
        $d = $mk('How long should I meditate?', 'vidD', 200, 'approved');

        $codes = array_column(Mitra::related($a), 'code');
        $this->assertSame([$d->code, $c->code], $codes);
    }

    public function test_feedback_counts_votes(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $this->postJson("/api/v1/mitra/answers/{$code}/feedback", ['vote' => 'up'])->assertOk()->assertJsonPath('up', 1);
        $this->postJson("/api/v1/mitra/answers/{$code}/feedback", ['vote' => 'down'])->assertOk()->assertJsonPath('down', 1)->assertJsonPath('up', 1);
        $this->postJson("/api/v1/mitra/answers/{$code}/feedback", ['vote' => 'meh'])->assertStatus(422);
    }

    public function test_admin_sees_stats_reviews_answers_and_chooses_which_talks_are_searched(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $this->ask('what is my horoscope for tomorrow');
        $id = MitraAnswer::where('code', $code)->value('id');

        $this->getJson('/api/v1/admin/mitra/stats')->assertUnauthorized();
        $member = $this->member();
        $this->withToken($member->createToken('member')->plainTextToken)->getJson('/api/v1/admin/mitra/stats')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $stats = $this->getJson('/api/v1/admin/mitra/stats')->assertOk();
        $stats->assertJsonPath('totals.distinct', 2)->assertJsonPath('totals.answered', 1)->assertJsonPath('totals.waiting_review', 1)->assertJsonPath('library.videos', 2)->assertJsonPath('library.included', 1);
        $this->assertCount(14, $stats->json('days'));

        $this->getJson('/api/v1/admin/mitra/answers?found=1')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', $code);
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['status' => 'approved', 'summary_en' => 'Sleep in meditation is natural.'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertNotNull(MitraAnswer::find($id)->reviewed_at);
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertOk()->assertJsonPath('reviewed', true)->assertJsonPath('summary_en', 'Sleep in meditation is natural.');
        $this->getJson('/api/v1/mitra/config?lang=te')->assertOk()->assertJsonPath('samples.0.code', $code)->assertJsonPath('speech', false);
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['clip_start' => 50, 'clip_end' => 40])->assertStatus(422);

        // Hidden answers disappear from the public and are no longer served from the store.
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['status' => 'hidden'])->assertOk();
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertNotFound();

        $this->postJson('/api/v1/admin/mitra/test')->assertOk()->assertJsonPath('ok', true)->assertJsonPath('lang', 'te')->assertJsonPath('model', 'fake');
        config(['mitra.enabled' => false]);
        $this->postJson('/api/v1/admin/mitra/test')->assertOk()->assertJsonPath('ok', false);
        config(['mitra.enabled' => true]);

        $talk = MitraVideo::where('code', 'TESTVID0001')->first();
        $this->getJson('/api/v1/admin/mitra/videos')->assertOk()->assertJsonPath('0.code', 'TESTVID0001')->assertJsonPath('0.included', true);
        $this->patchJson("/api/v1/admin/mitra/videos/{$talk->id}", ['included' => false, 'notes' => 'Not Sir'])->assertOk()->assertJsonPath('included', false);
        $this->app['auth']->forgetGuards();
        $this->ask('dhyanam lo nidra enduku vastundi', ['lang' => 'te_latn'])->assertCreated()->assertJsonPath('found', false)->assertJsonPath('reason', 'not_in_talks');
    }

    public function test_the_anthropic_workspace_id_comes_from_settings_then_env(): void
    {
        config(['services.anthropic.workspace_id' => null]);
        $this->assertNull(Setting::anthropicWorkspaceId());
        config(['services.anthropic.workspace_id' => ' wrkspc_env ']);
        $this->assertSame('wrkspc_env', Setting::anthropicWorkspaceId());

        Sanctum::actingAs($this->admin(), [], 'sanctum');
        $this->putJson('/api/v1/admin/settings', ['settings' => ['advanced' => ['anthropicWorkspaceId' => ' wrkspc_01setting ']]])->assertOk();
        $this->assertSame('wrkspc_01setting', Setting::anthropicWorkspaceId());
        $this->getJson('/api/v1/admin/settings')->assertOk()->assertJsonPath('advanced.anthropicWorkspaceId', 'wrkspc_01setting'); // saved trimmed
    }

    public function test_the_daily_cap_stops_new_model_answers_but_stored_ones_still_serve(): void
    {
        $this->ingest();
        config(['mitra.daily_cap' => 1]);
        $this->ask('dhyanam lo nidra enduku vastundi')->assertCreated()->assertJsonPath('found', true);
        $this->ask('bhayam eppudu potundi')->assertStatus(429)->assertJsonPath('code', 'cap');
        $this->ask('dhyanam lo nidra enduku vastundi')->assertCreated()->assertJsonPath('asks', 2);

        config(['mitra.enabled' => false]);
        $this->ask('bhayam eppudu potundi')->assertStatus(503)->assertJsonPath('code', 'disabled');
    }

    public function test_voice_endpoints_are_off_without_a_key_and_work_with_one(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $wav = 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', 0);

        $this->post('/api/v1/mitra/transcribe', ['audio' => UploadedFile::fake()->createWithContent('q.wav', $wav)])->assertNotFound();
        $this->get("/api/v1/mitra/answers/{$code}/audio")->assertNotFound();

        config(['mitra.speech.key' => 'test-key']);
        Storage::fake('public');
        Http::fake([
            'https://speech.googleapis.com/*' => Http::response(['results' => [['alternatives' => [['transcript' => 'ధ్యానంలో నిద్ర ఎందుకు వస్తుంది']], 'languageCode' => 'te-in']]]),
        ]);
        $this->post('/api/v1/mitra/transcribe', ['audio' => UploadedFile::fake()->createWithContent('q.wav', $wav), 'lang' => 'te'])
            ->assertOk()->assertJsonPath('text', 'ధ్యానంలో నిద్ర ఎందుకు వస్తుంది')->assertJsonPath('lang', 'te');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'speech:recognize') && $req['config']['sampleRateHertz'] === 16000 && $req['config']['languageCode'] === 'te-IN');

        // Voice in works with the Google key alone, but Listen never uses a voice other than the narrator's.
        $this->getJson('/api/v1/mitra/config')->assertJsonPath('speech', true)->assertJsonPath('read', false);
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertJsonPath('voice', null);
        $this->get("/api/v1/mitra/answers/{$code}/audio?lang=te")->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_every_answer_is_read_in_the_narrators_voice(): void
    {
        $this->ingest();
        $code = $this->ask('dhyanam lo nidra enduku vastundi')->json('code');
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertJsonPath('voice', null);

        $admin = $this->admin();
        Sanctum::actingAs($admin, [], 'sanctum');
        $this->putJson('/api/v1/admin/settings', ['settings' => ['advanced' => ['elevenlabsApiKey' => 'el-secret', 'elevenlabsVoiceId' => 'sirvoice01', 'elevenlabsVoiceIsSir' => true]]])->assertOk()
            ->assertJsonMissingPath('advanced.elevenlabsApiKey'); // write-only
        $this->putJson('/api/v1/admin/settings', ['settings' => ['advanced' => ['elevenlabsApiKey' => '']]])->assertOk(); // blank keeps it
        $this->assertSame('el-secret', Setting::elevenLabsKey());
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        Storage::fake('public');
        Http::fake([
            'https://api.elevenlabs.io/v1/speech-to-text' => Http::response(['language_code' => 'tel', 'text' => 'ధ్యానంలో నిద్ర ఎందుకు వస్తుంది', 'words' => []]),
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(str_repeat('mp3', 100), 200, ['Content-Type' => 'audio/mpeg']),
        ]);
        $this->getJson('/api/v1/mitra/config')->assertJsonPath('speech', true);
        $this->getJson('/api/v1/mitra/config')->assertJsonPath('read', true);
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertJsonPath('voice', 'narrator');

        $wav = 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', 0);
        $this->post('/api/v1/mitra/transcribe', ['audio' => UploadedFile::fake()->createWithContent('q.wav', $wav), 'lang' => 'auto'])
            ->assertOk()->assertJsonPath('text', 'ధ్యానంలో నిద్ర ఎందుకు వస్తుంది')->assertJsonPath('lang', 'te');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'speech-to-text') && $req->hasHeader('xi-api-key', 'el-secret'));

        // The narrator reads it, with the film's settings, whatever voice ID is saved in settings.
        $this->get("/api/v1/mitra/answers/{$code}/audio?lang=te")->assertOk();
        Http::assertSent(fn ($req) => str_contains($req->url(), 'text-to-speech/'.Speech::NARRATOR_VOICE) && $req['language_code'] === 'te' && $req['model_id'] === 'eleven_v3'
            && $req['voice_settings'] === Speech::NARRATOR_SETTINGS);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'text-to-speech/sirvoice01'));

        // Approved or not, same voice and the same saved file.
        Sanctum::actingAs($admin, [], 'sanctum');
        $id = MitraAnswer::where('code', $code)->value('id');
        $this->patchJson("/api/v1/admin/mitra/answers/{$id}", ['status' => 'approved'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson("/api/v1/mitra/answers/{$code}")->assertJsonPath('voice', 'narrator');
        $this->get("/api/v1/mitra/answers/{$code}/audio?lang=te")->assertOk();
        Http::assertSentCount(2); // speech-to-text + one read-aloud; the second play came from the saved file
        $this->assertSame(1, MitraAudio::where('answer_id', $id)->count());
    }

    /** A library of two talks: a live session with a guest in the middle, and one by Master Sreedhar. */
    private function speakerLibrary(array $speakers): string
    {
        $dir = sys_get_temp_dir().'/mitra-speakers-'.uniqid();
        mkdir($dir.'/transcripts', 0777, true);
        $talk = fn (string $id, string $title, array $lines) => file_put_contents("{$dir}/transcripts/{$id}.json", json_encode(['video_id' => $id, 'title' => $title, 'language' => 'te',
            'segments' => array_map(fn ($t, $x) => ['start' => $t, 'text' => $x], array_keys($lines), $lines)]));
        $talk('LIVESESSION', 'Knowledge of the True Spirit', [0 => 'కుండలిని గురించి గురూజీ మాట', 20 => 'కుండలిని శక్తి', 40 => 'భయం పోతుంది', 100 => 'జ్ఞానోదయం గురించి అతిథి మాట', 130 => 'అతిథి ఇంకా మాట్లాడుతున్నారు', 200 => 'గురూజీ మళ్ళీ మాట్లాడతారు']);
        $talk('SREEDHAR001', 'What is Anxiety? | Master Sreedhar', [0 => 'చెమట ఎందుకు వస్తుంది', 30 => 'మనసు గురించి']);
        file_put_contents("{$dir}/videos.json", json_encode(['SREEDHAR001' => ['type' => 'teaching', 'speaker' => 'sreedhar', 'included' => true]]));
        file_put_contents("{$dir}/speakers.json", json_encode($speakers));

        return $dir;
    }

    public function test_a_guest_in_a_live_session_is_never_an_answer(): void
    {
        $this->artisan('mitra:ingest', ['--path' => $this->speakerLibrary(['LIVESESSION' => [[95, 195, 'other']]])])->assertSuccessful();

        $guest = MitraChunk::where('code', 'LIVESESSION')->where('speaker', 'other')->get();
        $this->assertSame([100], $guest->pluck('start_s')->all(), 'the guest has a passage of their own');
        $this->assertStringNotContainsString('గురూజీ', $guest[0]->text);

        $this->ask('జ్ఞానోదయం', ['lang' => 'te'])->assertCreated()->assertJsonPath('found', false);
        $res = $this->ask('కుండలిని', ['lang' => 'te'])->assertJsonPath('found', true)->assertJsonPath('clip.speaker', 'sir');
        $this->assertLessThanOrEqual(115, $res->json('clip.end'));
        $this->assertStringNotContainsString('అతిథి', $res->json('summary'), 'the guest\'s next words are not added as context');
    }

    public function test_master_sreedhars_clips_carry_his_name(): void
    {
        $this->artisan('mitra:ingest', ['--path' => $this->speakerLibrary([])])->assertSuccessful();

        $code = $this->ask('చెమట', ['lang' => 'te'])->assertJsonPath('clip.video', 'SREEDHAR001')->assertJsonPath('clip.speaker', 'sreedhar')->json('code');
        $html = $this->get("/api/v1/mitra/og/a/{$code}")->assertOk()->getContent();
        $this->assertStringContainsString('మాస్టర్ శ్రీధర్', $html);
        $this->assertStringNotContainsString('Guruji Dr. HariKrishna&#039;s answer', $html);
    }

    public function test_stored_answers_showing_a_guest_are_dropped_when_the_speaker_becomes_known(): void
    {
        $this->artisan('mitra:ingest', ['--path' => $this->speakerLibrary([])])->assertSuccessful();
        $bad = $this->ask('జ్ఞానోదయం', ['lang' => 'te'])->assertJsonPath('found', true)->json('code');
        MitraAnswer::where('code', $bad)->update(['clip_start' => 110]);
        $approved = MitraAnswer::create(['question' => 'q', 'question_norm' => 'q', 'found' => true, 'status' => 'approved', 'clip_video' => 'SREEDHAR001', 'clip_start' => 0, 'clip_end' => 30, 'also' => ['video' => 'LIVESESSION', 'start' => 120]]);

        $this->artisan('mitra:ingest', ['--path' => $this->speakerLibrary(['LIVESESSION' => [[95, 195, 'other']]])])->assertSuccessful();

        $this->assertSame('hidden', MitraAnswer::where('code', $bad)->first()->status);
        $this->assertNull($approved->refresh()->also);
        $this->assertSame('approved', $approved->status);
        $this->ask('జ్ఞానోదయం', ['lang' => 'te'])->assertJsonPath('found', false);
    }

    public function test_master_sreedhar_leads_on_the_mind_and_guruji_on_the_rest(): void
    {
        $dir = $this->speakerLibrary([]);
        $line = 'ఆందోళన మరియు కర్మ గురించి ఒకే మాట';
        foreach (['GURUJITALK1' => 'Karma', 'SREEDHAR001' => 'Mind | Master Sreedhar'] as $id => $title) {
            file_put_contents("{$dir}/transcripts/{$id}.json", json_encode(['video_id' => $id, 'title' => $title, 'language' => 'te', 'segments' => [['start' => 0, 'text' => $line]]]));
        }
        file_put_contents("{$dir}/videos.json", json_encode(['SREEDHAR001' => ['type' => 'teaching', 'speaker' => 'sreedhar', 'included' => true], 'GURUJITALK1' => ['type' => 'teaching', 'speaker' => 'sir', 'included' => true]]));
        $this->artisan('mitra:ingest', ['--path' => $dir])->assertSuccessful();

        $this->ask('ఆందోళన', ['lang' => 'te'])->assertJsonPath('clip.speaker', 'sreedhar')->assertJsonPath('also.speaker', 'sir');
        $this->ask('కర్మ', ['lang' => 'te'])->assertJsonPath('clip.speaker', 'sir')->assertJsonPath('also.speaker', 'sreedhar');
    }

    public function test_the_clip_is_telugu_first_for_the_same_teacher(): void
    {
        $p = fn (string $lang, string $by) => ['lang' => $lang, 'speaker' => $by, 'start' => 0, 'end' => 90];
        $passages = [$p('en', 'sreedhar'), $p('te', 'sreedhar'), $p('te', 'sir')];
        $clip = fn (int $i) => ['passage' => $i, 'start' => 5, 'end' => 60];
        $first = fn (int $te, int $clipAt) => ClaudeLlm::firstLanguage(['first_language' => $clip($te), 'clip' => $clip($clipAt), 'also' => $clip(2), 'captions' => [['t' => 0, 'text' => 'x']]], $passages, 'en');

        $out = $first(1, 0);
        $this->assertSame([1, 0, []], [$out['clip']['passage'], $out['also']['passage'], $out['captions']], 'his Telugu talk leads, the English one is second');
        $this->assertSame(0, $first(2, 0)['clip']['passage'], 'never swaps to the other teacher');
        $this->assertSame(0, $first(-1, 0)['clip']['passage'], 'no Telugu passage: the clip stays');
        $this->assertSame(1, $first(1, 1)['clip']['passage']);
    }

    public function test_a_kannada_question_gets_kannada_first_and_everyone_else_telugu(): void
    {
        $dir = $this->speakerLibrary([]);
        foreach (['TELUGUTALK1' => 'te', 'KANNADATALK' => 'kn'] as $id => $lang) {
            file_put_contents("{$dir}/transcripts/{$id}.json", json_encode(['video_id' => $id, 'title' => 'Karma '.$lang, 'language' => $lang, 'segments' => [['start' => 0, 'text' => 'karma కర్మ ಕರ್ಮ']]]));
        }
        file_put_contents("{$dir}/videos.json", json_encode(array_fill_keys(['TELUGUTALK1', 'KANNADATALK'], ['type' => 'teaching', 'speaker' => 'sir', 'included' => true])));
        $this->artisan('mitra:ingest', ['--path' => $dir])->assertSuccessful();

        $this->ask('ಕರ್ಮ', ['lang' => 'kn'])->assertJsonPath('clip.video', 'KANNADATALK')->assertJsonPath('also.video', 'TELUGUTALK1');
        $this->ask('కర్మ', ['lang' => 'te'])->assertJsonPath('clip.video', 'TELUGUTALK1')->assertJsonPath('also.video', 'KANNADATALK');
        $this->ask('karma', ['lang' => 'en'])->assertJsonPath('clip.video', 'TELUGUTALK1');

        $p = [['lang' => 'te', 'speaker' => 'sir'], ['lang' => 'kn', 'speaker' => 'sir']];
        $out = fn (int $best, int $clip, string $asker) => ClaudeLlm::firstLanguage(['first_language' => ['passage' => $best], 'clip' => ['passage' => $clip]], $p, $asker)['clip']['passage'];
        $this->assertSame([1, 0], [$out(1, 0, 'kn'), $out(0, 1, 'te')]);
    }

    public function test_the_guided_part_of_a_session_is_not_an_answer_but_the_questions_after_it_are(): void
    {
        $dir = $this->speakerLibrary([]);
        $lines = [0 => 'karma talk before', 30 => 'more karma talk', 100 => 'light close your eyes', 160 => 'light let it dissolve', 300 => 'question about karma', 330 => 'light is what the soul is made of'];
        file_put_contents("{$dir}/transcripts/GUIDEDTITLE.json", json_encode(['video_id' => 'GUIDEDTITLE', 'title' => 'Guided Meditation', 'language' => 'te', 'segments' => array_map(fn ($t, $x) => ['start' => $t, 'text' => $x], array_keys($lines), $lines)]));
        file_put_contents("{$dir}/videos.json", json_encode(['GUIDEDTITLE' => ['type' => 'practice', 'speaker' => 'sir', 'included' => true]]));
        file_put_contents("{$dir}/guided.json", json_encode(['GUIDEDTITLE' => [[100, 300]]]));
        $this->artisan('mitra:ingest', ['--path' => $dir])->assertSuccessful();

        $flow = MitraChunk::where('code', 'GUIDEDTITLE')->where('guided', true)->orderBy('start_s')->get();
        $this->assertSame([100], $flow->pluck('start_s')->all());
        $this->assertStringNotContainsString('karma', $flow->implode('text', ' '), 'the talk and the questions are passages of their own');

        $texts = fn (string $q) => implode(' ', array_column(Retriever::search(['light'], 8, $q), 'text'));
        $this->assertStringContainsString('soul is made of', $texts('what is light'), 'Q&A after the meditation answers, whatever the title');
        $this->assertStringNotContainsString('dissolve', $texts('what is light'));
        $this->assertStringContainsString('dissolve', $texts('give me a guided meditation on light'));
    }

    public function test_notes_taken_out_of_the_sheet_leave_the_library(): void
    {
        $dir = $this->speakerLibrary([]);
        $sheet = fn (string ...$codes) => file_put_contents("{$dir}/qa.csv", "Video Link,Question,Answer\n".implode('', array_map(fn ($c) => "https://www.youtube.com/watch?v={$c},What is light? [00:01:00],Light is the soul. [00:01:10]\n", $codes)));
        $notes = fn () => MitraChunk::where('source', 'qa')->orderBy('code')->pluck('code')->all();

        $sheet('NOTESVIDEO1', 'NOTESVIDEO2');
        $this->artisan('mitra:ingest', ['--path' => $dir])->assertSuccessful();
        $this->assertSame(['NOTESVIDEO1', 'NOTESVIDEO2'], $notes());

        $sheet('NOTESVIDEO1');
        $this->artisan('mitra:ingest', ['--path' => $dir])->assertSuccessful();
        $this->assertSame(['NOTESVIDEO1'], $notes());
    }
}
