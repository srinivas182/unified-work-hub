<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Delivers email sent to a forwarding address ({slug}.{token}@in.…). The edge
 * has already routed it to this cell by the slug; the token finds the mailbox.
 * Unknown or switched-off addresses are refused so the sender gets a bounce.
 */
final readonly class InboundRouter
{
    public function __construct(private TenantContextManager $tenancy, private InboundMail $inbound) {}

    public function deliver(string $recipient, string $raw): void
    {
        $domain = '@'.strtolower((string) config('uwh.inbox.inbound_domain'));
        $recipient = strtolower(trim($recipient));
        if (! str_ends_with($recipient, $domain)) {
            throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
        }
        $local = substr($recipient, 0, -strlen($domain));
        $token = str_contains($local, '.') ? substr($local, strrpos($local, '.') + 1) : '';
        $route = $token !== '' && preg_match('/^[a-z0-9]{12}$/', $token) === 1 ? InboxRoute::query()->find("fwd:{$token}") : null;
        if ($route === null) {
            throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
        }

        $context = new TenantContext($route->group_id, $route->company_id !== null ? [$route->company_id] : []);
        $this->tenancy->run($context, function () use ($route, $recipient, $raw): void {
            $mailbox = Mailbox::query()->find($route->mailbox_id);
            if ($mailbox === null || $mailbox->address !== $recipient) {
                throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
            }
            if ($mailbox->status !== Mailbox::STATUS_ACTIVE) {
                throw new ProblemException(410, 'mailbox-paused', 'Not receiving', 'This address isn’t receiving email right now.');
            }
            $this->inbound->receive($mailbox, $raw);
        });
    }
}
