<?php

declare(strict_types=1);

namespace App\Support\OAuth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * OAuth 2.0 authorisation-code exchange and refresh for Microsoft and Google
 * (used by the inbox and calendar connections). Callers store the returned
 * credentials encrypted.
 */
final class OAuthTokens
{
    /**
     * @return array{access_token: string, refresh_token: string|null, expires_at: int}
     *
     * @throws \RuntimeException when the provider refuses
     */
    public static function exchange(string $tokenUrl, string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $response = self::http()->asForm()->post($tokenUrl, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]);
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new \RuntimeException('The provider did not accept the connection.');
        }

        return self::tokens((array) $response->json(), null);
    }

    /**
     * Exchanges a sign-in code and returns the claims of the OpenID Connect ID token.
     *
     * The token comes straight from the provider's token endpoint over TLS, in
     * exchange for our client secret, so its signature needs no separate check
     * (OpenID Connect Core 3.1.3.7). Audience, expiry and nonce are still checked.
     *
     * @param  array<string, mixed>  $options  extra HTTP options, e.g. the pinned address (Sprint 54D)
     * @return array<string, mixed>
     *
     * @throws \RuntimeException when the provider refuses or the token doesn't fit
     */
    public static function exchangeForIdToken(string $tokenUrl, string $clientId, string $clientSecret, string $redirectUri, string $code, string $nonce, array $options = []): array
    {
        $response = self::http()->withOptions(['allow_redirects' => false, ...$options])->asForm()->post($tokenUrl, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]);
        $idToken = $response->successful() ? $response->json('id_token') : null;
        if (! is_string($idToken)) {
            throw new \RuntimeException('The provider did not accept the sign-in.');
        }

        $parts = explode('.', $idToken);
        $payload = count($parts) === 3 ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $claims = is_string($payload) ? json_decode($payload, true) : null;
        if (! is_array($claims)) {
            throw new \RuntimeException('The sign-in answer could not be read.');
        }
        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];
        if (! in_array($clientId, $audiences, true)
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] < time() - 60
            || ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])) {
            throw new \RuntimeException('The sign-in answer was not meant for us.');
        }

        /** @var array<string, mixed> $claims */
        return $claims;
    }

    /**
     * A valid access token, refreshed when it is about to expire.
     *
     * @param  array<string, mixed>  $credentials
     * @param  callable(array{access_token: string, refresh_token: string|null, expires_at: int}): void  $save
     *
     * @throws AccessRefused when the provider no longer accepts our refresh token
     */
    public static function accessToken(array $credentials, string $tokenUrl, string $clientId, string $clientSecret, callable $save): string
    {
        $expires = (int) ($credentials['expires_at'] ?? 0);
        if (is_string($credentials['access_token'] ?? null) && $expires > time() + 60) {
            return $credentials['access_token'];
        }
        $refresh = $credentials['refresh_token'] ?? null;
        if (! is_string($refresh) || $refresh === '') {
            throw new AccessRefused('No refresh token.');
        }
        $response = self::http()->asForm()->post($tokenUrl, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]);
        if (in_array($response->status(), [400, 401], true)) {
            throw new AccessRefused((string) ($response->json('error') ?? 'refresh refused'));
        }
        $response->throw();
        $tokens = self::tokens((array) $response->json(), $refresh);
        $save($tokens);

        return $tokens['access_token'];
    }

    /** Retries only what may pass a moment later: dropped connections, 429 and 5xx. */
    public static function http(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5)->acceptJson()->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
    }

    /**
     * @param  array<array-key, mixed>  $json
     * @return array{access_token: string, refresh_token: string|null, expires_at: int}
     */
    private static function tokens(array $json, ?string $previousRefresh): array
    {
        return [
            'access_token' => (string) $json['access_token'],
            // Providers may or may not rotate the refresh token.
            'refresh_token' => is_string($json['refresh_token'] ?? null) ? $json['refresh_token'] : $previousRefresh,
            'expires_at' => time() + (int) ($json['expires_in'] ?? 3600),
        ];
    }
}
