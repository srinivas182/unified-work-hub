<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Setup\Jobs\ReportWentLive;
use App\Modules\Setup\Models\Baseline;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Settings → Go live (Sprint 49A, ADR-0141): what's ready in each company, and the owner's
 * "We're live". Only the hosting safeguards are required (HQ moves the workspace to ready);
 * the rest are checks the owner can see and choose to finish first.
 */
final readonly class GoLive
{
    /** @var array<string, array{label: string, fix: string, link: string}> */
    public const CHECKS = [
        'setup' => ['label' => 'Set up how the company works', 'fix' => 'Copy the set-up from your practice workspace, or set it up from a description.', 'link' => '/settings/copy-setup'],
        'people' => ['label' => 'Staff invited and signed in', 'fix' => 'Invite your team from a spreadsheet.', 'link' => '/settings/import'],
        'work' => ['label' => 'Open work brought in', 'fix' => 'Import your open jobs, or add the first ones.', 'link' => '/settings/import'],
        'messages' => ['label' => 'WhatsApp or email connected', 'fix' => 'Connect the company’s WhatsApp number or an email inbox.', 'link' => '/settings/integrations'],
        'baseline' => ['label' => 'Starting point recorded', 'fix' => 'Write down how the company works today.', 'link' => '/settings/starting-point'],
    ];

    public function __construct(private Access $access, private Organisations $organisations, private WorkspaceStage $stage, private People $people,
        private Jobs $jobs, private IntegrationConnections $connections, private AuditTrail $audit, private Baselines $baselines) {}

    /**
     * @return array{stage: string, safeguards: bool, ready: int, total: int, companies: list<array{id: string, name: string, done: int, total: int, checks: list<array{key: string, label: string, done: bool, fix: string, link: string}>}>}
     */
    public function checklist(): array
    {
        $this->authorise();
        $names = $this->organisations->companyNames();
        $baselines = Baseline::query()->where('kind', 'before')->pluck('company_id')->unique()->all();
        $companies = [];
        $ready = $total = 0;
        foreach ($names as $id => $name) {
            $setup = $this->audit->firsts($id, ['setup.company.applied', 'setup.bundle.applied']) !== [];
            $stats = $this->jobs->stats(['company_id' => $id]);
            $done = [
                'setup' => $setup,
                'people' => count($this->people->assignable($id)) >= 2,
                'work' => $stats->open > 0 || $stats->created7d > 0,
                'messages' => $this->connections->connectedIn($id, 'whatsapp') !== [] || $this->connections->connectedIn($id, 'email_in') !== [],
                'baseline' => in_array($id, $baselines, true),
            ];
            $checks = [];
            foreach (self::CHECKS as $key => $c) {
                $checks[] = ['key' => $key, 'label' => $c['label'], 'done' => $done[$key], 'fix' => $c['fix'], 'link' => $c['link']];
            }
            $n = count(array_filter($done));
            $ready += $n;
            $total += count($done);
            $companies[] = ['id' => $id, 'name' => $name, 'done' => $n, 'total' => count($done), 'checks' => $checks];
        }
        $stage = $this->stage->current();

        return ['stage' => $stage, 'safeguards' => $stage !== WorkspaceStage::SETUP, 'ready' => $ready, 'total' => $total, 'companies' => $companies];
    }

    /**
     * The owner says "We're live": the stage moves to live here and at HQ, and each
     * company's numbers are measured, so the pilot has its go-live day on record.
     *
     * @return array{stage: string, measured: int}
     */
    public function goLive(string $groupId): array
    {
        $this->authorise();
        $stage = $this->stage->current();
        if ($stage === WorkspaceStage::LIVE) {
            return ['stage' => $stage, 'measured' => 0];
        }
        if ($stage !== WorkspaceStage::READY) {
            throw new ProblemException(409, 'safeguards-pending', 'Not yet', 'Unified Work Hub still has to confirm the hosting safeguards for your workspace. We’ll let you know as soon as it’s done.');
        }
        $this->stage->set($groupId, WorkspaceStage::LIVE);
        $measured = 0;
        foreach (array_keys($this->organisations->companyNames()) as $id) {
            if (in_array($id, $this->access->companiesWhere('setup.company.run'), true)) {
                $this->baselines->measure($id);
                $measured++;
            }
        }
        $this->audit->record('setup.workspace.went_live', 'group', $groupId, changes: ['after' => ['measured' => $measured]]);
        ReportWentLive::dispatch($groupId);

        return ['stage' => WorkspaceStage::LIVE, 'measured' => $measured];
    }

    private function authorise(): void
    {
        if (! $this->access->allowsGroupWide('setup.company.run')) {
            throw new AuthorizationException('Only the group’s owner or admins can take the workspace live.');
        }
    }
}
