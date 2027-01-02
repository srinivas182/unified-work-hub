<?php

declare(strict_types=1);

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Leave\Events\LeaveRequested;
use App\Modules\Workflows\Engine\Triggers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * R4 (ADR-0170): workflows start from other modules' events, not only jobs.
 * Only a workflow whose trigger and conditions match does anything; it then
 * gets a small job named after what happened, and its steps work as usual.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
});

function publishFlow(object $t, string $event, array $conditions, array $more = []): string
{
    actAs($t->ws, $t->owner);
    $wf = api('POST', 'workflows', ['company_id' => $t->ekasi, 'name' => 'From '.$event])->assertCreated()->json('data');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [
        ['id' => 'start', 'type' => 'trigger', 'event' => $event, 'conditions' => $conditions, 'next' => 'check'],
        ['id' => 'check', 'type' => 'task', 'title' => 'Check it: {{job.title}}', 'assign' => ['kind' => 'role', 'role' => 'finance'], 'wait' => false, 'next' => null],
        ...$more,
    ]]])->assertOk();
    api('POST', "workflows/{$wf['id']}/publish")->assertOk();

    return $wf['id'];
}

function workflowJobs(object $t): array
{
    return $t->ws->within(fn () => DB::table('work_jobs')->where('source_module', 'workflows')->pluck('title')->all());
}

it('starts a workflow when a big invoice is issued, and does nothing for a small one', function (): void {
    publishFlow($this, 'invoice.issued', [['field' => 'event.amount', 'op' => 'gte', 'value' => 50000]]);
    $group = $this->ws->group->id;
    InvoiceIssued::dispatch($group, $this->ekasi, (string) Str::uuid7(), 'invoice', 'INV-0007', '2027-03-01', null, 6000000, 900000, 6900000);
    InvoiceIssued::dispatch($group, $this->ekasi, (string) Str::uuid7(), 'invoice', 'INV-0008', '2027-03-01', null, 100000, 15000, 115000);
    expect(workflowJobs($this))->toBe(['Invoice INV-0007 issued']);
    $task = $this->ws->within(fn () => DB::table('work_job_tasks')->where('title', 'Check it: Invoice INV-0007 issued')->first());
    expect($task)->not->toBeNull()->and($task->owner_id)->toBe($this->finance->id);
});

it('starts a workflow when someone asks for leave for more than five days, only in its own company', function (): void {
    publishFlow($this, 'leave.requested', [['field' => 'event.days', 'op' => 'gt', 'value' => 5]]);
    $group = $this->ws->group->id;
    LeaveRequested::dispatch($group, $this->ekasi, (string) Str::uuid7(), 10.0, 'Annual leave', 'Thabo Khumalo', false);
    LeaveRequested::dispatch($group, $this->ekasi, (string) Str::uuid7(), 2.0, 'Annual leave', 'Nomsa Mahlangu', false);
    LeaveRequested::dispatch($group, $this->julocode, (string) Str::uuid7(), 12.0, 'Annual leave', 'Lindiwe Sithole', false);
    expect(workflowJobs($this))->toBe(['Leave: Thabo Khumalo asked for 10 days of Annual leave']);
});

it('refuses a trigger it doesn’t know, and describes the new ones in plain words', function (): void {
    actAs($this->ws, $this->owner);
    $wf = api('POST', 'workflows', ['company_id' => $this->ekasi, 'name' => 'Bad'])->json('data');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [['id' => 'start', 'type' => 'trigger', 'event' => 'moon.landed', 'conditions' => [], 'next' => null]]]])->assertUnprocessable();
    expect(Triggers::ALL['payment.received']['label'])->toBe('a client pays an invoice')
        ->and(count(Triggers::keys()))->toBeGreaterThan(15);
});

it('starts from a real invoice issued in the app', function (): void {
    publishFlow($this, 'invoice.issued', []);
    actAs($this->ws, $this->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789'])->assertOk();
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'], 'lines' => [['kind' => 'item', 'description' => 'Router', 'quantity_milli' => 1000, 'unit_price_minor' => 100000]]])->assertOk();
    $number = api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data.number');
    expect(workflowJobs($this))->toBe(["Invoice {$number} issued"]);
});

it('offers the same triggers in the web builder as the server accepts', function (): void {
    $ts = (string) file_get_contents(base_path('../web/src/lib/workflowTriggers.ts'));
    preg_match_all("/value: '([a-z_]+\\.[a-z_]+)',\\s*label:/", $ts, $m);
    expect(array_values(array_unique($m[1])))->toEqualCanonicalizing(Triggers::keys());
});

it('offers ready-made workflows for the new triggers that pass the rules and start from a template', function (): void {
    actAs($this->ws, $this->owner);
    foreach (['overdue-invoice', 'big-expense', 'long-leave', 'deal-won'] as $template) {
        $wf = api('POST', 'workflows', ['company_id' => $this->ekasi, 'name' => $template, 'template' => $template])->assertCreated()->json('data');
        api('POST', "workflows/{$wf['id']}/publish")->assertOk();
    }
    LeaveRequested::dispatch($this->ws->group->id, $this->ekasi, (string) Str::uuid7(), 7.0, 'Annual leave', 'Thabo Khumalo', false);
    expect(workflowJobs($this))->toBe(['Leave: Thabo Khumalo asked for 7 days of Annual leave']);
});
