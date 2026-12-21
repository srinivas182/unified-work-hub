<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Jobs\SyncMailbox;
use App\Modules\Inbox\MailProviders\MailProviders;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Connecting a Microsoft 365 or Google mailbox (OAuth 2.0 authorisation code).
 *
 * Microsoft and Google send the browser back to one registered address on
 * the shared app host. The state is "{workspace slug}~{random token}"; the
 * relay there only bounces the browser to that workspace's own address. The
 * workspace then checks the token was issued by it, to the same signed-in
 * person, less than 15 minutes ago, and only once.
 */
final readonly class MailboxConnections
{
    private const TTL_SECONDS = 900;

    public function __construct(
        private MailProviders $providers,
        private Mailboxes $mailboxes,
        private InboxAccess $access,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private InboxLinks $links,
        private Cache $cache,
    ) {}

    public function start(string $provider, ?string $companyId, string $name): string
    {
        $this->mailboxes->assertManage($companyId);
        $mail = $this->providers->get($provider);
        if (! $mail->configured()) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', 'Connecting this kind of mailbox isn’t switched on for this workspace yet. Use a forwarding address for now.');
        }
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $token = Str::random(40);
        $this->cache->put($this->key($token), [
            'group' => $group->id,
            'user' => $this->access->userId(),
            'company' => $companyId,
            'provider' => $provider,
            'name' => $name,
        ], self::TTL_SECONDS);

        return $mail->authorizationUrl("{$group->slug}~{$token}");
    }

    /**
     * Where the shared relay sends the browser: the workspace that started the connection.
     *
     * @param  array<array-key, mixed>  $query
     */
    public static function relayTarget(string $state, array $query): ?string
    {
        if (preg_match('/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)~[A-Za-z0-9]{40}$/', $state, $m) !== 1) {
            return null;
        }
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');
        $host = $m[1].'.'.config('uwh.platform_domain');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '').'/api/v1/inbox/oauth/callback?'.http_build_query(array_filter([
            'state' => $state,
            'code' => is_string($query['code'] ?? null) ? $query['code'] : null,
            'error' => is_string($query['error'] ?? null) ? mb_substr($query['error'], 0, 100) : null,
        ]));
    }

    /** Finishes the connection; returns the web page to show next. */
    public function finish(string $state, ?string $code, ?string $error): string
    {
        $token = explode('~', $state, 2)[1] ?? '';
        $pending = $token !== '' ? $this->cache->pull($this->key($token)) : null;
        $context = $this->tenancy->current();
        if (! is_array($pending) || $context === null || $pending['group'] !== $context->groupId || $pending['user'] !== $this->access->userId()) {
            return $this->links->settings(null, ['connect' => 'expired']);
        }
        $companyId = is_string($pending['company']) ? $pending['company'] : null;
        if ($error !== null || $code === null) {
            return $this->links->settings($companyId, ['connect' => 'cancelled']);
        }

        $this->mailboxes->assertManage($companyId);
        try {
            $connected = $this->providers->get((string) $pending['provider'])->connect($code);
        } catch (\Throwable $e) {
            report($e);

            return $this->links->settings($companyId, ['connect' => 'failed']);
        }
        if ($connected['address'] === '' || ! str_contains($connected['address'], '@')) {
            return $this->links->settings($companyId, ['connect' => 'failed']);
        }

        $mailbox = $this->mailboxes->saveConnected($companyId, (string) $pending['name'], (string) $pending['provider'], $connected['address'], $connected['credentials'], $this->access->userId());
        SyncMailbox::dispatch($mailbox->group_id, $mailbox->company_id, $mailbox->id);

        return $this->links->settings($companyId, ['connect' => 'done', 'mailbox' => $mailbox->id]);
    }

    private function key(string $token): string
    {
        return 'inbox-oauth:'.hash('sha256', $token);
    }
}
