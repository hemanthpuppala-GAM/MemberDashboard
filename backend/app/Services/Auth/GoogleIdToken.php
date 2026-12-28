<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Checks the ID token a phone app gets from Google Sign-In: signed by Google, not expired, and issued
 * for one of our own client IDs (a token made for another company's app must never sign anyone in here).
 */
class GoogleIdToken
{
    private const KEYS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const KEYS_CACHE = 'google_id_token_keys';

    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    /** @return string[] The website's client ID, plus any app client IDs from .env. */
    public function audiences(): array
    {
        return array_values(array_filter([
            config('services.google.client_id'),
            ...config('services.google.app_client_ids', []),
        ]));
    }

    /**
     * The identity in the shape OAuthService::upsertMember() takes, or null when the token is not acceptable.
     *
     * @return array{id: string, email: string, name: ?string, avatar: ?string}|null
     *
     * @throws ConnectionException|RequestException when Google's keys cannot be fetched
     */
    public function verify(string $idToken): ?array
    {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $idToken)[0]), true);
        $kid = is_array($header) ? ($header['kid'] ?? null) : null;
        if (! is_string($kid)) {
            return null;
        }

        $keys = $this->keys($kid);
        if (! isset($keys[$kid])) {
            return null;
        }

        try {
            $claims = JWT::decode($idToken, $keys);
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException) {
            return null; // bad signature, expired, malformed
        }

        $email = $claims->email ?? null;
        $trusted = in_array($claims->iss ?? null, self::ISSUERS, true)
            && in_array($claims->aud ?? null, $this->audiences(), true)
            && isset($claims->exp)
            && filled($claims->sub ?? null)
            && filled($email)
            // Accounts are matched by email, so an address Google has not verified could open someone else's.
            && ($claims->email_verified ?? false) === true;

        return $trusted ? [
            'id' => (string) $claims->sub,
            'email' => (string) $email,
            'name' => $claims->name ?? ($claims->given_name ?? null),
            'avatar' => $claims->picture ?? null,
        ] : null;
    }

    /** Google's current signing keys. They rotate, so an unknown key ID fetches them again (at most once a minute). */
    private function keys(string $kid): array
    {
        $set = Cache::get(self::KEYS_CACHE);
        $known = $set && in_array($kid, array_column($set['keys'], 'kid'), true);

        if (! $set || (! $known && Cache::add(self::KEYS_CACHE.':refetch', true, now()->addMinute()))) {
            $set = Http::timeout(10)->get(self::KEYS_URL)->throw()->json();
            Cache::put(self::KEYS_CACHE, $set, now()->addHours(6));
        }

        return JWK::parseKeySet($set, 'RS256');
    }
}
