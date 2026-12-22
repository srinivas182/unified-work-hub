<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Models\Suggestion;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Notifications\WorkflowNotice;
use App\Modules\Workflows\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;

/** Staff suggest; admins accept into the draft (then test and switch on) or decline with a reply. */
final readonly class Suggestions
{
    public function __construct(
        private WorkflowAccess $access,
        private Workflows $workflows,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /** @param array<string, mixed> $definition */
    public function suggest(Workflow $workflow, array $definition, string $note): Suggestion
    {
        $this->access->assert(Permissions::SUGGEST, $workflow->company_id, 'You can’t suggest changes to this workflow.');
        Definition::from($definition);
        $s = Suggestion::create(['company_id' => $workflow->company_id, 'workflow_id' => $workflow->id, 'definition' => $definition, 'note' => $note, 'suggested_by' => $this->access->me(), 'status' => 'open']);
        $roles = $workflow->company_id === null ? [['group_owner', null], ['group_admin', null]] : [['company_owner', $workflow->company_id], ['company_admin', $workflow->company_id]];
        $admins = [];
        foreach ($roles as [$role, $company]) {
            $admins = [...$admins, ...$this->people->withRole($role, $company)];
        }
        $by = $this->people->names([$this->access->me()])[$this->access->me()] ?? 'Someone';
        $this->people->notify(array_values(array_diff(array_unique($admins), [$this->access->me()])), (new WorkflowNotice(
            "Suggested change: {$workflow->name}", ["{$by} suggested a change to the workflow “{$workflow->name}”:", "“{$note}”", 'Open the workflow to look at it, test it and accept or decline.'],
            $this->url($workflow), $workflow->name,
        ))->withBrand($this->organisations->mailBrand($workflow->company_id)));

        return $s;
    }

    /** @return Collection<int, Suggestion> */
    public function forWorkflow(Workflow $workflow): Collection
    {
        $q = Suggestion::query()->where('workflow_id', $workflow->id)->latest();
        if (! $this->access->can(Permissions::MANAGE, $workflow->company_id)) {
            $q->where('suggested_by', $this->access->me());
        }

        return $q->limit(50)->get();
    }

    public function decide(string $id, bool $accept, ?string $reply): Suggestion
    {
        $s = Suggestion::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That suggestion doesn’t exist.');
        $workflow = $this->access->workflow($s->workflow_id);
        $this->access->assert(Permissions::MANAGE, $workflow->company_id, 'Only admins can accept or decline suggestions.');
        if ($s->status !== 'open') {
            throw new ProblemException(409, 'already-decided', 'Already decided', 'This suggestion was already '.$s->status.'.');
        }
        if ($accept) {
            $this->workflows->saveDraft($workflow, $s->definition, null, null);
        }
        $s->fill(['status' => $accept ? 'accepted' : 'declined', 'decided_by' => $this->access->me(), 'reply' => $reply, 'decided_at' => now()])->save();
        $this->audit->record('workflows.suggestion.decided', 'workflow', $workflow->id, $workflow->company_id, ['after' => ['status' => $s->status]]);
        $this->people->notify([$s->suggested_by], (new WorkflowNotice(
            ($accept ? 'Suggestion accepted: ' : 'Suggestion declined: ').$workflow->name,
            array_values(array_filter([$accept ? 'Your suggestion is in the draft. An admin will test it and switch it on.' : 'Your suggestion wasn’t taken this time.', $reply !== null ? "They said: “{$reply}”" : null])),
            $this->url($workflow), $workflow->name,
        ))->withBrand($this->organisations->mailBrand($workflow->company_id)));

        return $s;
    }

    private function url(Workflow $workflow): string
    {
        $host = ($workflow->company_id !== null ? $this->organisations->companyHost($workflow->company_id) : null) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/workflows/'.$workflow->id;
    }
}
