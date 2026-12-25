<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Listeners;

use App\Modules\Buddy\Models\BuddySetting;
use App\Modules\Identity\Contracts\ActingTokens;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Support\Tenancy\EdgeTenantHeader;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Request;

/**
 * My Buddy on WhatsApp (Sprint 47B-3, ADR-0138). When a company has switched
 * it on, a message from a staff member's own verified number to the
 * company's WhatsApp number goes to the assistant. It acts as them through
 * the normal API with a sign-in that lasts minutes, and replies on WhatsApp;
 * a drafted change waits for "YES".
 */
final class BuddyOnWhatsApp implements ShouldQueue
{
    /** The leave module answers these itself (Sprint 26B). */
    private const LEFT_TO_LEAVE = '/^\s*(my\s+)?(leave|balance)\s*\??\s*$/i';

    public function __construct(
        private readonly TenantContextManager $tenancy,
        private readonly Organisations $organisations,
        private readonly StaffDirectory $staff,
        private readonly ClientMessages $messages,
        private readonly WhatsAppActions $whatsapp,
        private readonly ActingTokens $tokens,
        private readonly Kernel $kernel,
    ) {}

    public function handle(MessageReceived $e): void
    {
        if ($e->channel !== 'whatsapp' || $e->companyId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $found = $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): ?array {
            $msg = $this->messages->inboundWhatsApp($e->messageId);
            if ($msg === null || trim($msg['body']) === '' || preg_match(self::LEFT_TO_LEAVE, $msg['body']) === 1) {
                return null;
            }
            $on = BuddySetting::query()->where('company_id', $e->companyId)->value('whatsapp') ?? BuddySetting::query()->whereNull('company_id')->value('whatsapp');
            $person = $on === true ? $this->staff->forPhone($msg['phone'], $e->companyId) : null;
            if ($person === null || $person->userId === null) {
                return null; // a customer, or Buddy isn't on WhatsApp here: the inbox handles it as usual
            }
            $host = $this->organisations->companyHost((string) $e->companyId) ?? $this->organisations->currentGroup()?->primaryHost;

            return is_string($host) && $host !== '' ? ['phone' => $msg['phone'], 'body' => $msg['body'], 'user' => $person->userId, 'host' => $host] : null;
        });
        if ($found === null) {
            return;
        }

        $token = $this->tokens->issue($found['user'], $e->groupId);
        if ($token === null) {
            return;
        }
        $previous = app()->bound('request') ? app('request') : null;
        try {
            $request = Request::create('https://'.$found['host'].'/api/v1/buddy/messages', 'POST', [], [], [], ['HTTPS' => 'on'],
                (string) json_encode(['text' => mb_substr($found['body'], 0, 2000), 'company_id' => $e->companyId, 'channel' => 'whatsapp']));
            $request->headers->set('Authorization', 'Bearer '.$token);
            $request->headers->set('Accept', 'application/json');
            $request->headers->set('Content-Type', 'application/json');
            $key = config('uwh.edge.key');
            if (is_string($key) && $key !== '') {
                $request->headers->set('X-UWH-Tenant', EdgeTenantHeader::sign($e->groupId, $found['host'], (string) config('uwh.cell'), time() + 300, $key));
            }
            app('auth')->forgetGuards(); // sign in only as this person, with this token
            $response = $this->kernel->handle($request);
            $data = json_decode((string) $response->getContent(), true);
        } finally {
            $this->tokens->revoke($token);
            app('auth')->forgetGuards(); // and never leave them signed in afterwards
            if ($previous !== null) {
                app()->instance('request', $previous);
            }
        }
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e, $found, $data): void {
            $this->whatsapp->reply($e->companyId, $found['phone'], self::replyText(is_array($data) ? $data : []));
        });
    }

    /** @param array<string, mixed> $data */
    private static function replyText(array $data): string
    {
        $messages = is_array($data['data']['messages'] ?? null) ? $data['data']['messages'] : [];
        $last = null;
        foreach (array_reverse($messages) as $m) {
            if (is_array($m) && ($m['role'] ?? null) === 'buddy') {
                $last = $m;
                break;
            }
        }
        if ($last === null) {
            return is_string($data['detail'] ?? null) ? $data['detail'] : 'Sorry, I couldn’t do that just now. Please try again in the app.';
        }
        $text = (string) $last['text'];
        $plan = $last['plan'] ?? null;
        if (is_array($plan) && ($plan['status'] ?? null) === 'waiting') {
            $steps = array_map(fn (mixed $s): string => '• '.(is_array($s) ? (string) ($s['summary'] ?? '') : ''), is_array($plan['steps'] ?? null) ? $plan['steps'] : []);
            $text .= "\n".implode("\n", $steps)."\n\nReply YES to go ahead, or NO.";
        }

        return mb_substr($text, 0, 1500);
    }
}
