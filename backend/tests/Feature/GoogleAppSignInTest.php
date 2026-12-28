<?php

namespace Tests\Feature;

use App\Models\People\Member;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GoogleAppSignInTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/auth/google/app';

    private static ?\OpenSSLAsymmetricKey $google = null;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Cache::flush();
        config(['services.google.client_id' => 'web-client', 'services.google.app_client_ids' => ['ios-client']]);
        self::$google ??= self::newKey();
        Http::fake(['www.googleapis.com/oauth2/v3/certs' => fn () => Http::response(['keys' => [self::jwk(self::$google, 'k1')]])]);
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    private static function jwk(\OpenSSLAsymmetricKey $key, string $kid): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $kid, 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])];
    }

    private function idToken(array $claims = [], ?\OpenSSLAsymmetricKey $key = null, string $kid = 'k1'): string
    {
        return JWT::encode(array_merge([
            'iss' => 'https://accounts.google.com', 'aud' => 'web-client', 'sub' => 'g-123',
            'email' => 'asha@example.com', 'email_verified' => true, 'name' => 'Asha Rao',
            'iat' => time(), 'exp' => time() + 3600,
        ], $claims), $key ?? self::$google, 'RS256', $kid);
    }

    public function test_app_signs_in_saves_and_signs_out(): void
    {
        $res = $this->postJson(self::URL, ['id_token' => $this->idToken(), 'device' => 'Pixel 9'])->assertOk()
            ->assertJsonPath('user.email', 'asha@example.com');
        $member = Member::sole();
        $this->assertSame('g-123', $member->oauth_provider_id);
        $this->assertSame('mobile-app Pixel 9', $member->tokens()->sole()->name);

        $auth = ['Authorization' => 'Bearer '.$res->json('token')];
        $this->getJson('/api/v1/auth/me', $auth)->assertOk()->assertJsonPath('user.id', $member->id);
        $this->postJson('/api/v1/member/journal', ['content' => 'From the app'], $auth)->assertCreated();
        $this->assertSame('From the app', $member->journalEntries()->sole()->content);
        $this->getJson('/api/v1/admin/members', $auth)->assertForbidden();

        $this->postJson('/api/v1/auth/logout', [], $auth)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', $auth)->assertUnauthorized();
    }

    public function test_website_member_keeps_the_same_account(): void
    {
        $member = Member::create(['name' => 'Asha', 'email' => 'asha@example.com', 'category' => 'general', 'status' => 'active', 'join_date' => now(), 'oauth_provider' => 'google', 'oauth_provider_id' => 'g-123']);

        $this->postJson(self::URL, ['id_token' => $this->idToken(['aud' => 'ios-client'])])->assertOk()->assertJsonPath('user.id', $member->id);
        $this->assertSame(1, Member::count());
    }

    public function test_removed_member_is_told_to_contact_support(): void
    {
        $this->postJson(self::URL, ['id_token' => $this->idToken()])->assertOk();
        Member::sole()->delete();

        $this->postJson(self::URL, ['id_token' => $this->idToken()])->assertConflict();
    }

    public static function badClaims(): array
    {
        return [
            'another app' => [['aud' => 'someone-else']],
            'not from Google' => [['iss' => 'https://evil.example']],
            'expired' => [['iat' => time() - 7200, 'exp' => time() - 3600]],
            'email not verified' => [['email_verified' => false]],
            'no email' => [['email' => null]],
        ];
    }

    #[DataProvider('badClaims')]
    public function test_untrusted_tokens_are_refused(array $claims): void
    {
        $this->postJson(self::URL, ['id_token' => $this->idToken($claims)])->assertUnauthorized();
        $this->assertSame(0, Member::count());
    }

    public function test_forged_and_malformed_tokens_are_refused(): void
    {
        $this->postJson(self::URL, ['id_token' => $this->idToken([], self::newKey())])->assertUnauthorized();
        $hmac = JWT::encode(['sub' => 'x'], str_repeat('s', 64), 'HS256', 'k1');
        foreach (['nonsense', 'a.b.c', $hmac, $this->idToken([], null, 'unknown')] as $bad) {
            $this->postJson(self::URL, ['id_token' => $bad])->assertUnauthorized();
        }
        $this->postJson(self::URL, [])->assertUnprocessable();
        $this->assertSame(0, Member::count());
    }

    public function test_new_google_key_is_picked_up(): void
    {
        $old = self::newKey();
        Cache::put('google_id_token_keys', ['keys' => [self::jwk($old, 'old')]], 600);

        $this->postJson(self::URL, ['id_token' => $this->idToken()])->assertOk();
    }

    public function test_says_try_again_when_google_is_down_or_not_set_up(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 500)]);
        $this->postJson(self::URL, ['id_token' => $this->idToken()])->assertStatus(503);

        config(['services.google.client_id' => null, 'services.google.app_client_ids' => []]);
        $this->postJson(self::URL, ['id_token' => $this->idToken()])->assertStatus(503);
    }
}
