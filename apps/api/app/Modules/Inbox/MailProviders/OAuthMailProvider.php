<?php

declare(strict_types=1);

namespace App\Modules\Inbox\MailProviders;

use App\Modules\Inbox\Models\Mailbox;
use App\Support\OAuth\AccessRefused;
use App\Support\OAuth\OAuthTokens;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Shared OAuth 2.0 plumbing for mailbox providers (token exchange and
 * refresh live in App\Support\OAuth). A refused refresh token marks the
 * mailbox for reconnection. Tokens live encrypted on the mailbox.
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
        return OAuthTokens::exchange($this->tokenUrl(), $this->clientId(), $this->clientSecret(), $this->redirectUri(), $code);
    }

    protected function accessToken(Mailbox $mailbox): string
    {
        try {
            return OAuthTokens::accessToken($mailbox->credentials ?? [], $this->tokenUrl(), $this->clientId(), $this->clientSecret(),
                function (array $tokens) use ($mailbox): void {
                    $mailbox->forceFill(['credentials' => $tokens])->save();
                });
        } catch (AccessRefused $e) {
            throw new MailboxNeedsReconnect($e->getMessage(), 0, $e);
        }
    }

    protected function http(): PendingRequest
    {
        return OAuthTokens::http();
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
