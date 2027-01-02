<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteEvent;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\QuoteLink;
use App\Modules\Billing\Models\QuoteMessage;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The client's side of a quote (Sprint 22B): open it from their link, tick
 * optional lines, accept with their typed name (and a drawing if they like),
 * or decline with a reason. On WhatsApp, "Accept quote" from the number it was
 * sent to accepts it as it stands.
 */
final readonly class PublicQuotes
{
    public const NOTICE = 'By accepting, you agree to this quote and its terms. You’re accepting electronically under the Electronic Communications and Transactions Act 25 of 2002; your typed name (and drawing, if you add one) is your signature.';

    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private BillingSettings $settings,
        private QuoteSending $sending,
        private DocumentPdf $pdf,
        private WhatsAppActions $whatsapp,
    ) {}

    /**
     * @template T
     *
     * @param  \Closure(QuoteLink, Quote): T  $work
     * @return T
     */
    public function withLink(string $token, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), function () use ($token, $work): mixed {
            $link = strlen($token) === 48 ? QuoteLink::query()->where('token_hash', hash('sha256', $token))->first() : null;
            $quote = $link !== null ? Quote::query()->find($link->quote_id) : null;
            if ($link === null || $quote === null || in_array($quote->status, [Quote::DRAFT, Quote::AWAITING_APPROVAL, Quote::APPROVED], true)) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This quote link isn’t valid. Check the message you received, or ask for a new link.');
            }

            return $work($link, $quote);
        });
    }

    /** @return array<string, mixed> what the client sees; the first view tells the person who wrote it */
    public function show(string $token): array
    {
        return $this->withLink($token, function (QuoteLink $link, Quote $quote): array {
            $link->forceFill(['views' => $link->views + 1, 'last_viewed_at' => Carbon::now()])->save();
            if ($quote->viewed_at === null) {
                $quote->forceFill(['viewed_at' => Carbon::now()])->save();
                QuoteEvent::log($quote, 'viewed', ['channel' => $link->channel], null, $quote->bill_to['name'] ?? null);
                $this->sending->tellCreator($quote, 'viewed');
            }

            return $this->present($quote);
        });
    }

    public function pdf(string $token): string
    {
        return $this->withLink($token, function (QuoteLink $l, Quote $quote): string {
            $brand = $this->organisations->mailBrand($quote->company_id);

            return $this->pdf->quote($quote, $this->settings->for($quote->company_id), ['name' => $brand->name, 'color' => $brand->toView()['color']]);
        });
    }

    /**
     * @param  list<string>  $chosen  ids of the optional lines they want
     * @return array<string, mixed>
     */
    public function accept(string $token, string $name, ?string $drawing, array $chosen, ?string $ip): array
    {
        return $this->withLink($token, function (QuoteLink $link, Quote $quote) use ($name, $drawing, $chosen, $ip): array {
            $this->assertOpen($quote);
            $this->answer($quote, true, $name, 'online', $ip, $drawing, $chosen, null);

            return $this->present($quote->refresh());
        });
    }

    /** @return array<string, mixed> */
    public function decline(string $token, ?string $reason): array
    {
        return $this->withLink($token, function (QuoteLink $link, Quote $quote) use ($reason): array {
            $this->assertOpen($quote);
            $this->answer($quote, false, (string) ($quote->bill_to['name'] ?? 'The client'), 'online', null, null, [], $reason);

            return $this->present($quote->refresh());
        });
    }

    /** "Accept quote" or "Call me" pressed on WhatsApp; only from the number the quote was sent to. */
    public function fromWhatsApp(WhatsAppActionPressed $event): void
    {
        if (preg_match('/^uwh:bq:([0-9a-f-]{36}):([ac])$/', $event->payload, $m) !== 1) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $reply = $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($m, $event): string {
            $link = QuoteLink::query()->find($m[1]);
            $quote = $link !== null ? Quote::query()->find($link->quote_id) : null;
            $digits = static fn (?string $p): string => (string) preg_replace('/\D/', '', (string) $p);
            if ($link === null || $quote === null || $link->channel !== 'whatsapp' || $digits($link->recipient) === '' || $digits($link->recipient) !== $digits($event->phone)) {
                return 'This quote was sent to another number, so nothing changed. Open the link in the message instead.';
            }
            if ($m[2] === 'c') {
                QuoteEvent::log($quote, 'call_me', [], null, $quote->bill_to['name'] ?? null);
                $this->sending->tellCreator($quote, 'call_me');

                return 'Thanks. Someone will call you soon.';
            }
            if ($quote->status !== Quote::SENT) {
                return 'This quote has already been answered. Thank you.';
            }
            if ($quote->isExpired()) {
                return 'This quote has expired. Please ask for a new one.';
            }
            try {
                $this->answer($quote, true, (string) ($quote->bill_to['name'] ?? 'WhatsApp '.$event->phone), 'whatsapp', null, null, [], null);
            } catch (ProblemException) {
                return 'This quote has already been answered. Thank you.';
            }

            return "Thank you. You’ve accepted quote {$quote->number}. We’ll be in touch about the next steps.";
        });
        $this->whatsapp->reply($event->companyId, $event->phone, $reply);
    }

    /**
     * Records the answer: chosen optional lines count, the totals are worked
     * out again, and the person who wrote it is told.
     *
     * @param  list<string>  $chosen
     */
    private function answer(Quote $quote, bool $accept, string $name, string $via, ?string $ip, ?string $drawing, array $chosen, ?string $reason): void
    {
        DB::transaction(function () use (&$quote, $accept, $name, $via, $ip, $drawing, $chosen, $reason): void {
            // A double tap, or the web page and WhatsApp at once: lock the quote and check it's still open.
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($quote);
            if ($accept) {
                $lines = QuoteLine::query()->where('quote_id', $quote->id)->orderBy('position')->get();
                foreach ($lines->where('optional', true) as $line) {
                    $line->forceFill(['selected' => in_array($line->id, $chosen, true)])->save();
                }
                $counted = $lines->filter(fn (QuoteLine $l): bool => ! $l->optional || in_array($l->id, $chosen, true));
                $totals = Vat::totals(array_values($counted->map(fn (QuoteLine $l): array => ['vat_code' => $l->vat_code, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor])->all()));
                $quote->fill(['subtotal_minor' => $totals['subtotal_minor'], 'vat_minor' => $totals['vat_minor'], 'total_minor' => $totals['total_minor']]);
            }
            $quote->forceFill([
                'status' => $accept ? Quote::ACCEPTED : Quote::DECLINED, 'answered_at' => Carbon::now(), 'answered_by' => mb_substr($name, 0, 120),
                'answered_via' => $via, 'answered_ip' => $ip, 'signature' => $drawing, 'decline_reason' => $reason !== null ? mb_substr(trim($reason), 0, 500) : null,
                'lock_version' => $quote->lock_version + 1,
            ])->save();
            QuoteEvent::log($quote, $accept ? 'accepted' : 'declined', array_filter(['via' => $via, 'reason' => $reason, 'total_minor' => $accept ? $quote->total_minor : null]), null, $name);
            if ($accept) {
                $context = $this->tenancy->current();
                DB::afterCommit(fn () => QuoteAccepted::dispatch((string) $context?->groupId, $quote->company_id, $quote->id, $quote->number, $quote->deal_id, $quote->client_id, $quote->total_minor));
            }
        });
        $this->sending->tellCreator($quote, $accept ? 'accepted' : 'declined');
    }

    private function assertOpen(Quote $quote): void
    {
        if (in_array($quote->status, [Quote::ACCEPTED, Quote::DECLINED], true)) {
            throw new ProblemException(409, 'answered', 'Already answered', 'This quote has already been answered. Thank you.');
        }
        if ($quote->isExpired()) {
            throw new ProblemException(410, 'expired', 'Quote expired', 'This quote has expired. Please ask for a new one.');
        }
    }

    /** @return array<string, mixed> */
    /**
     * The client asks a question on the quote; the person who wrote it is told.
     *
     * @return array<string, mixed>
     */
    public function ask(string $token, string $name, string $body): array
    {
        return $this->withLink($token, function (QuoteLink $link, Quote $quote) use ($name, $body): array {
            QuoteMessage::query()->create(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'from' => 'client', 'author_name' => mb_substr(trim($name), 0, 120),
                'body' => mb_substr(trim($body), 0, 4000), 'created_at' => Carbon::now()]);
            QuoteEvent::log($quote, 'question', [], null, mb_substr(trim($name), 0, 120));
            $this->sending->tellCreator($quote, 'question');

            return $this->present($quote);
        });
    }

    /** @return array<string, mixed> what the client sees */
    private function present(Quote $q): array
    {
        $s = $this->settings->for($q->company_id);
        $brand = $this->organisations->mailBrand($q->company_id);
        $lines = QuoteLine::query()->where('quote_id', $q->id)->orderBy('position')->get();

        return [
            'messages' => QuoteMessage::thread($q->id),
            'number' => $q->number, 'status' => $q->status, 'expired' => $q->isExpired(), 'title' => $q->title,
            'issued_on' => $q->issued_on->toDateString(), 'valid_until' => $q->valid_until?->toDateString(),
            'company' => ['name' => $s->legal_name ?? $brand->name, 'logo_url' => $brand->logoUrl, 'color' => $brand->toView()['color'], 'address' => $s->address,
                'vat_number' => $q->vat_registered ? $s->vat_number : null, 'registration_number' => $s->registration_number, 'email' => $s->email, 'phone' => $s->phone],
            'bill_to' => array_merge(array_fill_keys(Quotes::BILL_TO, null), $q->bill_to),
            'vat_registered' => $q->vat_registered, 'vat_rate_bp' => Vat::standardRate(), 'prices_include_vat' => $q->prices_include_vat,
            'lines' => array_values($lines->map(fn (QuoteLine $l): array => [
                'id' => $l->id, 'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
                'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code,
                'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor, 'optional' => $l->optional, 'selected' => $l->selected,
            ])->all()),
            'totals' => ['subtotal_minor' => $q->subtotal_minor, 'vat_minor' => $q->vat_minor, 'total_minor' => $q->total_minor],
            'notes' => $q->notes, 'terms' => $q->terms,
            'answered' => $q->answered_at !== null ? ['at' => $q->answered_at->toIso8601String(), 'by' => $q->answered_by, 'via' => $q->answered_via, 'reason' => $q->decline_reason] : null,
            'notice' => self::NOTICE,
        ];
    }
}
