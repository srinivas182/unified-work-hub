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
