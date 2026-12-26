<?php

declare(strict_types=1);

use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Targets\Models\TargetRule;
use App\Modules\Targets\Models\WorkingHours;
use App\Modules\Work\Models\JobType;
use App\Modules\Work\Models\TaskTemplate;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Workflow;
use App\Support\Modules\ModuleSwitches;
use Tests\Support\Workspace;

/*
 * Sprint 48A (ADR-0139): production set-up for each company from its staging set-up.
 * A set-up file carries how the work is set up, never people, clients or messages.
 */
beforeEach(function (): void {
    $this->staging = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->ws = $this->staging;
    $this->origin = 'http://'.$this->staging->host();
    $this->ekasi = $this->staging->companyId('Ekasi iT Solutions');
    $this->tech = $this->staging->addMember('staff', 'Ekasi iT Solutions');
    $tech = $this->tech->id;
    $ekasi = $this->ekasi;
    $julocode = $this->staging->companyId('Julocode');
    $this->staging->within(function () use ($tech, $ekasi, $julocode): void {
        app(ModuleSwitches::class)->turnOn('assets', $ekasi);
        JobType::create(['company_id' => $ekasi, 'key' => 'callout', 'name' => 'Call-out', 'statuses' => [['key' => 'new', 'name' => 'New', 'category' => 'open'], ['key' => 'done', 'name' => 'Done', 'category' => 'done']],
            'default_status' => 'new', 'is_default' => false, 'fields' => [['key' => 'site', 'label' => 'Site', 'type' => 'text', 'required' => true]]]);
        TaskTemplate::create(['company_id' => $ekasi, 'name' => 'Wi-Fi install', 'tasks' => [['title' => 'Survey the site', 'due_days' => 1, 'who' => $tech], ['title' => 'Mount access points', 'due_days' => 3]], 'created_by' => $tech]);
        $wf = Workflow::create(['company_id' => $ekasi, 'name' => 'Urgent call-outs', 'status' => 'on', 'created_by' => $tech]);
        $v = Version::create(['company_id' => $ekasi, 'workflow_id' => $wf->id, 'number' => 1, 'published_at' => now(), 'definition' => ['steps' => [
            ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [], 'next' => 'call'],
            ['id' => 'call', 'type' => 'task', 'title' => 'Call the client about {{job.reference}}', 'assign' => ['kind' => 'user', 'id' => $tech], 'due_in_minutes' => 30, 'next' => 'hand'],
            ['id' => 'hand', 'type' => 'handover', 'to_company' => $julocode, 'next' => null],
        ]]]);
        $wf->forceFill(['active_version_id' => $v->id])->save();
        RoutingRule::create(['name' => 'Websites to Julocode', 'position' => 1, 'active' => true, 'channels' => ['email'], 'mailbox_ids' => [(string) Str::uuid7()],
            'words' => ['website', 'app'], 'targets' => [['company_id' => $julocode, 'assign' => ['strategy' => 'workload']]], 'pick' => 'all']);
        TargetRule::create(['company_id' => $ekasi, 'name' => 'Urgent within 4 hours', 'priority' => 'urgent', 'respond_minutes' => 30, 'resolve_minutes' => 240, 'pause_statuses' => [],
            'remind_at' => 50, 'warn_at' => 75, 'escalation' => [['after_minutes' => 60, 'to' => [['kind' => 'user', 'id' => $tech], ['kind' => 'role', 'role' => 'company_admin']]]], 'active' => true]);
        WorkingHours::create(['company_id' => null, 'timezone' => 'Africa/Johannesburg', 'week' => [1 => [['08:00', '17:00']], 6 => [['08:00', '12:00']]], 'public_holidays' => true, 'closed_days' => []]);
    });
    $this->production = Workspace::create('Gatsheni Live', ['Ekasi iT Solutions', 'Julocode']);
});

function downloadSetup(): array
{
    test()->ws = test()->staging;
    test()->origin = 'http://'.test()->staging->host();
    actAs(test()->staging, test()->staging->owner);

    return api('GET', 'setup/bundle')->assertOk()->assertHeader('Content-Disposition')->json();
}

function inProduction(): void
{
    test()->ws = test()->production;
    test()->origin = 'http://'.test()->production->host();
    actAs(test()->production, test()->production->owner);
}

it('downloads the set-up without people, inboxes or contact details', function (): void {
    $bundle = downloadSetup();
    $json = json_encode($bundle, JSON_THROW_ON_ERROR);

    expect($bundle['format'])->toBe('uwh-setup')
        ->and(array_column($bundle['companies'], 'name'))->toBe(['Ekasi iT Solutions', 'Gatsheni Holdings', 'Julocode'])
        ->and(array_keys($bundle['sections']))->toEqualCanonicalizing(['companies', 'job_types', 'workflows', 'routing', 'targets'])
        // No person, inbox, company id or e-mail address leaves the workspace.
        ->and($json)->not->toContain($this->tech->id)
        ->and($json)->not->toContain($this->staging->owner->id)
        ->and($json)->not->toContain((string) $this->tech->email)
        ->and($json)->not->toContain($this->ekasi)
        ->and($json)->not->toContain('mailbox')
        ->and($json)->toContain('@company:c2');

    $workflow = $bundle['sections']['workflows'][0];
    expect($workflow['people_replaced'])->toBe(1)
        ->and($workflow['definition']['steps'][1]['assign'])->toBe(['kind' => 'job_owner']);
});

