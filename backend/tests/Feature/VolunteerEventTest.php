<?php

namespace Tests\Feature;

use App\Mail\VolunteerEventMail;
use App\Models\Auth\Role;
use App\Models\Auth\User;
use App\Models\People\Member;
use App\Models\People\VolunteerApplication;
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
            'venue' => 'KBR Park', 'city' => 'Hyderabad', 'address' => 'Gate 3, Road No. 2', 'map_url' => 'https://maps.app.goo.gl/x', 'join_url' => null,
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

    private function guest(array $over = []): array
    {
        return $over + ['name' => 'Ravi', 'email' => 'ravi@example.com', 'phone' => '9000000002', 'people' => 1];
    }

    private function sendMail(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);
    }

    public function test_only_approved_volunteers_can_ask(): void
    {
        Sanctum::actingAs($this->volunteer('new'));
        $this->getJson('/api/v1/member/events')->assertOk()->assertJsonPath('standing', 'waiting');
        $this->postJson('/api/v1/member/events', $this->payload())->assertForbidden();

        Sanctum::actingAs(Member::create(['name' => 'Someone', 'email' => 'x@example.com', 'password' => 'secret-pass', 'category' => 'meditation', 'join_date' => now()]));
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.volunteer', null);
        $this->postJson('/api/v1/member/events', $this->payload())->assertForbidden();
    }

    public function test_nothing_is_public_until_admin_approves(): void
    {
        Sanctum::actingAs($this->volunteer());
        $e = $this->postJson('/api/v1/member/events', $this->payload())->assertCreated()->assertJsonPath('status', 'pending')->json();
        $this->assertSame('2027-01-10T01:00:00+00:00', $e['starts_at']);
        $this->getJson("/api/v1/volunteer-events/{$e['slug']}")->assertNotFound();
        $this->postJson("/api/v1/volunteer-events/{$e['slug']}/register", $this->guest())->assertNotFound();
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
        $r = $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest())->assertCreated()->assertJsonPath('details.whatsapp_url', self::LINK)->json();
        // same email again: no second place
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest(['email' => 'RAVI@example.com']))->assertCreated();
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
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest(['people' => 2]))->assertCreated()->assertJsonPath('event.seats_left', 1);
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest(['email' => 'b@example.com', 'people' => 2]))->assertStatus(422);
        $this->travelTo('2027-01-11 06:00:00');
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest(['email' => 'c@example.com']))->assertStatus(422);
        $this->assertNull(collect($this->getJson('/api/v1/events')->json())->firstWhere('title', $e->title)['cta_url']);
    }

    public function test_admin_change_and_cancel_tell_everyone(): void
    {
        $e = $this->live();
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest())->assertCreated();
        $this->putJson("/api/v1/admin/volunteer-events/{$e->id}", $this->payload(['venue' => 'Sanjeevaiah Park']))->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson("/api/v1/admin/volunteer-events/{$e->id}/cancel", ['note' => 'Heavy rain'])->assertOk();
        $this->sendMail();
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'updated' && $m->registration);
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'cancelled' && $m->registration);
        Mail::assertSent(VolunteerEventMail::class, fn ($m) => $m->kind === 'cancelled' && ! $m->registration);
        $this->getJson("/api/v1/volunteer-events/{$e->slug}")->assertOk()->assertJsonPath('event.status', 'cancelled');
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
        $e = $this->live(['mode' => 'online', 'venue' => null, 'city' => null, 'address' => null, 'join_url' => 'https://us05web.zoom.us/j/1', 'whatsapp_url' => null]);
        $this->postJson("/api/v1/volunteer-events/{$e->slug}/register", $this->guest())->assertCreated()->assertJsonPath('details.join_url', 'https://us05web.zoom.us/j/1');
        foreach (['request', 'approved', 'changes', 'declined', 'cancelled'] as $k) {
            $this->assertStringContainsString($e->title, (new VolunteerEventMail($k, $e))->render());
        }
        foreach (['registered', 'whatsapp', 'updated', 'cancelled'] as $k) {
            $this->assertStringContainsString('Ravi', (new VolunteerEventMail($k, $e, $e->registrations()->first()))->render());
        }
    }
}
