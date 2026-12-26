<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\LaunchCheck;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Http;

/**
 * HQ → Launch readiness (Sprint 51, ADR-0144): every launch check in one list. Some are worked
 * out from the platform (safeguards, scope, industries, support line); the rest HQ confirms
 * with a note and a link to the evidence. The load test runs on staging from here.
 */
final readonly class LaunchReadiness
{
    /** Checks HQ confirms by hand, with evidence. @var array<string, array{label: string, why: string}> */
    public const MANUAL = [
        'pen_test_outside' => ['label' => 'Independent penetration test by an outside firm', 'why' => 'A firm that didn’t build it tries to break in; findings fixed before launch. Brief: docs/security/pen-test-brief.md.'],
        'load_test' => ['label' => 'Load test to the launch targets on staging', 'why' => '200 people at once: p95 under 500 ms, p99 under 1.5 s, under 1% errors.'],
        'dr_drill' => ['label' => 'Disaster-recovery drill in the last 90 days', 'why' => 'A cell restored from backup, and one workspace restored on its own (runbook: docs/operations/disaster-recovery.md).'],
        'popia_lawyer' => ['label' => 'POPIA review by a privacy lawyer', 'why' => 'The self-review (docs/security/popia-launch-review.md) checked by someone qualified.'],
    ];

    public function __construct(private CellFleet $fleet, private Safeguards $safeguards, private LaunchScope $scope, private PlatformSettings $settings, private HqAudit $audit) {}

    /** @return array{done: int, total: int, ready: bool, checks: list<array<string, mixed>>} */
    public function board(): array
    {
        $saved = LaunchCheck::query()->get()->keyBy('key');
        $checks = [];
        $checks[] = ['key' => 'pen_test_internal', 'label' => 'Internal penetration test and fixes', 'why' => 'Done in Sprint 31: docs/security/pen-test-2026-12.md.', 'kind' => 'built', 'done' => true];
        foreach (self::MANUAL as $key => $m) {
            $row = $saved->get($key);
            $checks[] = ['key' => $key, 'label' => $m['label'], 'why' => $m['why'], 'kind' => 'manual', 'done' => (bool) $row?->done, 'note' => $row?->note, 'link' => $row?->link,
                'done_by' => $row?->done_by, 'done_at' => $row?->done_at?->toIso8601String(), 'started_at' => $row?->started_at?->toIso8601String()];
        }
        $cells = array_filter($this->fleet->all(), fn (array $c): bool => $c['status'] === 'active');
        $safe = array_filter($cells, fn (array $c): bool => $this->safeguards->complete((string) $c['id']));
        $checks[] = ['key' => 'safeguards', 'label' => 'Hosting safeguards confirmed on every live cell', 'why' => count($safe).' of '.count($cells).' cells (HQ → Cells).', 'kind' => 'worked_out', 'done' => $cells !== [] && count($safe) === count($cells)];
        $scope = $this->scope->board();
        $checks[] = ['key' => 'scope', 'label' => 'Launch scope confirmed', 'why' => $scope['confirmed'] !== null ? 'Confirmed by '.$scope['confirmed']['by'].'.' : 'HQ → Launch scope.', 'kind' => 'worked_out', 'done' => $scope['confirmed'] !== null];
        $packsIn = array_filter($scope['items'], fn (array $i): bool => $i['kind'] === 'pack' && $i['decision'] === 'in');
        $fit = array_filter($packsIn, fn (array $i): bool => $i['fit'] !== null);
        $checks[] = ['key' => 'industries', 'label' => 'A founding business confirmed each industry in the launch fits', 'why' => count($fit).' of '.count($packsIn).' industries (HQ → Launch scope → Industries).', 'kind' => 'worked_out', 'done' => $packsIn !== [] && count($fit) === count($packsIn)];
        $support = $this->settings->value('our_whatsapp.support');
        $checks[] = ['key' => 'support', 'label' => 'Support line on WhatsApp, with hours, in the app and on the website', 'why' => $support !== '' ? 'Support '.$support.' · '.$this->settings->value('our_whatsapp.hours').'.' : 'HQ → Platform keys → Our WhatsApp.', 'kind' => 'worked_out', 'done' => $support !== ''];
        $checks[] = ['key' => 'help_centre', 'label' => 'Help centre for people using Unified Work Hub', 'why' => 'In the app (Help) and on the website (/help).', 'kind' => 'built', 'done' => true];
        $done = count(array_filter($checks, fn (array $c): bool => $c['done']));

        return ['done' => $done, 'total' => count($checks), 'ready' => $done === count($checks), 'checks' => $checks];
    }

    public function confirm(string $key, bool $done, ?string $note, ?string $link, HqStaff $staff): void
    {
        if (! isset(self::MANUAL[$key])) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That check is worked out by the platform, or doesn’t exist.');
        }
        if ($done && ($note === null || mb_strlen(trim($note)) < 5)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Say what was done, or where the evidence is.', ['errors' => ['note' => ['Say what was done, or where the evidence is.']]]);
        }
        LaunchCheck::query()->updateOrCreate(['key' => $key], ['done' => $done, 'note' => $note, 'link' => $link, 'done_by' => $done ? $staff->name : null, 'done_at' => $done ? now() : null]);
        $this->audit->record($done ? 'hq.launch_check.done' : 'hq.launch_check.reopened', 'launch_check', $key, ['after' => ['note' => $note, 'link' => $link]], $staff);
    }

    /**
     * Starts the load test on staging (GitHub Actions, `load-test.yml`), with the
     * repository and token from Platform keys → Cell building.
     *
     * @return array{started: bool, message: string}
     */
    public function startLoadTest(int $people, int $vus, string $duration, HqStaff $staff): array
    {
        $repo = $this->settings->value('provisioning.github_repo');
        $token = $this->settings->value('provisioning.github_token');
        if ($repo === '' || $token === '') {
            return ['started' => false, 'message' => 'Add the GitHub repository and token under Platform keys → Cell building first.'];
        }
        $r = Http::timeout(15)->withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->post("https://api.github.com/repos/{$repo}/actions/workflows/load-test.yml/dispatches", [
                'ref' => $this->settings->value('provisioning.ref'),
                'inputs' => ['people' => (string) $people, 'vus' => (string) $vus, 'duration' => $duration],
            ]);
        $started = $r->status() === 204;
        if ($started) {
            LaunchCheck::query()->updateOrCreate(['key' => 'load_test'], ['started_at' => now()]);
            $this->audit->record('hq.launch_check.load_test_started', 'launch_check', 'load_test', ['after' => ['people' => $people, 'vus' => $vus, 'duration' => $duration]], $staff);
        }

        return ['started' => $started, 'message' => $started
            ? "Started: {$vus} people at once for {$duration} on staging. The result appears in GitHub Actions (Load test) in about ".$this->minutes($duration).' minutes; confirm it here with the link.'
            : 'GitHub didn’t accept the request ('.$r->status().'). Check the token can run Actions on '.$repo.'.'];
    }

    private function minutes(string $duration): int
    {
        return (int) (preg_match('/^(\d+)m$/', $duration, $m) === 1 ? $m[1] : 10) + 5;
    }
}
