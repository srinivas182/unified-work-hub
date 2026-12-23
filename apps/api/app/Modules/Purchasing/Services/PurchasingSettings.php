<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Purchasing\Models\Settings;
use App\Modules\Purchasing\Permissions;

/** A company's purchasing settings: numbers, where goods go, order terms and the automatic-approval limit. */
final readonly class PurchasingSettings
{
    public function __construct(private PurchasingAccess $access, private AuditTrail $audit) {}

    public function for(string $companyId): Settings
    {
        $s = Settings::query()->where('company_id', $companyId)->first();

        return $s instanceof Settings ? $s : new Settings(['company_id' => $companyId, 'request_prefix' => 'PR-', 'order_prefix' => 'PO-', 'receipt_prefix' => 'GRN-']);
    }

    /** @return array{request_prefix: string, order_prefix: string, receipt_prefix: string, deliver_to: string|null, order_terms: string|null, approve_below_minor: int|null, match_tolerance_minor: int, can_manage: bool} */
    public function show(string $companyId): array
    {
        if (! $this->access->canAny([Permissions::REQUEST, Permissions::VIEW, Permissions::ORDER, Permissions::RECEIVE], $companyId)) {
            $this->access->assert(Permissions::SETTINGS, $companyId, 'You can’t see this company’s purchasing settings.');
        }

        return $this->present($this->for($companyId), $this->access->can(Permissions::SETTINGS, $companyId));
    }

    /**
     * @param  array{request_prefix?: string, order_prefix?: string, receipt_prefix?: string, deliver_to?: string|null, order_terms?: string|null, approve_below_minor?: int|null, match_tolerance_minor?: int}  $data
     * @return array<string, mixed>
     */
    public function update(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::SETTINGS, $companyId, 'You can’t change this company’s purchasing settings.');
        $s = $this->for($companyId);
        $before = $s->only(array_keys($data));
        $s->fill($data + ['updated_by' => $this->access->userId()])->save();
        $this->audit->record('purchasing.settings.updated', 'purchasing_settings', $s->id, $companyId, ['before' => $before, 'after' => $data]);

        return $this->present($s, true);
    }

    /** @return array{request_prefix: string, order_prefix: string, receipt_prefix: string, deliver_to: string|null, order_terms: string|null, approve_below_minor: int|null, match_tolerance_minor: int, can_manage: bool} */
    private function present(Settings $s, bool $canManage): array
    {
        return ['request_prefix' => $s->request_prefix, 'order_prefix' => $s->order_prefix, 'receipt_prefix' => $s->receipt_prefix, 'deliver_to' => $s->deliver_to,
            'order_terms' => $s->order_terms, 'approve_below_minor' => $s->approve_below_minor, 'match_tolerance_minor' => $s->match_tolerance_minor ?? 100, 'can_manage' => $canManage];
    }
}
