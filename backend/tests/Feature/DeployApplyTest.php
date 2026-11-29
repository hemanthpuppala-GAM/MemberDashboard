<?php

namespace Tests\Feature;

use App\Models\Mitra\MitraVideo;
use App\Models\Reports\ActivityLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeployApplyTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/deploy-apply-'.uniqid();
        mkdir($this->dir);
        config([
            'deploy.stamp' => $this->dir.'/deploy-stamp.json',
            'deploy.applied' => $this->dir.'/applied/deploy-applied.json',
            'deploy.caches' => [], // config:cache etc. would write real bootstrap/cache files
            'mitra.library_path' => __DIR__.'/../fixtures/mitra',
            'mitra.llm' => 'fake',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/lib/transcripts/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir.'/lib/transcripts');
        foreach (glob($this->dir.'/lib/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir.'/lib');
        foreach (glob($this->dir.'/applied/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir.'/applied');
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_nothing_happens_without_a_deploy_stamp(): void
    {
        $this->artisan('deploy:apply')->expectsOutputToContain('No deploy stamp')->assertSuccessful();
        $this->assertFileDoesNotExist($this->dir.'/applied/deploy-applied.json');
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_a_new_stamp_is_applied_once_and_builds_the_library_the_first_time(): void
    {
        file_put_contents($this->dir.'/deploy-stamp.json', json_encode(['sha' => 'abc123', 'run' => '7']));

        $this->artisan('deploy:apply')->expectsOutputToContain('Deploy applied.')->assertSuccessful();
        $applied = json_decode(file_get_contents($this->dir.'/applied/deploy-applied.json'), true);
        $this->assertSame('abc123', $applied['sha']);
        $this->assertTrue($applied['ok']);
        $this->assertStringStartsWith('ok', $applied['steps']['migrate']);
        $this->assertStringStartsWith('skipped', $applied['steps']['backup']); // sqlite in tests: mysqldump only
        $this->assertStringStartsWith('ok', $applied['steps']['mitra:ingest']);
        $this->assertSame(2, MitraVideo::count());
        $this->assertSame(1, ActivityLog::where('action', 'applied deploy')->count());

        // The same stamp is not applied twice; --force applies again but the library is not rebuilt.
        $this->artisan('deploy:apply')->expectsOutputToContain('already applied')->assertSuccessful();
        $this->assertSame(1, ActivityLog::count());
        MitraVideo::first()->update(['title' => 'Edited by the team']);
        $this->artisan('deploy:apply', ['--force' => true])->assertSuccessful();
        $this->assertSame(2, ActivityLog::count());
        $this->assertSame('Edited by the team', MitraVideo::first()->title);
        $this->assertStringStartsWith('skipped', json_decode(file_get_contents($this->dir.'/applied/deploy-applied.json'), true)['steps']['mitra:ingest']);

        // A changed library (a transcript added) is re-ingested even without a new stamp.
        $lib = $this->dir.'/lib';
        mkdir($lib.'/transcripts', 0775, true);
        copy(__DIR__.'/../fixtures/mitra/transcripts/TESTVID0001.json', $lib.'/transcripts/TESTVID0001.json');
        copy(__DIR__.'/../fixtures/mitra/qa.csv', $lib.'/qa.csv');
        config(['mitra.library_path' => $lib]);
        $this->artisan('deploy:apply')->expectsOutputToContain('Deploy applied.')->assertSuccessful();
        $this->assertSame(3, ActivityLog::count());
        $this->assertStringStartsWith('ok', json_decode(file_get_contents($this->dir.'/applied/deploy-applied.json'), true)['steps']['mitra:ingest']);
        $this->assertSame(2, MitraVideo::count()); // talks already known are kept; the one in the new folder was rebuilt
        $this->artisan('deploy:apply')->expectsOutputToContain('already applied')->assertSuccessful();

        // A new deploy is applied again.
        file_put_contents($this->dir.'/deploy-stamp.json', json_encode(['sha' => 'def456']));
        $this->artisan('deploy:apply')->expectsOutputToContain('Deploy applied.')->assertSuccessful();
        $this->assertSame('def456', json_decode(file_get_contents($this->dir.'/applied/deploy-applied.json'), true)['sha']);
    }

    public function test_the_scheduler_runs_it_every_minute_unless_switched_off(): void
    {
        $this->app->make(Kernel::class)->bootstrap();
        $event = collect($this->app->make(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'deploy:apply'));
        $this->assertNotNull($event, 'deploy:apply is scheduled');
        $this->assertSame('* * * * *', $event->expression);
        config(['deploy.auto_apply' => false]);
        $this->assertFalse($event->filtersPass($this->app));
        config(['deploy.auto_apply' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }
}
