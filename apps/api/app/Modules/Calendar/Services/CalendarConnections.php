<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Calendar\CalendarProviders\CalendarProviders;
use App\Modules\Calendar\Jobs\SyncCalendar;
use App\Modules\Calendar\Models\CalendarConnection;
use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Models\CalendarLink;
use App\Modules\Calendar\Models\SyncRoute;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\OAuth\OAuthRelay;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Connecting your own Outlook or Google calendar (same relay pattern as the inbox, ADR-0023). */
final readonly class CalendarConnections
{
    private const TTL_SECONDS = 900;

    public function __construct(
        private CalendarProviders $providers,
        private CalendarAccess $access,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private CalendarLinks $links,
        private AuditTrail $audit,
        private Cache $cache,
    ) {}

    public function mine(): ?CalendarConnection
    {
        return CalendarConnection::query()->where('user_id', $this->access->me())->first();
    }

    public function start(string $provider): string
    {
        if (! $this->access->isStaff()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Calendars are for your team.');
        }
        $p = $this->providers->get($provider);
        if (! $p->configured()) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', 'Connecting this calendar isn’t switched on for this workspace yet.');
        }
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $token = Str::random(40);
        $this->cache->put($this->key($token), ['group' => $group->id, 'user' => $this->access->me(), 'provider' => $provider], self::TTL_SECONDS);

        return $p->authorizationUrl("{$group->slug}~{$token}");
    }

    /** @param array<array-key, mixed> $query */
    public static function relayTarget(string $state, array $query): ?string
    {
        return OAuthRelay::target($state, $query, 'calendar/oauth/callback');
    }

    public function finish(string $state, ?string $code, ?string $error): string
    {
        $token = explode('~', $state, 2)[1] ?? '';
        $pending = $token !== '' ? $this->cache->pull($this->key($token)) : null;
        $context = $this->tenancy->current();
        if (! is_array($pending) || $context === null || $pending['group'] !== $context->groupId || $pending['user'] !== $this->access->me()) {
            return $this->links->settings(['connect' => 'expired']);
        }
        if ($error !== null || $code === null) {
            return $this->links->settings(['connect' => 'cancelled']);
        }
        try {
            $connected = $this->providers->get((string) $pending['provider'])->connect($code);
        } catch (\Throwable $e) {
            report($e);

            return $this->links->settings(['connect' => 'failed']);
        }
        $me = $this->access->me();
        $connection = DB::transaction(function () use ($pending, $connected, $me): CalendarConnection {
            // One calendar per person: connecting another replaces it.
            $old = CalendarConnection::query()->where('user_id', $me)->first();
            if ($old !== null && $old->provider !== $pending['provider']) {
                $this->forget($old);
            }
            $connection = CalendarConnection::query()->updateOrCreate(['user_id' => $me, 'provider' => (string) $pending['provider']], [
                'address' => $connected['address'], 'credentials' => $connected['credentials'], 'status' => 'active', 'last_error' => null, 'sync_cursor' => null,
            ]);
            SyncRoute::query()->updateOrCreate(['connection_id' => $connection->id], ['group_id' => $connection->group_id, 'user_id' => $me]);
            $this->audit->record('calendar.connection.connected', 'calendar_connection', $connection->id, null, ['after' => ['provider' => $pending['provider']]]);

            return $connection;
        });
        SyncCalendar::dispatch($connection->group_id, $me, $connection->id);

        return $this->links->settings(['connect' => 'done']);
    }

    public function setDeadlines(bool $on): CalendarConnection
    {
        $connection = $this->mine() ?? throw new ProblemException(404, 'not-found', 'Not connected', 'Connect a calendar first.');
        $connection->forceFill(['sync_deadlines' => $on])->save();

        return $connection;
    }

    /** Disconnects; entries we put in their calendar are removed there too (best effort). */
    public function disconnect(): void
    {
        $connection = $this->mine() ?? throw new ProblemException(404, 'not-found', 'Not connected', 'No calendar is connected.');
        $provider = $this->providers->get($connection->provider);
        foreach (CalendarLink::query()->where('connection_id', $connection->id)->whereNotNull('fingerprint')->get() as $link) {
            try {
                $provider->delete($connection, $link->external_id);
            } catch (\Throwable) {
                // already gone or access removed: nothing to clean up
            }
        }
        DB::transaction(fn () => $this->forget($connection));
        $this->audit->record('calendar.connection.disconnected', 'calendar_connection', $connection->id);
    }

    private function forget(CalendarConnection $connection): void
    {
        $eventIds = CalendarLink::query()->where('connection_id', $connection->id)->whereNotNull('event_id')->pluck('event_id')->all();
        CalendarEvent::query()->whereIn('id', $eventIds)->where('kind', 'external')->delete();
        SyncRoute::query()->whereKey($connection->id)->delete();
        $connection->delete();
    }

    private function key(string $token): string
    {
        return 'calendar-oauth:'.hash('sha256', $token);
    }
}
