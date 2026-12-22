<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Permissions;
use App\Modules\Clients\Contracts\ClientTimelineSource;

/** A client's quotes on their page (Sprint 22A), from companies where the person sees quotes. */
final readonly class BillingClientTimeline implements ClientTimelineSource
{
    private const STATUS = ['draft' => 'Draft', 'awaiting_approval' => 'Waiting for approval', 'approved' => 'Approved', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'];

    public function __construct(private BillingAccess $access) {}

    public function forClient(string $clientId, array $emails, array $phones): array
    {
        $companies = $this->access->companies(Permissions::VIEW);
        if ($companies === []) {
            return [];
        }

        $invoices = Invoice::query()->where('client_id', $clientId)->whereIn('company_id', $companies)->latest('updated_at')->limit(30)->get()
            ->map(fn (Invoice $i): array => [
                'kind' => 'invoice', 'id' => $i->id,
                'title' => ($i->kind === Invoice::CREDIT_NOTE ? 'Credit note ' : 'Invoice ').($i->number ?? '(draft)').($i->title !== null ? ': '.$i->title : ''),
                'detail' => ($i->kind === Invoice::CREDIT_NOTE ? '-' : '').'R '.number_format($i->total_minor / 100, 2, '.', ' '),
                'at' => ($i->issued_at ?? $i->updated_at ?? $i->issued_on)->toIso8601String(), 'status' => $i->status === Invoice::ISSUED ? 'Issued' : 'Draft',
                'company_id' => $i->company_id, 'link' => '/invoices/'.$i->id,
            ])->all();

        return array_values(array_merge($invoices, Quote::query()->where('client_id', $clientId)->whereIn('company_id', $companies)->latest('updated_at')->limit(30)->get()
            ->map(fn (Quote $q): array => [
                'kind' => 'quote', 'id' => $q->id, 'title' => 'Quote '.$q->number.($q->title !== null ? ': '.$q->title : ''),
                'detail' => 'R '.number_format($q->total_minor / 100, 2, '.', ' '),
                'at' => ($q->updated_at ?? $q->issued_on)->toIso8601String(), 'status' => self::STATUS[$q->status] ?? ucfirst($q->status),
                'company_id' => $q->company_id, 'link' => '/quotes/'.$q->id,
            ])->all()));
    }
}
