<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteEvent;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\QuoteMessage;
use App\Modules\Billing\Models\Settings;
use App\Modules\Billing\Permissions;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Sales\Contracts\DealDirectory;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Quotes (Sprint 22A, ADR-0046). The editor saves the whole quote as the
 * person types; the server works out every line's VAT and the totals, so what
 * is stored always adds up. A version number stops two people overwriting
 * each other's changes.
 */
final readonly class Quotes
{
    public const BILL_TO = ['name', 'email', 'phone', 'address', 'vat_number', 'reference'];

    public function __construct(
        private BillingAccess $access,
        private BillingSettings $settings,
        private Numbering $numbering,
        private Items $items,
        private ClientDirectory $clients,
        private DealDirectory $deals,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private People $people,
    ) {}

    /**
     * @param  array{status?: string|null, client_id?: string|null, deal_id?: string|null, q?: string|null}  $filter
     * @return array{quotes: list<array<string, mixed>>, can_manage: bool}
     */
    public function list(string $companyId, array $filter): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s quotes.');
        $q = trim((string) ($filter['q'] ?? ''));
        $status = $filter['status'] ?? null;
        $client = $filter['client_id'] ?? null;
        $deal = $filter['deal_id'] ?? null;
        $quotes = Quote::query()->where('company_id', $companyId)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($client !== null, fn ($query) => $query->where('client_id', $client))
            ->when($deal !== null, fn ($query) => $query->where('deal_id', $deal))
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhere('title', 'ilike', $like)->orWhereRaw("bill_to->>'name' ilike ?", [$like]));
            })
            ->latest('updated_at')->limit(200)->get();
        $names = $this->clients->names(array_values(array_unique(array_filter($quotes->pluck('client_id')->all()))));

        return [
            'quotes' => array_values($quotes->map(fn (Quote $x): array => [
                'id' => $x->id, 'number' => $x->number, 'status' => $x->status, 'expired' => $x->isExpired(), 'title' => $x->title,
                'client_id' => $x->client_id, 'client_name' => $x->client_id !== null ? ($names[$x->client_id] ?? null) : null,
                'bill_to_name' => $x->bill_to['name'] ?? null, 'total_minor' => $x->total_minor, 'currency' => $x->currency,
                'issued_on' => $x->issued_on->toDateString(), 'valid_until' => $x->valid_until?->toDateString(),
                'updated_at' => $x->updated_at?->toIso8601String(),
            ])->all()),
            'can_manage' => $this->access->can(Permissions::MANAGE, $companyId),
        ];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * A new draft quote, from a deal or a client when given.
     *
     * @return array<string, mixed>
     */
    public function create(string $companyId, ?string $clientId, ?string $dealId, ?string $title): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t write quotes for this company.');
        $settings = $this->settings->for($companyId);
        $lines = [];
        if ($dealId !== null) {
            $deal = $this->deals->find($dealId);
            if ($deal === null || $deal->companyId !== $companyId) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a deal from this company.');
            }
            $clientId ??= $deal->clientId;
            $title ??= $deal->title;
            if ($deal->valueMinor > 0) {
                $lines[] = ['kind' => 'item', 'description' => $deal->title, 'item_id' => null, 'quantity_milli' => 1000, 'unit' => null,
                    'unit_price_minor' => $deal->valueMinor, 'discount_bp' => 0, 'vat_code' => 'standard'];
            }
        }
        $this->assertClient($clientId);
        $billTo = $clientId !== null ? $this->rememberedBillTo($companyId, $clientId) : [];
        $today = self::today();

        $quote = DB::transaction(function () use ($companyId, $settings, $clientId, $dealId, $title, $billTo, $today, $lines): Quote {
            $quote = Quote::query()->create([
                'company_id' => $companyId, 'number' => $this->numbering->next($companyId, 'quote', $settings->quote_prefix), 'status' => Quote::DRAFT,
                'client_id' => $clientId, 'deal_id' => $dealId, 'bill_to' => $billTo, 'title' => $title !== null ? mb_substr($title, 0, 160) : null,
                'issued_on' => $today, 'valid_until' => $today->copy()->addDays($settings->quote_valid_days),
                'prices_include_vat' => $settings->prices_include_vat, 'vat_registered' => $settings->vat_registered === true,
                'currency' => 'ZAR', 'terms' => $settings->quote_terms, 'lock_version' => 1, 'created_by' => $this->access->userId(), 'updated_by' => $this->access->userId(),
            ]);
            $this->writeLines($quote, $lines);
            $this->audit->record('billing.quote.created', 'quote', $quote->id, $companyId, ['after' => ['number' => $quote->number, 'total_minor' => $quote->total_minor]]);

            return $quote;
        });

        return $this->present($quote);
    }

    /**
     * Saves the whole draft: details and lines.
     *
     * @param  array<string, mixed>  $data  validated by SaveQuoteRequest
     * @return array<string, mixed>
     */
    public function save(string $id, array $data): array
    {
        $quote = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t change this company’s quotes.');
        $this->assertDraft($quote);
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== $quote->lock_version) {
            throw new ProblemException(409, 'conflict', 'Changed by someone else', 'Someone else changed this quote while you were working. Reload to see their changes.');
        }
        $clientId = array_key_exists('client_id', $data) ? ($data['client_id'] !== null ? (string) $data['client_id'] : null) : $quote->client_id;
        $this->assertClient($clientId);
        $settings = $this->settings->for($quote->company_id);
        $me = $this->access->userId();
        $quiet = $quote->updated_by === $me && $quote->updated_at !== null && $quote->updated_at->gt(Carbon::now()->subMinutes(10));

        DB::transaction(function () use ($quote, $data, $clientId, $settings, $me, $quiet): void {
            $before = ['total_minor' => $quote->total_minor, 'client_id' => $quote->client_id];
            $billTo = array_key_exists('bill_to', $data) ? self::cleanBillTo((array) $data['bill_to']) : $quote->bill_to;
            $quote->fill([
                'client_id' => $clientId,
                'bill_to' => $billTo,
                'title' => array_key_exists('title', $data) ? ($data['title'] !== null ? (string) $data['title'] : null) : $quote->title,
                'issued_on' => $data['issued_on'] ?? $quote->issued_on,
                'valid_until' => array_key_exists('valid_until', $data) ? $data['valid_until'] : $quote->valid_until,
                'prices_include_vat' => (bool) ($data['prices_include_vat'] ?? $quote->prices_include_vat),
                'vat_registered' => $settings->vat_registered === true,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $quote->notes,
                'terms' => array_key_exists('terms', $data) ? $data['terms'] : $quote->terms,
                'updated_by' => $me,
                'lock_version' => $quote->lock_version + 1,
            ]);
            $quote->save();
            if (array_key_exists('lines', $data)) {
                $old = QuoteLine::query()->where('quote_id', $quote->id)->whereNotNull('item_id')->pluck('item_id')->all();
                $lines = array_map(self::cleanLine(...), array_values((array) $data['lines']));
                $known = Item::query()->where('company_id', $quote->company_id)->whereIn('id', array_values(array_filter(array_column($lines, 'item_id'))))->pluck('id')->all();
                foreach ($lines as $i => $line) {
                    if ($line['item_id'] !== null && ! in_array($line['item_id'], $known, true)) {
                        $lines[$i]['item_id'] = null;
                    }
                }
                $this->writeLines($quote, $lines);
                $this->items->markUsed(array_values(array_diff(array_filter(array_column($lines, 'item_id')), $old)));
            } else {
                $this->writeLines($quote, null);
            }
            if ($clientId !== null && $billTo !== []) {
                $this->rememberBillTo($quote->company_id, $clientId, $billTo);
            }
            if (! $quiet || $before['client_id'] !== $quote->client_id) {
                $this->audit->record('billing.quote.updated', 'quote', $quote->id, $quote->company_id, ['before' => $before, 'after' => ['total_minor' => $quote->total_minor, 'client_id' => $quote->client_id]]);
            }
        });

        return $this->present($quote->refresh());
    }

    /** @return array<string, mixed> */
    public function duplicate(string $id): array
    {
        $source = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $source->company_id, 'You can’t write quotes for this company.');
        $settings = $this->settings->for($source->company_id);
        $today = self::today();
        $copy = DB::transaction(function () use ($source, $settings, $today): Quote {
            $copy = Quote::query()->create([
                'company_id' => $source->company_id, 'number' => $this->numbering->next($source->company_id, 'quote', $settings->quote_prefix), 'status' => Quote::DRAFT,
                'client_id' => $source->client_id, 'bill_to' => $source->bill_to, 'title' => $source->title, 'issued_on' => $today,
                'valid_until' => $today->copy()->addDays($settings->quote_valid_days), 'prices_include_vat' => $source->prices_include_vat,
                'vat_registered' => $settings->vat_registered === true, 'currency' => $source->currency, 'notes' => $source->notes, 'terms' => $source->terms,
                'lock_version' => 1, 'created_by' => $this->access->userId(), 'updated_by' => $this->access->userId(),
            ]);
            $this->writeLines($copy, array_values(array_map(fn (QuoteLine $l): array => ['selected' => false] + self::lineData($l), $source->lines->all())));
            $this->audit->record('billing.quote.created', 'quote', $copy->id, $copy->company_id, ['after' => ['number' => $copy->number, 'copied_from' => $source->number]]);

            return $copy;
        });

        return $this->present($copy);
    }

    public function delete(string $id): void
    {
        $quote = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t remove this company’s quotes.');
        $this->assertDraft($quote);
        $this->audit->record('billing.quote.deleted', 'quote', $quote->id, $quote->company_id, ['before' => ['number' => $quote->number, 'total_minor' => $quote->total_minor]]);
        $quote->delete();
    }

    /** @return array<string, string|null> what this company last put in "Bill to" for the client */
    public function billToFor(string $companyId, string $clientId): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s quotes.');
        $this->assertClient($clientId);

        return $this->rememberedBillTo($companyId, $clientId);
    }

    /**
     * Approval is needed when the company set a limit, the quote reaches it,
     * and nobody has approved it yet.
     */
    public static function needsApproval(Quote $quote, Settings $settings): bool
    {
        return $settings->quote_approval_from_minor !== null && $quote->total_minor >= $settings->quote_approval_from_minor
            && in_array($quote->status, [Quote::DRAFT, Quote::AWAITING_APPROVAL], true);
    }

    /** Only quotes in companies where the person sees quotes; anything else is "not found". */
    public function find(string $id): Quote
    {
        $quote = Quote::query()->whereIn('company_id', $this->access->companies(Permissions::VIEW))->with('lines')->find($id);

        return $quote instanceof Quote ? $quote : throw new ProblemException(404, 'not-found', 'Not found', 'That quote doesn’t exist.');
    }

    /**
     * Replaces the lines (or recalculates the ones there when null) and stores the totals.
     *
     * @param  list<array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, optional?: bool, selected?: bool}>|null  $lines
     */
    private function writeLines(Quote $quote, ?array $lines): void
    {
        $lines ??= array_values(array_map(self::lineData(...), QuoteLine::query()->where('quote_id', $quote->id)->orderBy('position')->get()->all()));
        QuoteLine::query()->where('quote_id', $quote->id)->delete();
        $worked = [];
        foreach ($lines as $i => $line) {
            $optional = (bool) ($line['optional'] ?? false);
            $line['optional'] = $optional && $line['kind'] === 'item';
            $line['selected'] = $line['optional'] ? (bool) ($line['selected'] ?? false) : true;
            $vat = Vat::line($line, $quote->vat_registered, $quote->prices_include_vat);
            if ($line['selected']) {
                $worked[] = $vat;
            }
            QuoteLine::query()->create(array_merge(['company_id' => $quote->company_id, 'quote_id' => $quote->id, 'position' => $i], $line, $vat));
        }
        $totals = Vat::totals($worked);
        $quote->fill(['subtotal_minor' => $totals['subtotal_minor'], 'vat_minor' => $totals['vat_minor'], 'total_minor' => $totals['total_minor']])->save();
        $quote->unsetRelation('lines');
    }

    /** @return array<string, mixed> */
    public function present(Quote $q): array
    {
        $lines = QuoteLine::query()->where('quote_id', $q->id)->orderBy('position')->get();
        $totals = Vat::totals(array_values($lines->filter(fn (QuoteLine $l): bool => $l->selected)
            ->map(fn (QuoteLine $l): array => ['vat_code' => $l->vat_code, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor])->all()));
        $settings = $this->settings->for($q->company_id);
        $events = QuoteEvent::query()->where('quote_id', $q->id)->orderByDesc('at')->limit(30)->get();
        $who = $this->people->names(array_values(array_unique(array_filter($events->pluck('user_id')->all()))));
        $clientName = $q->client_id !== null ? ($this->clients->names([$q->client_id])[$q->client_id] ?? null) : null;

        return [
            'id' => $q->id, 'company_id' => $q->company_id, 'number' => $q->number, 'status' => $q->status,
            'client_id' => $q->client_id, 'client_name' => $clientName, 'deal_id' => $q->deal_id,
            'bill_to' => array_merge(array_fill_keys(self::BILL_TO, null), $q->bill_to),
            'title' => $q->title, 'issued_on' => $q->issued_on->toDateString(), 'valid_until' => $q->valid_until?->toDateString(),
            'prices_include_vat' => $q->prices_include_vat, 'vat_registered' => $q->vat_registered, 'currency' => $q->currency,
            'notes' => $q->notes, 'terms' => $q->terms,
            'lines' => array_values($lines->map(fn (QuoteLine $l): array => [
                'id' => $l->id, 'kind' => $l->kind, 'description' => $l->description, 'item_id' => $l->item_id, 'quantity_milli' => $l->quantity_milli,
                'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code,
                'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor,
                'optional' => $l->optional, 'selected' => $l->selected,
            ])->all()),
            'totals' => $totals,
            'lock_version' => $q->lock_version,
            'updated_at' => $q->updated_at?->toIso8601String(),
            'expired' => $q->isExpired(),
            'needs_approval' => self::needsApproval($q, $settings),
            'sent_at' => $q->sent_at?->toIso8601String(), 'sent_via' => $q->sent_via, 'viewed_at' => $q->viewed_at?->toIso8601String(),
            'answered_at' => $q->answered_at?->toIso8601String(), 'answered_by' => $q->answered_by, 'answered_via' => $q->answered_via,
            'decline_reason' => $q->decline_reason, 'signed' => $q->signature !== null, 'invoice_id' => $q->invoice_id,
            // Deposits asked for on the quote, and what's left to invoice (ADR-0171).
            'deposits' => array_map(static fn (Invoice $d): array => ['id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'total_minor' => $d->total_minor,
                'credited_minor' => Deposits::credited($d->id), 'paid_minor' => Deposits::paid($d->id)], Deposits::forQuote($q->id)),
            'left_to_invoice_minor' => $q->invoice_id !== null ? 0 : max(0, array_sum(Deposits::quoteTotals($q)) - Deposits::askedFor($q->id)),
            'events' => array_values($events->map(fn (QuoteEvent $e): array => [
                'kind' => $e->kind, 'at' => $e->at->toIso8601String(), 'detail' => $e->detail,
                'by' => $e->user_id !== null ? ($who[$e->user_id] ?? null) : $e->client_name,
            ])->all()),
            'messages' => QuoteMessage::thread($q->id),
            'company' => $this->settings->present($q->company_id, $settings),
            'can_manage' => $this->access->can(Permissions::MANAGE, $q->company_id),
        ];
    }

    private function assertClient(?string $clientId): void
    {
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a client from your list.');
        }
    }

    private function assertDraft(Quote $quote): void
    {
        if ($quote->status === Quote::AWAITING_APPROVAL) {
            throw new ProblemException(409, 'conflict', 'Waiting for approval', 'This quote is waiting for approval, so it can’t be changed right now.');
        }
        if ($quote->status !== Quote::DRAFT) {
            throw new ProblemException(409, 'conflict', 'Already sent', 'This quote has been approved or sent, so it can’t be changed. Duplicate it to make a new version.');
        }
    }

    /** @return array<string, string|null> */
    public function rememberedBillTo(string $companyId, string $clientId): array
    {
        $row = DB::table('billing_client_details')->where(['company_id' => $companyId, 'client_id' => $clientId])->value('bill_to');
        $saved = is_string($row) ? json_decode($row, true) : null;
        $billTo = is_array($saved) ? self::cleanBillTo($saved) : [];
        $billTo['name'] ??= $this->clients->names([$clientId])[$clientId] ?? null;

        return $billTo;
    }

    /** @param array<string, string|null> $billTo */
    public function rememberBillTo(string $companyId, string $clientId, array $billTo): void
    {
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        DB::statement(
            'INSERT INTO billing_client_details (group_id, company_id, client_id, bill_to, created_at, updated_at) VALUES (?, ?, ?, ?::jsonb, now(), now())
             ON CONFLICT (group_id, company_id, client_id) DO UPDATE SET bill_to = excluded.bill_to, updated_at = now()',
            [$group, $companyId, $clientId, json_encode($billTo, JSON_THROW_ON_ERROR)],
        );
    }

    /** @return array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, optional: bool, selected: bool} */
    private static function lineData(QuoteLine $l): array
    {
        return ['kind' => $l->kind, 'description' => $l->description, 'item_id' => $l->item_id, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
            'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code === 'none' ? 'standard' : $l->vat_code,
            'optional' => $l->optional, 'selected' => $l->selected];
    }

    /**
     * @param  array<array-key, mixed>  $billTo
     * @return array<string, string|null>
     */
    public static function cleanBillTo(array $billTo): array
    {
        $clean = [];
        foreach (self::BILL_TO as $key) {
            $value = $billTo[$key] ?? null;
            $clean[$key] = is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $key === 'address' ? 500 : 160) : null;
        }

        return array_filter($clean, fn (?string $v): bool => $v !== null);
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, optional: bool, selected: bool}
     */
    public static function cleanLine(array $line): array
    {
        $heading = ($line['kind'] ?? 'item') === 'heading';

        return [
            'kind' => $heading ? 'heading' : 'item',
            'description' => (string) ($line['description'] ?? ''),
            'item_id' => $heading || ! is_string($line['item_id'] ?? null) ? null : $line['item_id'],
            'quantity_milli' => $heading ? 0 : (int) ($line['quantity_milli'] ?? 1000),
            'unit' => $heading || ! is_string($line['unit'] ?? null) || trim($line['unit']) === '' ? null : mb_substr(trim($line['unit']), 0, 20),
            'unit_price_minor' => $heading ? 0 : (int) ($line['unit_price_minor'] ?? 0),
            'discount_bp' => $heading ? 0 : (int) ($line['discount_bp'] ?? 0),
            'vat_code' => in_array($line['vat_code'] ?? null, Vat::CODES, true) ? (string) $line['vat_code'] : 'standard',
            'optional' => ! $heading && (bool) ($line['optional'] ?? false),
            'selected' => false,
        ];
    }

    public static function today(): Carbon
    {
        // The date in South Africa, stored as a plain date.
        return Carbon::parse(Carbon::now((string) config('uwh.billing.timezone', 'Africa/Johannesburg'))->toDateString(), 'UTC');
    }
}
