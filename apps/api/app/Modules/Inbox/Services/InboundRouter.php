<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\InboundEmail;
use App\Modules\Inbox\Contracts\InboundMailHandler;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;

/**
 * Delivers email sent to a forwarding address ({slug}.{token}@in.…). The edge
 * has already routed it to this cell by the slug; the token finds the mailbox.
 * Unknown or switched-off addresses are refused so the sender gets a bounce.
 */
final readonly class InboundRouter
{
    /** @param iterable<mixed> $handlers modules' own addresses (InboundMailHandler::TAG) */
    public function __construct(
        private TenantContextManager $tenancy,
        private InboundMail $inbound,
        private InboxContext $contexts,
        private MailParser $parser,
        private iterable $handlers = [],
    ) {}

    public function deliver(string $recipient, string $raw): void
    {
        $domain = '@'.strtolower((string) config('uwh.inbox.inbound_domain'));
        $recipient = strtolower(trim($recipient));
        if (! str_ends_with($recipient, $domain)) {
            throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
        }
        $local = substr($recipient, 0, -strlen($domain));
        // Sprint 57D: readable addresses (gatsheni-holdings@, ekasi-it-solutions-support@) by the whole local part.
        $readable = preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $local) === 1 ? InboxRoute::query()->find(ReadableAddresses::KEY.$local) : null;
        $token = $readable === null && str_contains($local, '.') ? substr($local, strrpos($local, '.') + 1) : '';
        $route = $readable ?? ($token !== '' && preg_match('/^[a-z0-9]{12}$/', $token) === 1 ? InboxRoute::query()->find("fwd:{$token}") : null);
        if ($route === null && $token !== '' && preg_match('/^[a-z0-9]{12}$/', $token) === 1) {
            foreach ($this->handlers as $handler) {
                if ($handler instanceof InboundMailHandler && $handler->handles($token)) {
                    $e = $this->parser->parse($raw);
                    $handler->receive($token, $recipient, new InboundEmail($e->messageId, $e->inReplyTo, $e->references, $e->fromEmail, $e->fromName, $e->subject,
                        $e->text, $e->attachments, $e->automated));

                    return;
                }
            }
        }
        if ($route === null) {
            throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
        }

        $context = $this->contexts->for($route->group_id, $route->company_id);
        $this->tenancy->run($context, function () use ($route, $recipient, $raw, $readable, $token): void {
            $mailbox = Mailbox::query()->find($route->mailbox_id);
            // A mailbox that moved to a readable address still takes mail at its old token address.
            $matches = $readable !== null || ($mailbox !== null && ($mailbox->address === $recipient || str_ends_with($recipient, '.'.$token.'@'.strtolower((string) config('uwh.inbox.inbound_domain')))));
            if ($mailbox === null || ! $matches) {
                throw new ProblemException(404, 'unknown-address', 'Unknown address', 'Nobody receives email at this address.');
            }
            if ($mailbox->status !== Mailbox::STATUS_ACTIVE) {
                throw new ProblemException(410, 'mailbox-paused', 'Not receiving', 'This address isn’t receiving email right now.');
            }
            $this->inbound->receive($mailbox, $raw);
        });
    }
}
