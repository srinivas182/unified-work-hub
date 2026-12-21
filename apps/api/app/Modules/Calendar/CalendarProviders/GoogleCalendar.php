<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use App\Modules\Calendar\Models\CalendarConnection;
use App\Support\OAuth\OAuthTokens;
use Carbon\CarbonImmutable;

/** Google Calendar (the person's primary calendar). */
final class GoogleCalendar extends CalendarProvider
{
    private const API = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    private const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.events';

    public function key(): string
    {
        return 'google';
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId(),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'scope' => self::SCOPES,
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $info = OAuthTokens::http()->withToken((string) $credentials['access_token'])->get('https://openidconnect.googleapis.com/v1/userinfo')->throw();

        return ['address' => strtolower((string) $info->json('email')), 'credentials' => $credentials];
    }

    public function upsert(CalendarConnection $connection, ?string $externalId, EventPayload $event): string
    {
        $body = [
            'summary' => $event->title,
            'description' => $event->description,
            'location' => (string) $event->location,
            'start' => $event->allDay ? ['date' => $event->startsAt->utc()->toDateString()] : ['dateTime' => $event->startsAt->utc()->toIso8601ZuluString()],
            'end' => $event->allDay ? ['date' => $event->endsAt->utc()->toDateString()] : ['dateTime' => $event->endsAt->utc()->toIso8601ZuluString()],
        ];
        if ($externalId !== null) {
            $response = $this->api($connection)->patch(self::API.'/'.rawurlencode($externalId), $body);
            if (! in_array($response->status(), [404, 410], true)) {
                return (string) $this->check($response)->json('id', $externalId);
            }
        }

        return (string) $this->check($this->api($connection)->post(self::API, $body))->json('id');
    }

    public function delete(CalendarConnection $connection, string $externalId): void
    {
        $response = $this->api($connection)->delete(self::API.'/'.rawurlencode($externalId));
        if (! in_array($response->status(), [404, 410], true)) {
            $this->check($response);
        }
    }

    public function changes(CalendarConnection $connection): ChangeBatch
    {
        [$sync, $page] = array_pad(explode('|', (string) $connection->sync_cursor, 2), 2, null);
        $query = array_filter(['pageToken' => $page, 'maxResults' => 100, 'singleEvents' => 'true', 'showDeleted' => 'true']);
        if ($sync !== null && $sync !== '') {
            $query['syncToken'] = $sync;
        } else {
            $query['timeMin'] = now()->subDays((int) config('uwh.calendar.sync_past_days'))->utc()->toIso8601ZuluString();
        }
        $response = $this->api($connection)->get(self::API, $query);
        if ($response->status() === 410) {
            $connection->forceFill(['sync_cursor' => null])->save(); // token too old: start again

            return new ChangeBatch([], null, true);
        }
        $this->check($response);
        $changes = [];
        foreach ((array) $response->json('items', []) as $item) {
            if (! is_string($item['id'] ?? null)) {
                continue;
            }
            if (($item['status'] ?? '') === 'cancelled') {
                $changes[] = new ExternalChange($item['id'], true);

                continue;
            }
            $allDay = isset($item['start']['date']);
            $changes[] = new ExternalChange(
                $item['id'],
                false,
                isset($item['summary']) ? mb_substr((string) $item['summary'], 0, 200) : null,
                CarbonImmutable::parse((string) ($item['start']['dateTime'] ?? $item['start']['date'] ?? 'now'))->utc(),
                CarbonImmutable::parse((string) ($item['end']['dateTime'] ?? $item['end']['date'] ?? 'now'))->utc(),
                $allDay,
                isset($item['location']) ? mb_substr((string) $item['location'], 0, 300) : null,
            );
        }
        $next = $response->json('nextPageToken');
        $syncToken = $response->json('nextSyncToken');

        return new ChangeBatch(
            $changes,
            is_string($next) ? ((string) $sync).'|'.$next : (is_string($syncToken) ? $syncToken : $connection->sync_cursor),
            is_string($next),
        );
    }

    protected function tokenUrl(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.google.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.google.client_secret');
    }
}
