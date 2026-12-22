<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Models\RoutingSettings;
use App\Modules\Routing\Models\Skill;
use App\Modules\Routing\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** The group's routing rules and settings, and people's skills per company. Rules are data (ADR-0008). */
final readonly class RoutingSetup
{
    /** Roles routing may give work to inside a company. */
    public const ROLES = ['staff', 'job_lead', 'supervisor', 'company_admin', 'company_owner', 'finance', 'hr'];

    public function __construct(private RoutingAccess $access, private Organisations $organisations, private People $people, private AuditTrail $audit) {}

    /** @return Collection<int, RoutingRule> */
    public function rules(): Collection
    {
        return RoutingRule::query()->orderBy('position')->orderBy('created_at')->get();
    }

    /**
     * @param  array{name: string, active: bool, channels: list<string>, mailbox_ids: list<string>, words: list<string>, targets: list<array{company_id: string, assign: array{strategy: string, role?: string|null, skill?: string|null}}>, pick: string, position?: int|null}  $input
     */
    public function save(?RoutingRule $rule, array $input): RoutingRule
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can change how requests are sent to companies.');
        $names = $this->organisations->companyNames();
        $errors = [];
        $targets = [];
        foreach ($input['targets'] as $i => $t) {
            if (! isset($names[$t['company_id']])) {
                $errors["targets.{$i}.company_id"] = ['Choose a company in your group.'];

                continue;
            }
            $strategy = $t['assign']['strategy'];
            $role = $t['assign']['role'] ?? null;
            $skill = isset($t['assign']['skill']) ? mb_strtolower(trim((string) $t['assign']['skill'])) : null;
            if ($role !== null && $role !== '' && ! in_array($role, self::ROLES, true)) {
                $errors["targets.{$i}.assign.role"] = ['Choose one of the roles.'];
            }
            if ($strategy === 'skill' && ($skill === null || $skill === '')) {
                $errors["targets.{$i}.assign.skill"] = ['Say which skill.'];
            }
            $targets[] = ['company_id' => $t['company_id'], 'assign' => array_filter(['strategy' => $strategy, 'role' => $role !== '' ? $role : null, 'skill' => $skill !== '' ? $skill : null], fn (mixed $v): bool => $v !== null)];
        }
        $words = array_values(array_unique(array_filter(array_map(fn (string $w): string => mb_strtolower(trim($w)), $input['words']), fn (string $w): bool => $w !== '')));
        if ($targets === [] && $errors === []) {
            $errors['targets'] = ['Choose at least one company.'];
        }
        if ($words === [] && $input['channels'] === [] && $input['mailbox_ids'] === []) {
            $errors['words'] = ['Add words to look for, or choose a channel or mailbox, so the rule doesn’t catch everything.'];
        }
        if ($errors !== []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Please check the rule.', ['errors' => $errors]);
        }
        $values = [
            'name' => trim($input['name']),
            'active' => $input['active'],
            'channels' => array_values(array_unique($input['channels'])),
            'mailbox_ids' => array_values(array_unique($input['mailbox_ids'])),
            'words' => $words,
            'targets' => $targets,
            'pick' => $input['pick'],
        ];
        if ($rule === null) {
            $values['position'] = $input['position'] ?? ((int) RoutingRule::query()->max('position') + 1);
            $rule = RoutingRule::query()->create($values);
        } else {
            if (isset($input['position'])) {
                $values['position'] = $input['position'];
            }
            $rule->fill($values)->save();
        }
        $this->audit->record('routing.rule.saved', 'routing_rule', $rule->id, null, ['after' => ['name' => $rule->name, 'words' => $rule->words, 'companies' => array_column($rule->targets, 'company_id')]]);

        return $rule;
    }

    /** Switches on a rule a company proposed. */
    public function approve(RoutingRule $rule): RoutingRule
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can change how requests are sent to companies.');
        $rule->forceFill(['active' => true, 'proposed_by' => null])->save();
        $this->audit->record('routing.rule.saved', 'routing_rule', $rule->id, null, ['after' => ['name' => $rule->name, 'approved' => true]]);

        return $rule;
    }

    public function delete(RoutingRule $rule): void
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can change how requests are sent to companies.');
        $this->audit->record('routing.rule.deleted', 'routing_rule', $rule->id, null, ['before' => ['name' => $rule->name]]);
        $rule->delete();
    }

    public function rule(string $id): RoutingRule
    {
        return RoutingRule::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This rule doesn’t exist.');
    }

    /** @param array{auto_route: bool, known_clients_first: bool, triage_minutes: int} $input */
    public function saveSettings(array $input): RoutingSettings
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can change how requests are sent to companies.');
        $settings = RoutingSettings::query()->first() ?? new RoutingSettings;
        $settings->fill($input)->save();
        $this->audit->record('routing.settings.saved', 'routing_settings', null, null, ['after' => $input]);

        return $settings;
    }

    /**
     * Everyone who can be given work in the company, with their skills.
     *
     * @return list<array{id: string, name: string, skills: list<string>}>
     */
    public function skills(string $companyId): array
    {
        $this->assertSkills($companyId);
        $byUser = [];
        foreach (Skill::query()->where('company_id', $companyId)->orderBy('skill')->get() as $s) {
            $byUser[$s->user_id][] = $s->skill;
        }

        return array_map(fn (array $p): array => ['id' => $p['id'], 'name' => $p['name'], 'skills' => $byUser[$p['id']] ?? []], $this->people->assignable($companyId));
    }

    /** @param list<string> $skills */
    public function setSkills(string $companyId, string $userId, array $skills): void
    {
        $this->assertSkills($companyId);
        if (! $this->people->isAssignable($userId, $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone who works in this company.', ['errors' => ['user_id' => ['Choose someone who works in this company.']]]);
        }
        $clean = array_values(array_unique(array_filter(array_map(fn (string $s): string => mb_substr(mb_strtolower(trim($s)), 0, 40), $skills), fn (string $s): bool => $s !== '')));
        DB::transaction(function () use ($companyId, $userId, $clean): void {
            Skill::query()->where('company_id', $companyId)->where('user_id', $userId)->whereNotIn('skill', $clean === [] ? [''] : $clean)->delete();
            foreach ($clean as $skill) {
                Skill::query()->firstOrCreate(['company_id' => $companyId, 'user_id' => $userId, 'skill' => $skill]);
            }
        });
    }

    private function assertSkills(string $companyId): void
    {
        if (! $this->access->inCompany(Permissions::SKILLS, $companyId) && ! $this->access->groupWide(Permissions::SKILLS)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change skills in this company.');
        }
    }
}
