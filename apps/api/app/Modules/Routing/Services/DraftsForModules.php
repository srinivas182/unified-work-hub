<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Contracts\RoutingDrafts;
use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Notifications\RulesToApprove;

final readonly class DraftsForModules implements RoutingDrafts
{
    public function __construct(private RoutingAccess $access, private Organisations $organisations, private People $people, private RoutingLinks $links) {}

    public function propose(string $companyId, string $name, array $words): ?string
    {
        $words = array_values(array_unique(array_filter(array_map(fn (string $w): string => mb_strtolower(trim($w)), $words), fn (string $w): bool => $w !== '' && mb_strlen($w) <= 60)));
        $company = $this->organisations->companyNames()[$companyId] ?? null;
        if ($words === [] || $company === null) {
            return null;
        }
        $rule = RoutingRule::query()->create([
            'name' => mb_substr($name, 0, 80),
            'position' => (int) RoutingRule::query()->max('position') + 1,
            'active' => false,
            'channels' => [],
            'mailbox_ids' => [],
            'words' => array_slice($words, 0, 50),
            'targets' => [['company_id' => $companyId, 'assign' => ['strategy' => 'workload']]],
            'pick' => 'all',
        ]);
        $rule->forceFill(['proposed_by' => $this->access->me()])->save();
        $admins = array_values(array_unique([...$this->people->withRole('group_owner', null), ...$this->people->withRole('group_admin', null)]));
        if ($admins !== []) {
            $this->people->notify($admins, new RulesToApprove($company, $this->links->routing()));
        }

        return $rule->id;
    }
}
