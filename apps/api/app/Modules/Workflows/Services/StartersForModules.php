<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Workflows\Contracts\WorkflowStarters;
use App\Modules\Workflows\Models\Workflow;

final readonly class StartersForModules implements WorkflowStarters
{
    public function __construct(private Workflows $workflows) {}

    public function starters(): array
    {
        $out = [];
        foreach (Templates::all() as $key => $t) {
            $out[] = ['key' => $key, 'name' => $t['name'], 'description' => $t['description']];
        }

        return $out;
    }

    public function draftFromStarter(string $companyId, string $key): array
    {
        // Once per company: setting up again doesn't pile up copies.
        $existing = Workflow::query()->where('company_id', $companyId)->where('template_key', $key)->first();
        $workflow = $existing ?? $this->workflows->create($companyId, Templates::all()[$key]['name'] ?? $key, null, $key, null);

        return ['id' => $workflow->id, 'name' => $workflow->name];
    }
}
