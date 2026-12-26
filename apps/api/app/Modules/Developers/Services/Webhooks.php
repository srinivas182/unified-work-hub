<?php

declare(strict_types=1);

namespace App\Modules\Developers\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Developers\Jobs\DeliverEvent;
use App\Modules\Developers\Models\EventDelivery;
use App\Modules\Developers\Models\WebhookEndpoint;
use App\Modules\Developers\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use App\Support\Security\PublicHost;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Signed webhooks for the public API (Sprint 45B, ADR-0128). The same scheme
 * as supplier updates (ADR-0057): `Uwh-Signature: t=<unix>,v1=<hex
 * HMAC-SHA256 of "t.body">`, a v1 for the old secret for 24 hours after a
 * change, `Uwh-Event-Id` for de-duplication. Payloads are thin (ids and
 * status only, POPIA): the partner fetches details with its key.
 */
final readonly class Webhooks
{
    /** Event type => plain label. */
    public const EVENTS = [
        'job.created' => 'A job was created',
        'job.status_changed' => 'A job moved to another status',
        'job.closed' => 'A job was closed',
        'invoice.issued' => 'An invoice or credit note was issued',
        'payment.received' => 'A payment was recorded on an invoice',
        'quote.accepted' => 'A client accepted a quote',
    ];

    /** After this many failed deliveries in a row the webhook is paused and the owner can turn it back on. */
    public const PAUSE_AFTER = 20;

    /** Days the delivery log is kept. */
    public const KEEP_DAYS = 30;

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private ModuleSwitches $switches,
        private TenantContextManager $tenancy,
        private AuditTrail $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(string $companyId): array
    {
        $this->authorise($companyId);

        return array_values(WebhookEndpoint::query()->where('company_id', $companyId)->latest()->get()->map(fn (WebhookEndpoint $e): array => $this->present($e))->all());
    }

    /**
     * Adds a webhook; the signing secret is in the answer once.
     *
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function add(string $companyId, string $url, array $events, ?string $description): array
    {
        $this->authorise($companyId);
        $this->checkUrl($url);
        $events = $this->checkEvents($events);
        if (WebhookEndpoint::query()->where('company_id', $companyId)->count() >= 10) {
            throw new ProblemException(422, 'too-many-webhooks', 'Ten webhooks at most', 'Remove a webhook you no longer use first.');
        }
        $secret = self::newSecret();
        $endpoint = WebhookEndpoint::query()->create(['company_id' => $companyId, 'url' => $url, 'events' => $events, 'description' => $description,
            'secret_enc' => Crypt::encryptString($secret), 'created_by' => $this->auth->guard()->id()]);
        $this->audit->record('developers.webhook.added', 'webhook', $endpoint->id, $companyId, ['after' => ['url' => $url, 'events' => $events]]);

        return [...$this->present($endpoint), 'secret' => $secret];
    }

    /**
     * @param  array{url?: string, events?: list<string>, description?: string|null, active?: bool}  $changes
     * @return array<string, mixed>
     */
    public function change(string $endpointId, array $changes): array
    {
        $endpoint = $this->find($endpointId);
        if (isset($changes['url'])) {
            $this->checkUrl($changes['url']);
        }
        if (isset($changes['events'])) {
            $changes['events'] = $this->checkEvents($changes['events']);
        }
        $fill = array_intersect_key($changes, array_flip(['url', 'events', 'description', 'active']));
        if (($changes['active'] ?? false) === true) {
            $fill += ['failures' => 0, 'paused_reason' => null];
        }
        $endpoint->forceFill($fill)->save();
        $this->audit->record('developers.webhook.changed', 'webhook', $endpoint->id, $endpoint->company_id, ['after' => array_diff_key($fill, ['failures' => 1, 'paused_reason' => 1])]);

        return $this->present($endpoint);
    }

    public function remove(string $endpointId): void
    {
        $endpoint = $this->find($endpointId);
        EventDelivery::query()->where('endpoint_id', $endpoint->id)->delete();
        $endpoint->delete();
        $this->audit->record('developers.webhook.removed', 'webhook', $endpoint->id, $endpoint->company_id, ['before' => ['url' => $endpoint->url]]);
    }

    /**
     * A new signing secret; the old one keeps working for 24 hours.
     *
     * @return array<string, mixed>
     */
    public function rotate(string $endpointId): array
    {
        $endpoint = $this->find($endpointId);
        $secret = self::newSecret();
        $endpoint->forceFill(['old_secret_enc' => $endpoint->secret_enc, 'old_secret_until' => Carbon::now()->addDay(), 'secret_enc' => Crypt::encryptString($secret)])->save();
        $this->audit->record('developers.webhook.secret', 'webhook', $endpoint->id, $endpoint->company_id);

        return [...$this->present($endpoint), 'secret' => $secret];
    }

    /**
     * Sends a `ping` now and says what happened.
     *
     * @return array<string, mixed>
     */
    public function test(string $endpointId): array
    {
        $endpoint = $this->find($endpointId);
        $delivery = $this->record($endpoint, 'ping', ['object' => 'ping', 'message' => 'Hello from Unified Work Hub. Your webhook works.']);
        $this->send($delivery);

        return $this->presentDelivery($delivery->refresh());
    }

    /** @return list<array<string, mixed>> */
    public function deliveries(string $endpointId): array
    {
        $endpoint = $this->find($endpointId);

        return array_values(EventDelivery::query()->where('endpoint_id', $endpoint->id)->latest()->limit(50)->get()->map(fn (EventDelivery $d): array => $this->presentDelivery($d))->all());
    }

    /** @return array<string, mixed> */
    public function resend(string $deliveryId): array
    {
        $delivery = EventDelivery::query()->find($deliveryId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That delivery isn’t in the log any more.');
        $this->find($delivery->endpoint_id);
        $delivery->forceFill(['status' => 'pending'])->save();
        $this->send($delivery);

        return $this->presentDelivery($delivery->refresh());
    }

    /**
     * Queues an event for every active webhook of the company that wants it.
     * Called from domain event listeners, in any workspace context.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatch(string $groupId, string $companyId, string $event, array $data): void
    {
        $this->tenancy->run(new TenantContext($groupId, [$companyId]), function () use ($companyId, $event, $data): void {
            if (! $this->switches->isOn('developers', $companyId)) {
                return;
            }
            $endpoints = WebhookEndpoint::query()->where('company_id', $companyId)->where('active', true)->whereJsonContains('events', $event)->get();
            foreach ($endpoints as $endpoint) {
                $delivery = $this->record($endpoint, $event, $data);
                DeliverEvent::dispatch($delivery->group_id, $delivery->company_id, $delivery->id)->afterCommit();
            }
        });
    }

    /** Sends one delivery now; returns whether it arrived. Call inside the workspace's context. */
    public function send(EventDelivery $delivery): bool
    {
        $endpoint = WebhookEndpoint::query()->find($delivery->endpoint_id);
        if (! $endpoint instanceof WebhookEndpoint || (! $endpoint->active && $delivery->event !== 'ping')) {
            $delivery->forceFill(['status' => 'failed', 'last_error' => 'The webhook is off.'])->save();

            return true; // nothing more to try
        }
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $old = $endpoint->old_secret_enc !== null && $endpoint->old_secret_until?->isFuture() ? Crypt::decryptString($endpoint->old_secret_enc) : null;
        $error = self::urlProblem($endpoint->url);
        $code = null;
        if ($error === null) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'UnifiedWorkHub-Webhooks/1',
                    'Uwh-Event-Id' => $delivery->id,
                    'Uwh-Event-Type' => $delivery->event,
                    'Uwh-Signature' => self::signature($body, Carbon::now()->getTimestamp(), Crypt::decryptString($endpoint->secret_enc), $old),
                ])->withOptions(['allow_redirects' => false, ...(PublicHost::pinned($endpoint->url, [443, 8443]) ?? throw new \RuntimeException('Address refused.'))])->timeout(10)->withBody($body, 'application/json')->post($endpoint->url);
                $code = $response->status();
                $error = $response->successful() ? null : "Their system answered {$code}.";
            } catch (\Throwable) {
                $error = 'We couldn’t reach their system.';
            }
        }
        $delivery->forceFill(['attempts' => $delivery->attempts + 1, 'last_code' => $code, 'last_error' => $error,
            'status' => $error === null ? 'delivered' : 'pending', 'delivered_at' => $error === null ? Carbon::now() : null])->save();
        if ($delivery->event !== 'ping') {
            $endpoint->forceFill(['failures' => $error === null ? 0 : $endpoint->failures + 1])->save();
            if ($error !== null && $endpoint->failures >= self::PAUSE_AFTER) {
                $endpoint->forceFill(['active' => false, 'paused_reason' => 'Paused after '.self::PAUSE_AFTER.' deliveries in a row didn’t arrive. Fix their system, then turn it back on.'])->save();
            }
        }

        return $error === null;
    }

    /** The signature header for a body at a time, with every secret still valid. */
    public static function signature(string $body, int $time, string $secret, ?string $oldSecret = null): string
    {
        $parts = ["t={$time}", 'v1='.hash_hmac('sha256', "{$time}.{$body}", $secret)];
        if ($oldSecret !== null) {
            $parts[] = 'v1='.hash_hmac('sha256', "{$time}.{$body}", $oldSecret);
        }

        return implode(',', $parts);
    }

    /** A plain-language problem with a webhook address, or null when it's fine. */
    public static function urlProblem(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return 'Use an https address, like https://erp.yourcompany.co.za/uwh-events.';
        }

        return PublicHost::problem($parts['host'], (int) ($parts['port'] ?? 443), [443, 8443]);
    }

    /** @param array<string, mixed> $data */
    private function record(WebhookEndpoint $endpoint, string $event, array $data): EventDelivery
    {
        EventDelivery::query()->where('endpoint_id', $endpoint->id)->where('created_at', '<', Carbon::now()->subDays(self::KEEP_DAYS))->delete();
        $delivery = EventDelivery::query()->create(['company_id' => $endpoint->company_id, 'endpoint_id' => $endpoint->id, 'event' => $event, 'payload' => []]);
        $delivery->forceFill(['payload' => ['id' => $delivery->id, 'type' => $event, 'created' => Carbon::now()->getTimestamp(), 'company_id' => $endpoint->company_id, 'data' => $data]])->save();

        return $delivery;
    }

    private function find(string $endpointId): WebhookEndpoint
    {
        $endpoint = WebhookEndpoint::query()->find($endpointId) ?? throw new ProblemException(404, 'not-found', 'Webhook not found', 'That webhook doesn’t exist or isn’t yours to change.');
        $this->authorise($endpoint->company_id);

        return $endpoint;
    }

    private function checkUrl(string $url): void
    {
        $problem = self::urlProblem($url);
        if ($problem !== null) {
            throw new ProblemException(422, 'bad-url', 'Check the address', $problem);
        }
    }

    /**
     * @param  list<string>  $events
     * @return list<string>
     */
    private function checkEvents(array $events): array
    {
        $events = array_values(array_unique($events));
        if ($events === [] || array_diff($events, array_keys(self::EVENTS)) !== []) {
            throw new ProblemException(422, 'bad-events', 'Choose the events', 'Pick one or more of: '.implode(', ', array_keys(self::EVENTS)).'.');
        }

        return $events;
    }

    private function authorise(string $companyId): void
    {
        if (! in_array($companyId, $this->access->companiesWhere(Permissions::MANAGE), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only an owner or admin of this company can manage its API keys and webhooks.');
        }
    }

    private static function newSecret(): string
    {
        return 'whsec_'.Str::random(32);
    }

    /** @return array<string, mixed> */
    private function present(WebhookEndpoint $e): array
    {
        $last = EventDelivery::query()->where('endpoint_id', $e->id)->latest()->first();

        return ['id' => $e->id, 'company_id' => $e->company_id, 'url' => $e->url, 'description' => $e->description, 'events' => $e->events, 'active' => $e->active,
            'paused_reason' => $e->paused_reason, 'failures' => $e->failures, 'old_secret_until' => $e->old_secret_until?->isFuture() ? $e->old_secret_until->toIso8601String() : null,
            'created_at' => $e->created_at->toIso8601String(), 'last_delivery' => $last !== null ? $this->presentDelivery($last) : null];
    }

    /** @return array<string, mixed> */
    private function presentDelivery(EventDelivery $d): array
    {
        return ['id' => $d->id, 'event' => $d->event, 'status' => $d->status, 'attempts' => $d->attempts, 'last_code' => $d->last_code, 'last_error' => $d->last_error,
            'created_at' => $d->created_at->toIso8601String(), 'delivered_at' => $d->delivered_at?->toIso8601String(), 'payload' => $d->payload];
    }
}