it('copies the set-up into production after the owner sees every change, switched off where it acts on its own', function (): void {
    $bundle = downloadSetup();
    inProduction();

    $preview = api('POST', 'setup/bundle/preview', ['bundle' => $bundle])->assertOk()->json('data');
    $prodEkasi = $this->production->companyId('Ekasi iT Solutions');
    $prodJulo = $this->production->companyId('Julocode');
    expect($preview['from'])->toBe('Gatsheni Holdings')
        ->and(collect($preview['companies'])->pluck('match', 'name')->all())->toBe(['Ekasi iT Solutions' => $prodEkasi, 'Gatsheni Holdings' => null, 'Julocode' => $prodJulo])
        ->and(collect($preview['sections'])->pluck('count', 'key')->all())->toMatchArray(['job_types' => 2, 'workflows' => 1, 'routing' => 1, 'targets' => 2])
        ->and(collect($preview['sections'])->firstWhere('key', 'workflows')['lines'][0])->toContain('choose people before switching it on');

    $map = collect($preview['companies'])->mapWithKeys(fn (array $c): array => [$c['ref'] => $c['match'] ?? $this->production->companyId('Gatsheni Live')])->all();
    $results = api('POST', 'setup/bundle/apply', ['bundle' => $bundle, 'companies' => $map])->assertOk()->json('data');
    expect(collect($results)->pluck('added', 'key')->all())->toMatchArray(['job_types' => 2, 'workflows' => 1, 'routing' => 1, 'targets' => 2]);

    $this->production->within(function () use ($prodEkasi, $prodJulo): void {
        expect(app(ModuleSwitches::class)->isOn('assets', $prodEkasi))->toBeTrue()
            ->and(JobType::query()->where('company_id', $prodEkasi)->where('key', 'callout')->value('name'))->toBe('Call-out')
            ->and(TaskTemplate::query()->where('company_id', $prodEkasi)->first()?->tasks)->toBe([['title' => 'Survey the site', 'due_days' => 1], ['title' => 'Mount access points', 'due_days' => 3]]);
        $wf = Workflow::query()->where('company_id', $prodEkasi)->firstOrFail();
        expect($wf->status)->toBe('draft')->and($wf->active_version_id)->toBeNull();
        $steps = Version::query()->where('workflow_id', $wf->id)->firstOrFail()->definition['steps'];
        expect($steps[1]['assign'])->toBe(['kind' => 'job_owner'])->and($steps[2]['to_company'])->toBe($prodJulo);
        $rule = RoutingRule::query()->firstOrFail();
        expect($rule->active)->toBeFalse()->and($rule->mailbox_ids)->toBe([])->and($rule->targets[0]['company_id'])->toBe($prodJulo);
        $target = TargetRule::query()->where('company_id', $prodEkasi)->firstOrFail();
        expect($target->escalation[0]['to'])->toBe([['kind' => 'owner'], ['kind' => 'role', 'role' => 'company_admin']])
            ->and(WorkingHours::query()->whereNull('company_id')->value('timezone'))->toBe('Africa/Johannesburg');
    });

    // Staging is untouched, and copying again adds nothing twice.
    $this->staging->within(fn () => expect(Workflow::query()->count())->toBe(1)->and(RoutingRule::query()->value('active'))->toBeTrue());
    $again = api('POST', 'setup/bundle/apply', ['bundle' => $bundle, 'companies' => $map])->assertOk()->json('data');
    expect(array_sum(array_column($again, 'added')))->toBe(collect($again)->firstWhere('key', 'companies')['added']);
});

it('refuses a changed file, a company from another workspace, and anyone but the group owner or admins', function (): void {
    $bundle = downloadSetup();
    inProduction();

    $changed = $bundle;
    $changed['sections']['workflows'][0]['name'] = 'Sneaky';
    api('POST', 'setup/bundle/preview', ['bundle' => $changed])->assertStatus(422)->assertJsonPath('type', fn (string $t): bool => str_ends_with($t, 'bad-bundle'));
    api('POST', 'setup/bundle/preview', ['bundle' => ['format' => 'other']])->assertStatus(422);

    // A company id from the staging workspace (another tenant) can't be a target.
    api('POST', 'setup/bundle/apply', ['bundle' => $bundle, 'companies' => ['c1' => $this->ekasi]])->assertStatus(422);
    $this->production->within(fn () => expect(JobType::query()->where('key', 'callout')->exists())->toBeFalse());

    $lerato = $this->production->addMember('company_owner', 'Ekasi iT Solutions');
    actAs($this->production, $lerato);
    api('GET', 'setup/bundle')->assertForbidden();
    api('POST', 'setup/bundle/preview', ['bundle' => $bundle])->assertForbidden();
});
