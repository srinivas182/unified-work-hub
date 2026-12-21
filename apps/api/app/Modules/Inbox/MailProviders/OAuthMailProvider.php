<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Models\Mailbox;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Shared OAuth 2.0 plumbing: authorisation-code exchange, refreshing access
 * tokens before they expire, and marking a mailbox for reconnection when the
 * provider refuses our refresh token. Tokens live encrypted on the mailbox.
 */
abstract class OAuthMailProvider implements MailProvider
{
    abstract protected function tokenUrl(): string;

    abstract protected function clientId(): string;

    abstract protected function clientSecret(): string;

    public function configured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    protected function redirectUri(): string
    {
        return (string) config('uwh.inbox.oauth_redirect');
    }

    /** @return array<string, mixed> */
    protected function exchange(string $code): array
    {
        $response = $this->http()->asForm()->post($this->tokenUrl(), [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
        ]);
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new \RuntimeException('The provider did not accept the connection.');
        }

        return $this->tokens($response->json(), null);
    }

    protected function accessToken(Mailbox $mailbox): string
    {
        $credentials = $mailbox->credentials ?? [];
        $expires = (int) ($credentials['expires_at'] ?? 0);
        if (is_string($credentials['access_token'] ?? null) && $expires > time() + 60) {
            return $credentials['access_token'];
        }
        $refresh = $credentials['refresh_token'] ?? null;
        if (! is_string($refresh) || $refresh === '') {
            throw new MailboxNeedsReconnect('No refresh token.');
        }

        $response = $this->http()->asForm()->post($this->tokenUrl(), [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
        ]);
        if (in_array($response->status(), [400, 401], true)) {
            throw new MailboxNeedsReconnect((string) ($response->json('error') ?? 'refresh refused'));
        }
        $response->throw();

        $tokens = $this->tokens($response->json(), $refresh);
        $mailbox->forceFill(['credentials' => $tokens])->save();

        return (string) $tokens['access_token'];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function tokens(array $json, ?string $previousRefresh): array
    {
        return [
            'access_token' => (string) $json['access_token'],
            // Providers may or may not rotate the refresh token.
            'refresh_token' => is_string($json['refresh_token'] ?? null) ? $json['refresh_token'] : $previousRefresh,
            'expires_at' => time() + (int) ($json['expires_in'] ?? 3600),
        ];
    }

    protected function http(): PendingRequest
    {
        // Retry only what may pass a moment later: dropped connections, 429 and 5xx.
        return Http::timeout(20)->connectTimeout(5)->acceptJson()->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
    }

    protected function api(Mailbox $mailbox): PendingRequest
    {
        return $this->http()->withToken($this->accessToken($mailbox));
    }

    /** @throws MailboxNeedsReconnect */
    protected function check(Response $response): Response
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new MailboxNeedsReconnect('Access refused ('.$response->status().').');
        }

        return $response->throw();
    }
}
