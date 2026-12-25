<?php

declare(strict_types=1);

use App\Support\Ai\LanguageModel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ScriptedModel;
use Tests\Support\Workspace;

/*
 * Sprint 47B done-when, as an automated acceptance run (ADR-0138): a staff
 * member, a company admin and a group owner each complete five everyday tasks
 * by talking to the assistant, every change confirmed and audited. The model
 * is scripted; everything else is the real product. The same run is repeated
 * by real people on staging in the pilot (Sprint 48).
 */
beforeEach(function (): void {
    $this->model = new ScriptedModel;
    app()->instance(LanguageModel::class, $this->model);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    // The staff member runs this job, so they may change it (their role allows changing their own jobs).
    $this->job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install new router', 'owner_id' => $this->staff->id])->assertCreated()->json('data.id');
    $this->task = api('POST', "jobs/{$this->job}/tasks", ['title' => 'Run the cable', 'owner_id' => $this->staff->id])->assertCreated()->json('data.id');
    $this->confirmed = 0;
});

/** One task: say something; if it drafted a change, confirm it. Returns what the assistant ended with. */
function task(?string $company, string $text, array $script): array
{
    test()->model->replies = $script;
    $c = api('POST', 'buddy/messages', ['text' => $text, 'company_id' => $company])->assertOk()->json('data');
    $last = end($c['messages']);
    if ($last['plan'] !== null) {
        $c = api('POST', "buddy/plans/{$last['plan']['id']}/confirm")->assertOk()->json('data');
        $last = end($c['messages']);
        expect($last['plan']['status'])->toBe('done', $text.': '.json_encode($last['plan']['results']));
        test()->confirmed++;
    }

    return $last;
}

$look = fn (string $action, array $input, string $reply): array => [json_encode(['reply' => '', 'look' => [['action' => $action, 'input' => $input]]]), json_encode(['reply' => $reply])];
$do = fn (string $action, array $input, string $summary): array => [json_encode(['reply' => 'OK?', 'do' => [['action' => $action, 'input' => $input, 'summary' => $summary]]])];

it('lets a staff member, a company admin and a group owner each do five everyday tasks, every change confirmed and audited', function () use ($look, $do): void {
    // Staff member.
    actAs($this->ws, $this->staff);
    expect(task($this->ekasi, 'What’s on my plate?', $look('work.my-tasks', [], 'Run the cable.'))['looked_at'])->toBe(['work.my-tasks']);
    task($this->ekasi, 'Add "Test the Wi-Fi" to the router job', $do('work.add-task', ['job' => $this->job, 'title' => 'Test the Wi-Fi', 'owner_id' => $this->staff->id], 'Add Test the Wi-Fi'));
    task($this->ekasi, 'Tell the team the cable is in', $do('work.comment', ['job' => $this->job, 'body' => 'Cable is in.'], 'Comment: Cable is in'));
    task($this->ekasi, 'I finished the cable', $do('work.update-task', ['task' => $this->task, 'done' => true], 'Tick off Run the cable'));
    expect(task($this->ekasi, 'Find the router job', $look('home.search', ['q' => 'router'], 'Install new router.'))['looked_at'])->toBe(['home.search']);

    // Company admin.
    actAs($this->ws, $this->admin);
    task($this->ekasi, 'New job: service the printers at Soweto Pharmacy', $do('work.create-job', ['title' => 'Service printers at Soweto Pharmacy'], 'Add the job'));
    $printers = $this->ws->within(fn () => (string) DB::table('work_jobs')->where('title', 'Service printers at Soweto Pharmacy')->value('id'));
    task($this->ekasi, 'Make it due on Friday', $do('work.update-job', ['job' => $printers, 'due_at' => '2027-01-08 16:00:00'], 'Due Friday 8 January'));
    task($this->ekasi, 'Give the staff member a task to bring toner', $do('work.add-task', ['job' => $printers, 'title' => 'Bring toner', 'owner_id' => $this->staff->id], 'Add Bring toner'));
    expect(task($this->ekasi, 'Anything waiting for my approval?', $look('approvals.waiting', [], 'Nothing waiting.'))['looked_at'])->toBe(['approvals.waiting']);
    expect(task($this->ekasi, 'Which jobs are open?', $look('work.find-jobs', [], 'Two jobs are open.'))['looked_at'])->toBe(['work.find-jobs']);

    // Group owner, across the group.
    actAs($this->ws, $this->ws->owner);
    expect(task(null, 'How’s my day?', $look('home.today', [], 'Two open jobs in Ekasi.'))['looked_at'])->toBe(['home.today']);
    task(null, 'New Julocode job: build the booking app', $do('work.create-job', ['company_id' => $this->julocode, 'title' => 'Build the booking app'], 'Add the job in Julocode'));
    $app = $this->ws->within(fn () => (string) DB::table('work_jobs')->where('title', 'Build the booking app')->value('id'));
    task(null, 'Rename it to Booking app v1', $do('work.update-job', ['job' => $app, 'title' => 'Booking app v1'], 'Rename to Booking app v1'));
    task(null, 'Note that the client wants it by March', $do('work.comment', ['job' => $app, 'body' => 'Client wants it by March.'], 'Comment on the job'));
    expect(task(null, 'Find everything about printers', $look('home.search', ['q' => 'printers'], 'Service printers at Soweto Pharmacy.'))['looked_at'])->toBe(['home.search']);

    // Every change happened, in the right company, and every confirmation is audited.
    $this->ws->within(function (): void {
        expect(DB::table('work_job_tasks')->where('id', $this->task)->value('done_at'))->not->toBeNull()
            ->and(DB::table('work_job_tasks')->whereIn('title', ['Test the Wi-Fi', 'Bring toner'])->count())->toBe(2)
            ->and(DB::table('work_jobs')->where('title', 'Booking app v1')->value('company_id'))->toBe($this->julocode)
            ->and(DB::table('work_jobs')->where('title', 'Service printers at Soweto Pharmacy')->value('due_at'))->not->toBeNull()
            ->and(DB::table('audit_events')->where('action', 'buddy.plan.confirmed')->count())->toBe(9);
    });
    expect($this->confirmed)->toBe(9);
});
