<?php

namespace Tests\Feature;

use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use App\Models\Auth\User;
use App\Models\Detox\DetoxGroup;
use App\Models\Detox\DetoxJourney;
use App\Models\People\Member;
use App\Models\People\PracticeSession;
use App\Models\Support\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DetoxJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://chat.whatsapp.com/AbCdEf123456';

    private const DAY = ['kanji' => 1, 'm1' => 1, 'm2' => 1, 'fast' => 1, 'rules' => [0, 1, 1, 1, 1], 'colours' => ['green', 'yellow', 'purple'], 'grown' => 1, 'enema' => 1, 'feel' => ['mood' => 5]];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2027-01-02 06:00:00');
        $this->withHeaders(['X-Timezone' => 'Asia/Kolkata']);
    }

    private function member(string $email = 'a@example.com'): Member
    {
        $m = Member::firstWhere('email', $email) ?? Member::create(['name' => 'Anita', 'email' => $email, 'phone' => '9000000001', 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]);
        Sanctum::actingAs($m);

        return $m;
    }

    private function admin(): void
    {
        $role = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super admin']);
        $admin = User::firstWhere('email', 'admin@example.com') ?? tap(User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-pass']), fn ($u) => $u->roles()->attach($role));
        Sanctum::actingAs($admin);
    }

    private function start(array $over = [])
    {
        return $this->postJson('/api/v1/member/detox', $over + ['health' => ['none'], 'consent' => true, 'meal_hour' => 11, 'lang' => 'kn', 'letter' => 'Be patient']);
    }

    public function test_the_health_check_decides_who_may_start(): void
    {
        $this->getJson('/api/v1/member/detox')->assertUnauthorized();
        $this->member();
        $this->start(['health' => ['preg']])->assertStatus(422);
        $this->start(['health' => ['young', 'none'], 'doctor_ok' => true])->assertStatus(422);
        $this->start(['health' => ['diab']])->assertStatus(422);
        $this->start(['health' => []])->assertStatus(422);
        $this->start(['consent' => false])->assertStatus(422);
        $this->start(['meal_hour' => 11.3])->assertStatus(422);
        $this->start(['health' => ['diab'], 'doctor_ok' => true])->assertCreated()
            ->assertJsonPath('journey.state', 'waiting')->assertJsonPath('journey.day', 0)->assertJsonPath('journey.starts_on', '2027-01-03')
            ->assertJsonPath('journey.letter', null)->assertJsonPath('journey.has_letter', true);
        $this->assertTrue(DetoxJourney::first()->doctor_advised);
        $this->start()->assertStatus(409);
    }

    public function test_a_member_picks_their_own_first_day(): void
    {
        $this->travelTo('2027-01-02 19:00:00'); // already 3 January in India
        $this->member();
        foreach (['2027-01-02', '2027-04-04', 'soon'] as $wrong) {
            $this->start(['starts_on' => $wrong])->assertStatus(422);
        }
        $this->start(['starts_on' => '2027-01-03'])->assertCreated()->assertJsonPath('journey.starts_on', '2027-01-03')
            ->assertJsonPath('journey.state', 'active')->assertJsonPath('journey.day', 1);
        $this->putJson('/api/v1/member/detox/days/1', self::DAY)->assertOk();
        $this->member('b@example.com');
        $this->start(['starts_on' => '2027-02-10'])->assertCreated()->assertJsonPath('journey.starts_on', '2027-02-10')->assertJsonPath('journey.state', 'waiting');
        $this->travelTo('2027-02-10 06:00:00');
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.state', 'active')->assertJsonPath('journey.day', 1);
    }

    public function test_days_are_the_members_own_and_only_today_and_yesterday_change(): void
    {
        $m = $this->member();
        $this->start();
        $this->putJson('/api/v1/member/detox/days/1', self::DAY)->assertStatus(422); // not started
        $this->travelTo('2027-01-02 19:00:00'); // 3 January in India
        $this->putJson('/api/v1/member/detox/days/1', self::DAY)->assertOk()->assertJsonPath('day.enema', true)->assertJsonPath('day.feel.mood', 5);
        $this->putJson('/api/v1/member/detox/days/2', self::DAY)->assertStatus(422);
        $this->putJson('/api/v1/member/detox/days/1', ['colours' => ['blue']] + self::DAY)->assertStatus(422);
        PracticeSession::create(['member_id' => $m->id, 'duration_minutes' => 30, 'completed_at' => '2027-01-02 23:10:00']);
        $this->travelTo('2027-01-04 06:00:00');
        $this->putJson('/api/v1/member/detox/days/1', ['feel' => []] + self::DAY)->assertOk();
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.day', 2)->assertJsonPath('journey.can_edit', [1, 2])->assertJsonPath('journey.sat', [1])->assertJsonCount(1, 'journey.days');
        $this->travelTo('2027-01-05 06:00:00');
        $this->putJson('/api/v1/member/detox/days/1', self::DAY)->assertStatus(422);
    }

    public function test_meal_times_change_any_day_and_the_jar_counts_its_days(): void
    {
        $this->member();
        $this->start();
        $this->putJson('/api/v1/member/detox', ['meal_hour' => 9.5, 'jar' => 'new'])->assertOk()->assertJsonPath('journey.meal_hour', 9.5)->assertJsonPath('journey.jar.day', 0);
        $this->travelTo('2027-01-04 06:00:00');
        $this->putJson('/api/v1/member/detox', ['jar' => 'stir'])->assertJsonPath('journey.jar.day', 2)->assertJsonPath('journey.jar.stirred', true);
    }

    public function test_unwell_tells_the_team_once_and_the_tree_waits(): void
    {
        $this->member();
        $this->start();
        $this->travelTo('2027-01-07 06:00:00'); // day 5
        $this->postJson('/api/v1/member/detox/unwell')->assertOk()->assertJsonPath('journey.state', 'paused')->assertJsonPath('journey.day', 5);
        $this->postJson('/api/v1/member/detox/unwell')->assertOk();
        $this->assertSame(1, Ticket::where('priority', 'urgent')->count());
        $this->travelTo('2027-01-10 06:00:00');
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.day', 5);

        $this->admin();
        $id = $this->getJson('/api/v1/admin/detox')->assertOk()->assertJsonPath('journeys.0.needs_call', true)->assertJsonPath('journeys.0.unwell_day', 5)->json('journeys.0.id');
        $this->postJson("/api/v1/admin/detox/journeys/{$id}/contacted")->assertOk();
        $this->getJson('/api/v1/admin/detox')->assertJsonPath('journeys.0.needs_call', false);

        $this->member();
        $this->postJson('/api/v1/member/detox/resume')->assertJsonPath('journey.state', 'active')->assertJsonPath('journey.day', 5);
        $this->travelTo('2027-01-11 06:00:00');
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.day', 6);
    }

    public function test_the_team_never_sees_what_was_promised_private(): void
    {
        $this->member();
        $this->start(['letter' => 'LETTERTEXT']);
        $this->travelTo('2027-01-03 06:00:00');
        $this->putJson('/api/v1/member/detox/days/1', self::DAY);
        $this->postJson('/api/v1/member/detox/notes', ['body' => 'PRIVATETEXT'])->assertCreated();
        $this->post('/api/v1/member/detox/notes', ['body' => 'SHAREDTEXT', 'shared' => 1, 'photo' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('has_photo', true);

        // Nor can anyone reading the database.
        $raw = json_encode([DB::table('detox_journeys')->get(), DB::table('detox_days')->get(), DB::table('detox_notes')->get()]);
        foreach (['LETTERTEXT', 'PRIVATETEXT', 'SHAREDTEXT', 'enema', 'mood'] as $w) {
            $this->assertStringNotContainsString($w, $raw);
        }

        $this->admin();
        $list = $this->getJson('/api/v1/admin/detox')->assertOk();
        $one = $this->getJson('/api/v1/admin/detox/journeys/'.$list->json('journeys.0.id'))->assertOk()->assertJsonPath('notes.0.body', 'SHAREDTEXT')->assertJsonPath('leaves.0.colours', ['green', 'yellow', 'purple']);
        foreach (['LETTERTEXT', 'PRIVATETEXT', 'enema', 'feel', 'mood', 'photo'] as $w) {
            $this->assertStringNotContainsString($w, $list->content().$one->content());
        }
        $this->assertSame([4], $list->json('journeys.0.marks')); // no sit yet, so the five rules are not complete
    }

    public function test_notes_and_photos_are_the_owners_alone_and_delete_removes_everything(): void
    {
        $this->member();
        $this->start();
        $id = $this->post('/api/v1/member/detox/notes', ['photo' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->get("/api/v1/member/detox/notes/{$id}/photo")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertCount(1, Storage::disk('local')->allFiles('detox'));

        $this->member('b@example.com');
        $this->start();
        $this->getJson("/api/v1/member/detox/notes/{$id}/photo")->assertNotFound();
        $this->deleteJson("/api/v1/member/detox/notes/{$id}")->assertNotFound();

        $this->member();
        $this->deleteJson('/api/v1/member/detox')->assertNoContent();
        $this->assertCount(0, Storage::disk('local')->allFiles('detox'));
        $this->assertDatabaseCount('detox_journeys', 1);
        $this->assertDatabaseCount('detox_notes', 0);
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey', null);
    }

    public function test_the_letter_opens_with_leaf_41(): void
    {
        $this->member();
        $this->start();
        $this->travelTo('2027-02-12 06:00:00'); // day 41
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.day', 41)->assertJsonPath('journey.letter', null);
        $this->putJson('/api/v1/member/detox/days/41', self::DAY)->assertJsonPath('letter', 'Be patient');
        $this->travelTo('2027-02-14 06:00:00');
        $this->getJson('/api/v1/member/detox')->assertJsonPath('journey.state', 'done')->assertJsonPath('journey.day', 41)->assertJsonPath('journey.can_edit', []);
    }

    public function test_groups_and_the_whatsapp_link(): void
    {
        $this->admin();
        $this->putJson('/api/v1/admin/detox/whatsapp', ['whatsapp_link' => 'https://example.com'])->assertStatus(422);
        $this->putJson('/api/v1/admin/detox/whatsapp', ['whatsapp_link' => self::LINK.'?s=cl&p=i'])->assertOk()->assertJsonPath('whatsapp_link', self::LINK);
        $g = $this->postJson('/api/v1/admin/detox/groups', ['name' => 'Group 1', 'starts_on' => '2027-01-10'])->assertCreated()->json('id');
        DetoxGroup::create(['name' => 'Old', 'starts_on' => '2026-12-01']);

        $this->member();
        $this->assertStringNotContainsString('chat.whatsapp', $this->getJson('/api/v1/member/detox')->assertJsonCount(1, 'groups')->content());
        $this->start(['group_id' => $g])->assertJsonPath('journey.starts_on', '2027-01-10')->assertJsonPath('journey.whatsapp', self::LINK);

        $this->getJson('/api/v1/admin/detox')->assertForbidden();
        $this->admin();
        $this->deleteJson("/api/v1/admin/detox/groups/{$g}")->assertStatus(422);
        $this->getJson('/api/v1/admin/detox')->assertJsonPath('journeys.0.state', 'waiting')->assertJsonPath('journeys.0.marks', []);
    }

    public function test_quiet_counts_full_days_without_a_tick(): void
    {
        $this->member();
        $this->start();
        $this->travelTo('2027-01-03 06:00:00');
        $this->putJson('/api/v1/member/detox/days/1', self::DAY);
        $this->travelTo('2027-01-07 06:00:00'); // day 5: days 2, 3, 4 empty
        $this->admin();
        $this->getJson('/api/v1/admin/detox')->assertJsonPath('journeys.0.quiet', 3)->assertJsonPath('journeys.0.marks', [4, 0, 0, 0, 0]);
    }

    public function test_a_detox_viewer_sees_the_numbers_and_nothing_else(): void
    {
        $this->member();
        $this->start(['health' => ['diab'], 'doctor_ok' => true])->assertCreated();
        $this->post('/api/v1/member/detox/notes', ['body' => 'SHAREDTEXT', 'shared' => '1'])->assertSuccessful();
        $this->admin();
        $this->putJson('/api/v1/admin/detox/whatsapp', ['whatsapp_link' => self::LINK])->assertOk();

        $viewer = User::create(['name' => 'Viewer', 'email' => 'viewer@example.com', 'password' => 'secret-pass']);
        $viewer->roles()->attach(Role::where('name', 'detox_viewer')->firstOrFail());
        $this->assertSame(['detox.view'], array_values($viewer->permissionNames()));
        Sanctum::actingAs($viewer);
        $list = $this->getJson('/api/v1/admin/detox')->assertOk()->assertJsonPath('journeys.0.name', 'Anita')->assertJsonPath('journeys.0.phone', null)->assertJsonPath('journeys.0.doctor_advised', false)->assertJsonPath('whatsapp_link', null);
        $id = $list->json('journeys.0.id');
        $one = $this->getJson("/api/v1/admin/detox/journeys/{$id}")->assertOk()->assertJsonPath('notes', []);
        foreach ([$list, $one] as $r) {
            $this->assertStringNotContainsString('9000000001', $r->content());
            $this->assertStringNotContainsString('SHAREDTEXT', $r->content());
        }
        $this->postJson("/api/v1/admin/detox/journeys/{$id}/contacted")->assertForbidden();
        $this->postJson('/api/v1/admin/detox/groups', ['name' => 'X', 'starts_on' => '2027-02-01'])->assertForbidden();
        $this->putJson('/api/v1/admin/detox/whatsapp', ['whatsapp_link' => ''])->assertForbidden();
        $this->getJson('/api/v1/admin/members')->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/go-live')->assertForbidden();
        $this->postJson('/api/v1/admin/go-live/now')->assertForbidden();
        $this->postJson('/api/v1/admin/go-live/rollback')->assertForbidden();

        $manager = User::create(['name' => 'Manager', 'email' => 'manager@example.com', 'password' => 'secret-pass']);
        $manager->roles()->attach(tap(Role::firstOrCreate(['name' => 'content_manager'], ['display_name' => 'Content Manager']), fn ($r) => $r->permissions()->attach(Permission::firstOrCreate(['name' => 'cms.view'], ['group' => 'cms']))));
        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/admin/go-live')->assertOk(); // unchanged for the others
        $this->getJson('/api/v1/admin/detox')->assertForbidden();
    }
}
