<?php

namespace Tests\Feature;

use App\Jobs\SendVolunteerAck;
use App\Mail\VolunteerReceivedMail;
use App\Models\Content\VolunteerCategory;
use App\Models\People\VolunteerApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VolunteerApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
            'phone' => '+91 98765 43210',
            'occupation' => 'Teacher',
            'city' => 'Hyderabad',
            'lang' => 'te',
            'teams' => ['helpline', 'tech'],
            'availability' => 'A few hours a week',
            'notes' => 'Evenings are best.',
            'consent' => true,
        ], $overrides);
    }

    public function test_migration_seeds_the_live_site_teams(): void
    {
        $this->assertEqualsCanonicalizing(
            ['events-setup', 'helpline', 'local-event', 'kundalini-share', 'donor', 'social-media', 'tech', 'as-needed'],
            VolunteerCategory::whereNotNull('slug')->pluck('slug')->all(),
        );
    }

    public function test_volunteer_can_apply_with_multiple_teams_and_profile_fields(): void
    {
        $this->postJson('/api/v1/volunteer-applications', $this->payload())
            ->assertCreated()
            ->assertJson(['occupation' => 'Teacher', 'city' => 'Hyderabad', 'lang' => 'TE', 'teams' => ['helpline', 'tech']]);

        $app = VolunteerApplication::sole();
        $this->assertSame('A few hours a week', $app->availability);
        $this->assertNotNull($app->consented_at);
        $this->assertSame(VolunteerCategory::where('slug', 'helpline')->value('id'), $app->category_id);
        // Every volunteer is a member with a GAW number, like the live site.
        $this->assertNotNull($app->member_id);
        $this->assertSame($app->member->member_num, $app->member_num);
        $this->assertMatchesRegularExpression('/^GAW-\d{6}$/', $app->member_code);
    }

    public function test_older_clients_sending_only_category_id_still_work(): void
    {
        $tech = VolunteerCategory::where('slug', 'tech')->first();

        $this->postJson('/api/v1/volunteer-applications', $this->payload(['teams' => null, 'category_id' => $tech->id, 'occupation' => null]))
            ->assertCreated()
            ->assertJson(['teams' => ['tech'], 'occupation' => '']);
    }

    public function test_unknown_or_inactive_team_and_bad_availability_are_rejected(): void
    {
        VolunteerCategory::where('slug', 'donor')->update(['is_active' => false]);

        $this->postJson('/api/v1/volunteer-applications', $this->payload(['teams' => ['donor', 'astronauts'], 'availability' => 'Sometimes']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['teams.0', 'teams.1', 'availability']);

        $this->postJson('/api/v1/volunteer-applications', $this->payload(['teams' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['teams']);
    }

    public function test_consent_is_required_and_as_needed_team_is_offered(): void
    {
        $this->postJson('/api/v1/volunteer-applications', $this->payload(['consent' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['consent']);
        $this->assertSame(0, VolunteerApplication::count());

        $this->postJson('/api/v1/volunteer-applications', $this->payload(['teams' => ['as-needed']]))
            ->assertCreated()
            ->assertJson(['teams' => ['as-needed']]);
    }

    public function test_volunteer_gets_an_acknowledgement_in_the_form_language(): void
    {
        Mail::fake();
        Queue::fake();

        $this->postJson('/api/v1/volunteer-applications', $this->payload(['teams' => ['kundalini-share', 'as-needed']]))
            ->assertCreated()
            ->assertJson(['ack_queued' => true]);

        // Nothing is sent while the visitor waits.
        Mail::assertNothingSent();
        Queue::assertPushed(SendVolunteerAck::class, fn ($job) => $job->connection === 'database');
        (new SendVolunteerAck(VolunteerApplication::first()))->handle();

        Mail::assertSent(VolunteerReceivedMail::class, function (VolunteerReceivedMail $mail) {
            $mail->assertHasSubject('మీ వాలంటీర్ నమోదు అందింది — Golden Age Wisdom');
            $mail->assertSeeInHtml('నమస్కారం Asha Rao');
            $mail->assertSeeInText('మీరు ఎంచుకున్న సేవ: అనుభవాలు, సందేహాలు (అనుభవం ఉన్న ధ్యానులకు) · ఇంకేదైనా, అవసరాన్ని బట్టి');
            $mail->assertSeeInText('support@goldenagewisdom.org');

            return $mail->hasTo('asha@example.com');
        });
    }

    /** Every language of the form names every team in that language; anything else falls back to English. */
    public function test_acknowledgement_covers_each_form_language(): void
    {
        $form = file_get_contents(base_path('../frontend/src/site/pages/volunteerI18n.js'));
        $all = VolunteerCategory::pluck('name', 'slug');
        foreach (['TE' => 'నమస్కారం', 'KN' => 'ನಮಸ್ಕಾರ', 'TA' => 'வணக்கம்', 'HI' => 'नमस्ते'] as $lang => $hello) {
            foreach ($all as $slug => $name) {
                $text = (new VolunteerReceivedMail(new VolunteerApplication(['name' => 'Asha', 'lang' => $lang, 'teams' => [$slug]])))->assertSeeInText($hello.' Asha,')->assertDontSeeInText($name)->content()->with['bodyLine'];
                $team = trim(explode(': ', explode("\n\n", $text)[1], 2)[1]);
                $this->assertStringContainsString('["'.$team.'"', $form, "$lang $slug differs from the form");
            }
        }

        (new VolunteerReceivedMail(new VolunteerApplication(['name' => 'Asha', 'lang' => 'ML', 'teams' => ['helpline', 'tech']])))
            ->assertSeeInText('Namaste Asha,')->assertSeeInText('You offered to help with: Helpline — first level, Tech');
    }

    /** End to end through the real queue: a failing mail server keeps the sign-up and the mail waits for a retry. */
    public function test_a_mail_failure_keeps_the_sign_up_and_retries(): void
    {
        $this->postJson('/api/v1/volunteer-applications', $this->payload())->assertCreated();
        $this->assertSame(1, VolunteerApplication::count());

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $jobs = DB::table('jobs')->count();
        $this->artisan('queue:work database --stop-when-empty');
        $this->assertSame($jobs, DB::table('jobs')->where('available_at', '>', now()->timestamp)->count());
    }

    public function test_new_category_gets_a_unique_slug(): void
    {
        $a = VolunteerCategory::create(['name' => 'Kitchen Seva']);
        $b = VolunteerCategory::create(['name' => 'Kitchen Seva']);

        $this->assertSame('kitchen-seva', $a->slug);
        $this->assertSame('kitchen-seva-2', $b->slug);
    }

    public function test_member_code_is_derived_from_member_num(): void
    {
        $app = VolunteerApplication::create($this->payload(['member_num' => 100023, 'category_id' => null]));

        $this->assertSame('GAW-100023', $app->fresh()->member_code);
    }
}
