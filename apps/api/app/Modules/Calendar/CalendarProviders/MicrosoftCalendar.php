<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use App\Modules\Calendar\Models\CalendarConnection;
use App\Support\OAuth\OAuthTokens;
use Carbon\CarbonImmutable;

/** Outlook / Microsoft 365 calendar through Microsoft Graph. */
final class MicrosoftCalendar extends CalendarProvider
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const SCOPES = 'offline_access openid email User.Read Calendars.ReadWrite';

    public function key(): string
    {
        return 'microsoft';
    }

    public function authorizationUrl(string $state): string
    {
        return $this->authority().'/authorize?'.http_build_query([
            'client_id' => $this->clientId(),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'response_mode' => 'query',
            'scope' => self::SCOPES,
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $me = OAuthTokens::http()->withToken((string) $credentials['access_token'])->get(self::GRAPH.'/me', ['$select' => 'mail,userPrincipalName'])->throw();

        return ['address' => strtolower((string) ($me->json('mail') ?? $me->json('userPrincipalName'))), 'credentials' => $credentials];
    }

    public function upsert(CalendarConnection $connection, ?string $externalId, EventPayload $event): string
    {
        $body = [
            'subject' => $event->title,
            'body' => ['contentType' => 'text', 'content' => $event->description],
            'start' => ['dateTime' => $event->startsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $event->endsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'isAllDay' => $event->allDay,
            'location' => ['displayName' => (string) $event->location],
            'showAs' => 'busy',
        ];
        if ($externalId !== null) {
            $response = $this->api($connection)->patch(self::GRAPH.'/me/events/'.rawurlencode($externalId), $body);
            if ($response->status() !== 404) {
                return (string) $this->check($response)->json('id', $externalId);
            }
        }

        return (string) $this->check($this->api($connection)->post(self::GRAPH.'/me/events', $body))->json('id');
    }

    public function delete(CalendarConnection $connection, string $externalId): void
    {
        $response = $this->api($connection)->delete(self::GRAPH.'/me/events/'.rawurlencode($externalId));
        if ($response->status() !== 404) {
            $this->check($response);
        }
    }

    public function changes(CalendarConnection $connection): ChangeBatch
    {
        $url = $connection->sync_cursor;
        if ($url === null || ! str_starts_with($url, self::GRAPH.'/')) {
            $url = self::GRAPH.'/me/calendarView/delta?'.http_build_query([
                'startDateTime' => now()->subDays((int) config('uwh.calendar.sync_past_days'))->utc()->format('Y-m-d\TH:i:s\Z'),
                'endDateTime' => now()->addDays((int) config('uwh.calendar.sync_future_days'))->utc()->format('Y-m-d\TH:i:s\Z'),
            ]);
        }
        $page = $this->check($this->api($connection)->withHeaders(['Prefer' => 'odata.maxpagesize=50, outlook.timezone="UTC"'])->get($url));
        $changes = [];
        foreach ((array) $page->json('value', []) as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null)) {
                continue;
            }
            if (isset($item['@removed']) || ($item['isCancelled'] ?? false) === true) {
                $changes[] = new ExternalChange($item['id'], true);

                continue;
            }
            $changes[] = new ExternalChange(
                $item['id'],
                false,
                isset($item['subject']) ? mb_substr((string) $item['subject'], 0, 200) : null,
                isset($item['start']['dateTime']) ? CarbonImmutable::parse((string) $item['start']['dateTime'], 'UTC') : null,
                isset($item['end']['dateTime']) ? CarbonImmutable::parse((string) $item['end']['dateTime'], 'UTC') : null,
                (bool) ($item['isAllDay'] ?? false),
                isset($item['location']['displayName']) ? mb_substr((string) $item['location']['displayName'], 0, 300) : null,
            );
        }
        $next = $page->json('@odata.nextLink');

        return new ChangeBatch($changes, is_string($next) ? $next : $page->json('@odata.deltaLink'), is_string($next));
    }

    protected function tokenUrl(): string
    {
        return $this->authority().'/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.microsoft.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.microsoft.client_secret');
    }

    private function authority(): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode((string) config('uwh.inbox.microsoft.tenant', 'common')).'/oauth2/v2.0';
    }
}
