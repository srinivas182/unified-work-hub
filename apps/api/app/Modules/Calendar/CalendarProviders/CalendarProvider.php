<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use App\Modules\Calendar\Models\CalendarConnection;
use App\Support\OAuth\AccessRefused;
use App\Support\OAuth\OAuthTokens;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Outlook (Microsoft Graph) or Google Calendar, connected by the person
 * themselves (delegated access to their own calendar only).
 */
abstract class CalendarProvider
{
    abstract public function key(): string;

    abstract public function authorizationUrl(string $state): string;

    /** @return array{address: string, credentials: array<string, mixed>} */
    abstract public function connect(string $code): array;

    /** Creates or updates the event; returns its id in their calendar. */
    abstract public function upsert(CalendarConnection $connection, ?string $externalId, EventPayload $event): string;

    abstract public function delete(CalendarConnection $connection, string $externalId): void;

    abstract public function changes(CalendarConnection $connection): ChangeBatch;

    abstract protected function tokenUrl(): string;

    abstract protected function clientId(): string;

    abstract protected function clientSecret(): string;

    public function configured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    protected function redirectUri(): string
    {
        return (string) config('uwh.calendar.oauth_redirect');
    }

    /** @return array<string, mixed> */
    protected function exchange(string $code): array
    {
        return OAuthTokens::exchange($this->tokenUrl(), $this->clientId(), $this->clientSecret(), $this->redirectUri(), $code);
    }

    /** @throws AccessRefused */
    protected function api(CalendarConnection $connection): PendingRequest
    {
        $token = OAuthTokens::accessToken($connection->credentials ?? [], $this->tokenUrl(), $this->clientId(), $this->clientSecret(),
            function (array $tokens) use ($connection): void {
                $connection->forceFill(['credentials' => $tokens])->save();
            });

        return OAuthTokens::http()->withToken($token);
    }

    /** @throws AccessRefused */
    protected function check(Response $response): Response
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new AccessRefused('Access refused ('.$response->status().').');
        }

        return $response->throw();
    }
}
