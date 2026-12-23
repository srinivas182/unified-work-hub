<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteEvent;
use App\Modules\Billing\Models\QuoteLink;
use App\Modules\Billing\Models\QuoteMessage;
use App\Modules\Billing\Notifications\QuoteNews;
use App\Modules\Billing\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Approval before sending, and sending a quote to the client by email (with
 * the PDF), WhatsApp (with Accept and Call me buttons) or a link to copy
 * (Sprint 22B, ADR-0047). A quote that has gone out can't be changed.
 */
final readonly class QuoteSending
{
    public const CHANNELS = ['email', 'whatsapp', 'link'];

    public function __construct(
        private BillingAccess $access,
        private Quotes $quotes,
        private BillingSettings $settings,
        private ApprovalRequests $approvals,
        private CompanyMail $mail,
        private WhatsAppActions $whatsapp,
        private Organisations $organisations,
        private People $people,
        private DocumentPdf $pdf,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * Sends a quote that reaches the company's limit for approval.
     *
     * @return array<string, mixed>
     */
    public function submit(string $id): array
    {
        $quote = $this->quotes->find($id);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t send this company’s quotes.');
        if ($quote->status !== Quote::DRAFT) {
            throw new ProblemException(409, 'conflict', 'Not a draft', 'Only a draft can be sent for approval.');
        }
        if (! Quotes::needsApproval($quote, $this->settings->for($quote->company_id))) {
            throw new ProblemException(409, 'conflict', 'No approval needed', 'This quote doesn’t need approval. Send it to the client.');
        }
        $this->assertReady($quote);
        $client = (string) ($quote->bill_to['name'] ?? 'no client yet');
        $requestId = $this->approvals->askFor(
            $quote->company_id, 'quote', "Quote {$quote->number} for {$client}", $quote->total_minor,
            trim(($quote->title ?? '').' · '.$client, ' ·'), null, $this->access->userId(), 'billing', $quote->id,
        );
        $quote->forceFill(['status' => Quote::AWAITING_APPROVAL, 'approval_request_id' => $requestId, 'lock_version' => $quote->lock_version + 1])->save();
        QuoteEvent::log($quote, 'submitted', ['total_minor' => $quote->total_minor], $this->access->userId());
        $this->audit->record('billing.quote.submitted', 'quote', $quote->id, $quote->company_id, ['after' => ['total_minor' => $quote->total_minor]]);

        return $this->quotes->present($quote);
    }

    /**
     * Sends the quote by email or WhatsApp, or makes a link to share. Each
     * time makes a new personal link; sending again (for example on another
     * channel) is fine.
     *
     * @return array{quote: array<string, mixed>, url: string}
     */
    public function send(string $id, string $channel, ?string $to, ?string $message): array
    {
        $quote = $this->quotes->find($id);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t send this company’s quotes.');
        $settings = $this->settings->for($quote->company_id);
        if ($quote->status === Quote::AWAITING_APPROVAL) {
            throw new ProblemException(409, 'conflict', 'Waiting for approval', 'This quote is waiting for approval. It can go out once it’s approved.');
        }
        if (in_array($quote->status, [Quote::ACCEPTED, Quote::DECLINED], true)) {
            throw new ProblemException(409, 'conflict', 'Already answered', 'The client has already answered this quote.');
        }
        if (Quotes::needsApproval($quote, $settings)) {
            throw new ProblemException(409, 'needs-approval', 'Needs approval first', 'Quotes of this size need approval before they go out. Send it for approval.');
        }
        $this->assertReady($quote);
        if ($channel === 'whatsapp' && ! $this->whatsapp->available($quote->company_id)) {
            throw new ProblemException(422, 'no-whatsapp', 'WhatsApp isn’t connected', 'Connect a WhatsApp number on the Integrations page first, or send the quote by email.');
        }

        $token = Str::random(48);
        $link = QuoteLink::query()->create(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'token_hash' => hash('sha256', $token),
            'channel' => $channel, 'recipient' => $to, 'created_by' => $this->access->userId()]);
        $url = $this->url($quote->company_id, $token);
        $brand = $this->organisations->mailBrand($quote->company_id);
        $client = (string) ($quote->bill_to['name'] ?? 'there');
        $total = 'R '.number_format($quote->total_minor / 100, 2, '.', ' ');

        if ($channel === 'email') {
            $company = $settings->legal_name ?? $brand->name;
            $this->mail->mailer($quote->company_id)->to((string) $to)->send(new DocumentEmail(
                'quote', "Quote {$quote->number} from {$company}", $company, $quote->number, $client,
                ["{$company} sent you quote {$quote->number} for {$total}."], $message, 'Open the quote', $url, $brand->toView()['color'],
                $this->pdf->quote($quote, $settings, ['name' => $brand->name, 'color' => $brand->toView()['color']]), $this->mail->from($quote->company_id),
            ));
        }
        if ($channel === 'whatsapp') {
            $body = "Hi {$client}, here’s quote {$quote->number} from {$brand->name} for {$total}.".($message !== null && trim($message) !== '' ? "\n\n".mb_substr(trim($message), 0, 500) : '')
                ."\n\nOpen it here: {$url}";
            $sent = $this->whatsapp->send($quote->company_id, (string) $to, $body,
                ["uwh:bq:{$link->id}:a" => 'Accept quote', "uwh:bq:{$link->id}:c" => 'Call me'],
                [$client, $quote->number, $brand->name, $total, $url], (string) config('uwh.billing.whatsapp_quote_template', 'uwh_quote'));
            if (! $sent) {
                $link->delete();
                throw new ProblemException(422, 'whatsapp-failed', 'WhatsApp didn’t send', 'WhatsApp didn’t accept the message. Check the number, or send the quote by email.');
            }
        }

        DB::transaction(function () use ($quote, $channel, $to): void {
            $first = $quote->sent_at === null;
            $quote->forceFill(['status' => Quote::SENT, 'sent_at' => $quote->sent_at ?? Carbon::now(), 'sent_via' => $quote->sent_via ?? $channel,
                'lock_version' => $quote->lock_version + 1])->save();
            QuoteEvent::log($quote, $channel === 'link' ? 'link_made' : 'sent', ['channel' => $channel, 'to' => $to], $this->access->userId());
            $this->audit->record($first ? 'billing.quote.sent' : 'billing.quote.resent', 'quote', $quote->id, $quote->company_id, ['after' => ['channel' => $channel]]);
        });

        return ['quote' => $this->quotes->present($quote->refresh()), 'url' => $url];
    }

    /**
     * Answers the client on the quote: saved on the quote, and emailed with a fresh link to it.
     *
     * @return array<string, mixed>
     */
    public function answer(string $id, string $body): array
    {
        $quote = $this->quotes->find($id);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t answer on this company’s quotes.');
        $to = $quote->bill_to['email'] ?? null;
        if (! is_string($to) || $to === '') {
            throw new ProblemException(422, 'no-email', 'No email for the client', 'Add the client’s email on the quote first.');
        }
        $me = $this->access->userId();
        $name = $this->people->names([$me])[$me] ?? 'Someone';
        QuoteMessage::query()->create(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'from' => 'staff', 'author_name' => $name, 'user_id' => $me,
            'body' => mb_substr(trim($body), 0, 4000), 'created_at' => Carbon::now()]);
        $token = Str::random(48);
        QuoteLink::query()->create(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'token_hash' => hash('sha256', $token), 'channel' => 'email', 'recipient' => $to, 'created_by' => $me]);
        $brand = $this->organisations->mailBrand($quote->company_id);
        $company = $this->settings->for($quote->company_id)->legal_name ?? $brand->name;
        $this->mail->mailer($quote->company_id)->to($to)->send(new DocumentEmail('quote', "About quote {$quote->number} from {$company}", $company, $quote->number,
            (string) ($quote->bill_to['name'] ?? 'there'), ["{$name} answered your question about quote {$quote->number}:"], trim($body), 'Open the quote',
            $this->url($quote->company_id, $token), $brand->toView()['color'], null, $this->mail->from($quote->company_id)));
        $this->audit->record('billing.quote.answered', 'quote', $quote->id, $quote->company_id);

        return $this->quotes->present($quote);
    }

    /** @return array{0: string, 1: string} file name and PDF bytes */
    public function pdfFor(string $id): array
    {
        $quote = $this->quotes->find($id);
        $brand = $this->organisations->mailBrand($quote->company_id);

        return ["Quote {$quote->number}.pdf", $this->pdf->quote($quote, $this->settings->for($quote->company_id), ['name' => $brand->name, 'color' => $brand->toView()['color']])];
    }

    /** The approver's answer: approved quotes are ready to send; a "no" puts it back to draft. */
    public function decided(ApprovalDecided $event): void
    {
        if ($event->sourceModule !== 'billing' || $event->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            $quote = Quote::query()->find($event->sourceId);
            if (! $quote instanceof Quote || $quote->approval_request_id !== $event->requestId || $quote->status !== Quote::AWAITING_APPROVAL) {
                return;
            }
            $approved = $event->status === 'approved';
            $quote->forceFill(['status' => $approved ? Quote::APPROVED : Quote::DRAFT, 'lock_version' => $quote->lock_version + 1])->save();
            QuoteEvent::log($quote, $approved ? 'approved' : 'changes_requested', ['status' => $event->status]);
            $this->tellCreator($quote, $approved ? 'approved' : 'changes_requested');
        });
    }

    /** Tells the person who wrote the quote (call inside the workspace's context). */
    public function tellCreator(Quote $quote, string $kind): void
    {
        if ($quote->created_by === null) {
            return;
        }
        $host = $this->organisations->companyHost($quote->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/quotes/'.$quote->id;
        $this->people->notify([$quote->created_by], (new QuoteNews($kind, $quote->number, (string) ($quote->bill_to['name'] ?? 'The client'), $url))
            ->withBrand($this->organisations->mailBrand($quote->company_id)));
    }

    public function url(string $companyId, string $token): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/q/'.$token;
    }

    private function assertReady(Quote $quote): void
    {
        $hasLines = $quote->lines->contains(fn ($l): bool => $l->kind === 'item');
        if (! $hasLines || trim((string) ($quote->bill_to['name'] ?? '')) === '') {
            throw new ProblemException(422, 'not-ready', 'Not ready yet', 'Add who the quote is for and at least one line before it goes out.');
        }
    }
}
