<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Cells;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\PlatformSettings;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Http;

/**
 * An enterprise cell in one step (Sprint 47A, ADR-0133): HQ picks the
 * customer, region and size; the control plane records the cell with a
 * ticket; GitHub Actions builds it (Terraform, Kubernetes, migrations, health
 * check) and reports back. Nobody runs a command.
 */
final readonly class EnterpriseCells
{
    public function __construct(private CellFleet $fleet, private Customers $customers, private PlatformSettings $settings, private HqAudit $audit) {}

    /**
     * @return array{cell: array<string, mixed>, started: bool, message: string}
     */
    public function request(?string $groupId, string $region, string $size, HqStaff $staff, bool $moveWhenReady = false): array
    {
        if (! array_key_exists($region, (array) config('uwh.cells.regions')) || ! array_key_exists($size, (array) config('uwh.cells.sizes'))) {
            throw new ProblemException(422, 'bad-choice', 'Choose a region and size', 'Pick one of the regions and sizes listed.');
        }
        if ($groupId !== null && $this->customers->find($groupId) === null) {
            throw new ProblemException(404, 'not-found', 'Customer not found', 'That customer doesn’t exist.');
        }
        // No customer: a new shared cell, for more room (Sprint 47A-3).
        $made = $this->fleet->request(['kind' => $groupId === null ? 'shared' : 'enterprise', 'region' => $region, 'size' => $size, 'dedicated_group_id' => $groupId, 'requested_by' => $staff->name, 'move_group_when_ready' => $moveWhenReady]);
        $this->audit->record('hq.cell.requested', 'cell', $made['id'], ['after' => ['key' => $made['key'], 'region' => $region, 'size' => $size, 'group' => $groupId]], $staff);

        return $this->start($made, $region, $size);
    }

    /** @return array{cell: array<string, mixed>, started: bool, message: string} */
    public function retry(string $cellId, HqStaff $staff): array
    {
        $cell = $this->fleet->find($cellId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That cell doesn’t exist.');
        $made = $this->fleet->retry($cellId);
        $this->audit->record('hq.cell.retried', 'cell', $cellId, ['after' => ['key' => $made['key']]], $staff);

        return $this->start($made, (string) $cell['region'], (string) ($cell['size'] ?? 'small'));
    }

    /**
     * @param  array{id: string, key: string, origin_url: string, ticket: string}  $made
     * @return array{cell: array<string, mixed>, started: bool, message: string}
     */
    private function start(array $made, string $region, string $size): array
    {
        $repo = $this->settings->value('provisioning.github_repo');
        $token = $this->settings->value('provisioning.github_token');
        $started = false;
        if ($repo !== '' && $token !== '') {
            $r = Http::timeout(15)->withToken($token)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->post("https://api.github.com/repos/{$repo}/actions/workflows/".rawurlencode($this->settings->value('provisioning.workflow')).'/dispatches', [
                    'ref' => $this->settings->value('provisioning.ref'),
                    'inputs' => ['cell_key' => $made['key'], 'region' => $region, 'size' => $size, 'origin_url' => $made['origin_url'],
                        'control_plane_url' => 'https://app.'.config('uwh.platform_domain'), 'ticket' => $made['ticket']],
                ]);
            $started = $r->status() === 204;
        }
        $message = $started ? 'Building. This page shows each step as it finishes.'
            : ($repo === '' || $token === '' ? 'Waiting: add the GitHub repository and token under Platform keys → Cell building, then press Start again.'
                : 'GitHub didn’t start the build. Check the token and workflow under Platform keys, then press Start again.');

        return ['cell' => (array) $this->fleet->find($made['id']), 'started' => $started, 'message' => $message];
    }
}
