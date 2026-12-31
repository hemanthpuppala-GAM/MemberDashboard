<?php

namespace Tests\Feature;

use App\Mail\VolunteerCityMail;
use App\Mail\VolunteerEventMail;
use App\Models\Auth\Role;
use App\Models\Auth\User;
use App\Models\People\Member;
use App\Models\People\VolunteerApplication;
use App\Models\Volunteers\VolunteerCity;
use App\Models\Volunteers\VolunteerEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VolunteerEventTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://chat.whatsapp.com/AbCdEf123456';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-02 06:00:00');
    }

    private function volunteer(string $status = 'approved', string $email = 'lakshmi@example.com'): Member
    {
        $m = Member::create(['name' => 'Lakshmi Devi', 'email' => $email, 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]);
        VolunteerApplication::create(['name' => $m->name, 'email' => strtoupper($email), 'phone' => '9000000001', 'occupation' => '', 'city' => '', 'availability' => '', 'status' => $status]);

        return $m;
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super admin']);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-pass']);
        $admin->roles()->attach($role);

        return $admin;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'title' => 'Morning meditation in the park', 'type' => 'meditation', 'mode' => 'in_person',
            'description' => 'We sit together for one hour, then talk over tea.',
            'starts_local' => '2027-01-10T06:30', 'ends_local' => '2027-01-10T08:00', 'timezone' => 'Asia/Kolkata', 'language' => 'Telugu',
            'venue' => 'KBR Park', 'city_id' => VolunteerCity::firstOrCreate(['slug' => 'hyderabad'], ['name' => 'Hyderabad', 'country' => 'India', 'status' => 'approved'])->id, 'address' => 'Gate 3, Road No. 2', 'map_url' => 'https://maps.app.goo.gl/x', 'join_url' => null,
            'bring' => 'A mat', 'capacity' => 3, 'contact_phone' => '9000000001', 'whatsapp_url' => self::LINK, 'note' => null,
        ];
    }

    private function live(array $over = []): VolunteerEvent
    {
        Sanctum::actingAs($this->volunteer());
        $id = $this->postJson('/api/v1/member/events', $this->payload($over))->assertCreated()->json('id');
        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/volunteer-events/{$id}/decide", ['status' => 'approved'])->assertOk();

        return VolunteerEvent::findOrFail($id);
    }

    /** A member registers with the email of their own account. */
    private function join(string $slug, array $over = [], string $email = 'ravi@example.com')
    {
        Sanctum::actingAs(Member::firstWhere('email', $email) ?? Member::create(['name' => 'Ravi', 'email' => $email, 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]));

        return $this->postJson("/api/v1/volunteer-events/{$slug}/register", $over + ['name' => 'Ravi', 'phone' => '9000000002', 'people' => 1]);
    }

    private function sendMail(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);
    }

    public function test_any_member_can_ask_and_admin_sees_who_is_a_volunteer(): void
    {
        $this->getJson('/api/v1/member/events')->assertUnauthorized();
        $this->postJson('/api/v1/member/events', $this->payload())->assertUnauthorized();

        Sanctum::actingAs($this->volunteer('new'));
        $this->postJson('/api/v1/member/events', $this->payload())->assertCreated()->assertJsonPath('status', 'pending');
        Sanctum::actingAs(Member::create(['name' => 'Someone', 'email' => 'x@example.com', 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]));
        $this->postJson('/api/v1/member/events', $this->payload())->assertCreated()->assertJsonPath('status', 'pending');
        $this->postJson('/api/v1/member/cities', ['name' => 'Guntur', 'country' => 'India'])->assertCreated()->assertJsonPath('status', 'pending');
        $this->getJson('/api/v1/events')->assertOk()->assertDontSee('Morning meditation in the park');

        Sanctum::actingAs($this->admin());
        $hosts = collect($this->getJson('/api/v1/admin/volunteer-events')->assertOk()->json())->pluck('host.volunteer', 'host.name');
        $this->assertSame('waiting', $hosts['Lakshmi Devi']);
        $this->assertNull($hosts['Someone']);
    }

    public function test_nothing_is_public_until_admin_approves(): void
    {
        Sanctum::actingAs($this->volunteer());
        $e = $this->postJson('/api/v1/member/events', $this->payload())->assertCreated()->assertJsonPath('status', 'pending')->json();
        $this->assertSame('2027-01-10T01:00:00+00:00', $e['starts_at']);
        $this->getJson("/api/v1/volunteer-events/{$e['slug']}")->assertNotFound();
        $this->join($e['slug'])->assertNotFound();
        $this->assertEmpty(collect($this->getJson('/api/v1/events')->json())->where('title', $e['title']));
        $this->sendMail();
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'request');
        // the volunteer cannot approve
        $this->postJson("/api/v1/admin/volunteer-events/{$e['id']}/decide", ['status' => 'approved'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/volunteer-events/{$e['id']}/decide", ['status' => 'approved'])->assertOk();
        $public = $this->getJson("/api/v1/volunteer-events/{$e['slug']}")->assertOk()->assertJsonPath('details', null);
        foreach (['Gate 3', 'chat.whatsapp', '9000000001', 'maps.app'] as $private) {
            $this->assertStringNotContainsString($private, $public->getContent());
        }
        $row = collect($this->getJson('/api/v1/events')->json())->firstWhere('title', $e['title']);
        $this->assertSame('/event/'.$e['slug'], $row['cta_url']);
        $this->assertStringNotContainsString('Gate 3', json_encode($row));
    }

    public function test_changes_go_back_to_admin(): void
    {
        $me = $this->volunteer();
        Sanctum::actingAs($me);
        $id = $this->postJson('/api/v1/member/events', $this->payload())->json('id');
        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/volunteer-events/{$id}/decide", ['status' => 'changes'])->assertStatus(422);
        $this->postJson("/api/v1/admin/volunteer-events/{$id}/decide", ['status' => 'changes', 'note' => 'Start at 7, please'])->assertOk();
        Sanctum::actingAs($me);
        $this->putJson("/api/v1/member/events/{$id}", $this->payload(['starts_local' => '2027-01-10T07:00']))->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('starts_local', '2027-01-10T07:00');
    }

    public function test_registering_gives_the_whatsapp_link_and_it_can_change(): void
    {
        $e = $this->live();
        $r = $this->join($e->slug)->assertCreated()->assertJsonPath('details.whatsapp_url', self::LINK)->json();
        // same member again: no second place
        $this->join($e->slug)->assertCreated();
        $this->assertSame(1, $e->registrations()->count());

        $new = 'https://chat.whatsapp.com/NewGroup999';
        Sanctum::actingAs($e->member);
        $this->putJson("/api/v1/member/events/{$e->id}/whatsapp", ['whatsapp_url' => 'https://evil.example/x'])->assertStatus(422);
        $this->putJson("/api/v1/member/events/{$e->id}/whatsapp", ['whatsapp_url' => $new, 'tell_everyone' => true])->assertOk()->assertJsonPath('status', 'approved');
        // every other detail needs the admin once approved
        $this->putJson("/api/v1/member/events/{$e->id}", $this->payload(['venue' => 'Elsewhere']))->assertStatus(422);
        // the link in the first email opens the new group
        $this->getJson("/api/v1/volunteer-events/{$e->slug}?r={$r['token']}")->assertJsonPath('details.whatsapp_url', $new);
        $this->getJson("/api/v1/volunteer-events/{$e->slug}?r=wrong")->assertJsonPath('details', null);
        $this->getJson("/api/v1/member/events/{$e->id}/registrations")->assertOk()->assertJsonCount(1)->assertJsonPath('0.phone', '9000000002')->assertJsonMissingPath('0.token');

        $this->sendMail();
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'whatsapp' && $m->hasTo('ravi@example.com'));
        Mail::assertSent(VolunteerEventMail::class, function ($m) use ($r) {
            if ($m->kind !== 'registered') {
                return false;
            }
            $html = $m->render();

            return str_contains($html, $r['token'].'&amp;go=whatsapp') && str_contains($html, 'Gate 3') && str_contains($html, '6:30 AM');
        });
    }

    public function test_seats_and_closed_events(): void
    {
        $e = $this->live();
        $this->join($e->slug, ['people' => 2])->assertCreated()->assertJsonPath('event.seats_left', 1);
        $this->join($e->slug, ['people' => 2], 'b@example.com')->assertStatus(422);
        $this->travelTo('2027-01-11 06:00:00');
        $this->join($e->slug, [], 'c@example.com')->assertStatus(422);
        $this->assertNull(collect($this->getJson('/api/v1/events')->json())->firstWhere('title', $e->title)['cta_url']);
    }

    public function test_admin_change_and_cancel_tell_everyone(): void
    {
        $e = $this->live();
        $this->join($e->slug)->assertCreated();
        Sanctum::actingAs(User::firstWhere('email', 'admin@example.com'));
        $this->putJson("/api/v1/admin/volunteer-events/{$e->id}", $this->payload(['venue' => 'Sanjeevaiah Park']))->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson("/api/v1/admin/volunteer-events/{$e->id}/cancel", ['note' => 'Heavy rain'])->assertOk();
        $this->sendMail();
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'updated' && $m->registration);
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'cancelled' && $m->registration);
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'cancelled' && ! $m->registration);
        $this->getJson("/api/v1/volunteer-events/{$e->slug}")->assertOk()->assertJsonPath('event.status', 'cancelled');
    }

    public function test_new_city_needs_approval_before_events(): void
    {
        $me = $this->volunteer();
        Sanctum::actingAs($me);
        $c = $this->postJson('/api/v1/member/cities', ['name' => ' Vizag ', 'country' => 'India', 'whatsapp_url' => self::LINK])->assertCreated()->assertJsonPath('status', 'pending')->json();
        $this->postJson('/api/v1/member/cities', ['name' => 'vizag', 'country' => 'india'])->assertStatus(422);
        $this->getJson('/api/v1/cities/vizag')->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/cities')->json());
        $this->postJson('/api/v1/member/events', $this->payload(['city_id' => $c['id']]))->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->postJson("/api/v1/admin/volunteer-cities/{$c['id']}/decide", ['status' => 'approved'])->assertForbidden();

        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/volunteer-cities')->assertOk()->assertJsonPath('0.host.name', 'Lakshmi Devi');
        $this->postJson("/api/v1/admin/volunteer-cities/{$c['id']}/decide", ['status' => 'approved'])->assertOk();
        // not a member: no group link
        $this->getJson('/api/v1/cities/vizag')->assertOk()->assertJsonPath('city.has_group', true)->assertJsonPath('whatsapp_url', null)->assertDontSee('chat.whatsapp');

        Sanctum::actingAs($me);
        $this->getJson('/api/v1/cities/vizag')->assertJsonPath('whatsapp_url', self::LINK);
        $id = $this->postJson('/api/v1/member/events', $this->payload(['city_id' => $c['id'], 'whatsapp_url' => null]))->assertCreated()->json('id');
        $this->getJson('/api/v1/cities/vizag')->assertJsonCount(0, 'events');
        Sanctum::actingAs($admin);
        $slug = $this->postJson("/api/v1/admin/volunteer-events/{$id}/decide", ['status' => 'approved'])->assertOk()->assertJsonPath('city', 'Vizag')->json('slug');
        $this->getJson('/api/v1/cities/vizag')->assertJsonCount(1, 'events')->assertDontSee('Gate 3');
        // no link of its own: people who register get the city's group
        $this->join($slug)->assertCreated()->assertJsonPath('details.whatsapp_url', self::LINK);

        Sanctum::actingAs($me);
        $this->putJson("/api/v1/member/cities/{$c['id']}", ['name' => 'Other', 'country' => 'India'])->assertStatus(422);
        $this->putJson("/api/v1/member/cities/{$c['id']}/whatsapp", ['whatsapp_url' => 'https://chat.whatsapp.com/New1'])->assertOk();
        Sanctum::actingAs($this->volunteer('approved', 'other@example.com'));
        $this->putJson("/api/v1/member/cities/{$c['id']}/whatsapp", ['whatsapp_url' => null])->assertNotFound();

        $this->sendMail();
        foreach (['request', 'approved'] as $kind) {
            Mail::assertSent(VolunteerCityMail::class, fn ($m) => $m->kind === $kind && str_contains($m->render(), 'Vizag'));
        }
    }

    public function test_weekly_event_moves_to_the_next_week_and_keeps_its_clock_time(): void
    {
        $this->travelTo('2027-03-01 06:00:00');
        $e = $this->live(['starts_local' => '2027-03-07T06:30', 'ends_local' => '2027-03-07T08:00', 'timezone' => 'America/New_York', 'repeat_until' => '2027-03-28']);
        $at = fn () => $this->getJson("/api/v1/volunteer-events/{$e->slug}")->json('event');
        $this->assertSame('2027-03-07T11:30:00+00:00', $at()['starts_at']);
        $this->travelTo('2027-03-07 13:30:00'); // first one just over; clocks change on 14 March
        $this->assertSame('2027-03-14T10:30:00+00:00', $at()['starts_at']);
        $this->assertStringContainsString('then every Sunday until 28 Mar 2027', $e->fresh()->when());
        $this->travelTo('2027-03-28 13:00:00');
        $this->assertTrue($at()['is_over']);
        $this->join($e->slug)->assertStatus(422);

        Sanctum::actingAs($e->member);
        $this->postJson('/api/v1/member/events', $this->payload(['starts_local' => '2027-04-04T06:30', 'ends_local' => '2027-04-04T08:00', 'repeat_until' => '2029-01-01']))->assertJsonValidationErrors('repeat_until');
    }

    public function test_other_volunteers_cannot_touch_it(): void
    {
        $e = $this->live();
        Sanctum::actingAs($this->volunteer('approved', 'other@example.com'));
        $this->getJson("/api/v1/member/events/{$e->id}/registrations")->assertNotFound();
        $this->putJson("/api/v1/member/events/{$e->id}/whatsapp", ['whatsapp_url' => null])->assertNotFound();
        $this->postJson("/api/v1/member/events/{$e->id}/cancel")->assertNotFound();
    }

    public function test_online_event_and_all_emails_render(): void
    {
        $e = $this->live(['mode' => 'online', 'venue' => null, 'city_id' => null, 'address' => null, 'join_url' => 'https://us05web.zoom.us/j/1', 'whatsapp_url' => null]);
        $this->join($e->slug)->assertCreated()->assertJsonPath('details.join_url', 'https://us05web.zoom.us/j/1');
        foreach (['request', 'approved', 'changes', 'declined', 'cancelled'] as $k) {
            $this->assertStringContainsString($e->title, (new VolunteerEventMail($k, $e))->render());
        }
        foreach (['registered', 'whatsapp', 'updated', 'cancelled'] as $k) {
            $this->assertStringContainsString('Ravi', (new VolunteerEventMail($k, $e, $e->registrations()->first()))->render());
        }
    }

    public function test_only_a_signed_in_member_can_register(): void
    {
        $e = $this->live();
        $form = ['name' => 'Ravi', 'phone' => '9000000002', 'people' => 1, 'email' => 'someone.else@example.com'];
        // an admin's sign-in is not a membership, nor is no sign-in at all
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $form)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $form)->assertUnauthorized()->assertJsonMissingPath('details');
        $this->assertSame(0, $e->registrations()->count());

        // the email is the member's own, whatever is sent
        $this->join($e->slug, ['email' => 'someone.else@example.com'])->assertCreated();
        $this->assertSame(['ravi@example.com'], $e->registrations()->pluck('email')->all());
        // signed in, they see the details without the emailed link; other members do not
        $this->getJson("/api/v1/volunteer-events/{$e->slug}")->assertJsonPath('details.whatsapp_url', self::LINK);
        Sanctum::actingAs($this->volunteer('approved', 'other@example.com'));
        $this->getJson("/api/v1/volunteer-events/{$e->slug}")->assertJsonPath('details', null);
    }

    public function test_a_member_can_add_an_event_for_another_host(): void
    {
        $me = $this->volunteer();
        Sanctum::actingAs($me);
        // an old open page does not send the host: their own name
        $this->postJson('/api/v1/member/events', $this->payload())->assertCreated()->assertJsonPath('host_name', 'Lakshmi Devi');
        $this->postJson('/api/v1/member/events', $this->payload(['host_name' => ' ']))->assertJsonValidationErrors(['host_name' => 'Please write who hosts the event.']);
        $id = $this->postJson('/api/v1/member/events', $this->payload(['host_name' => 'Vamsi']))->assertCreated()->assertJsonPath('host_name', 'Vamsi')->json('id');
        $this->putJson("/api/v1/member/events/{$id}", $this->payload())->assertOk()->assertJsonPath('host_name', 'Vamsi');

        Sanctum::actingAs($this->admin());
        $row = collect($this->getJson('/api/v1/admin/volunteer-events')->json())->firstWhere('id', $id);
        $this->assertSame(['Vamsi', 'Lakshmi Devi'], [$row['host_name'], $row['host']['name']]);
        $slug = $this->postJson("/api/v1/admin/volunteer-events/{$id}/decide", ['status' => 'approved'])->assertOk()->json('slug');
        // admin corrects the host of an approved event
        $this->putJson("/api/v1/admin/volunteer-events/{$id}", $this->payload(['host_name' => 'Vamsi Krishna']))->assertOk()->assertJsonPath('status', 'approved');
        $this->getJson("/api/v1/volunteer-events/{$slug}")->assertJsonPath('event.host_name', 'Vamsi Krishna');

        // the member who added it still manages it and gets its emails, under their own name
        $e = VolunteerEvent::findOrFail($id);
        $this->assertSame($me->id, $e->member_id);
        $this->assertStringContainsString('Lakshmi Devi', (new VolunteerEventMail('approved', $e))->render());
        $request = (new VolunteerEventMail('request', $e))->render();
        $this->assertStringContainsString('Vamsi Krishna', $request);
        $this->assertStringContainsString('Lakshmi Devi', $request);
    }
}
