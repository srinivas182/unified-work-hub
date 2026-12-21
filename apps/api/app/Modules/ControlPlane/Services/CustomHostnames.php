<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\CustomHostnameProvider;
use App\Modules\ControlPlane\Models\CustomHostname;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Support\Http\ProblemException;

/** Customers' own domains: registered with Cloudflare for the cell that hosts the group. */
final readonly class CustomHostnames
{
    public function __construct(private CustomHostnameProvider $provider) {}

    public function create(string $cellKey, string $groupId, string $host): CustomHostname
    {
        $this->assertCellHostsGroup($cellKey, $groupId);

        $existing = CustomHostname::query()->find($host);
        $takenInDirectory = DirectoryHost::query()->where('host', $host)->where('group_id', '!=', $groupId)->exists();
        if (($existing !== null && $existing->group_id !== $groupId) || $takenInDirectory) {
            throw new ProblemException(409, 'host-taken', 'Web address in use', "{$host} already belongs to another workspace.");
        }
        if ($existing !== null) {
            return $existing;
        }

        $state = $this->provider->create($host);

        return CustomHostname::create([
            'host' => $host,
            'group_id' => $groupId,
            'provider_id' => $state['provider_id'],
            'status' => $state['status'],
            'dns_records' => $this->records($host, $state['records']),
            'failure_reason' => $state['failure_reason'],
        ]);
    }

    public function refresh(string $cellKey, string $host): CustomHostname
    {
        $hostname = $this->owned($cellKey, $host);
        if ($hostname->provider_id !== null) {
            $state = $this->provider->status($hostname->provider_id);
            $hostname->fill([
                'status' => $state['status'],
                'failure_reason' => $state['failure_reason'],
                'dns_records' => $state['records'] !== [] ? $this->records($host, $state['records']) : $hostname->dns_records,
            ])->save();
        }

        return $hostname;
    }

    public function delete(string $cellKey, string $host): void
    {
        $hostname = CustomHostname::query()->find($host);
        if ($hostname === null) {
            return;
        }
        $this->assertCellHostsGroup($cellKey, $hostname->group_id);

        if ($hostname->provider_id !== null) {
            $this->provider->delete($hostname->provider_id);
        }
        $hostname->delete();
    }

    /**
     * The CNAME the customer adds, then any records the provider asks for.
     *
     * @param  list<array{type: string, name: string, value: string, purpose: string}>  $providerRecords
     * @return list<array{type: string, name: string, value: string, purpose: string}>
     */
    private function records(string $host, array $providerRecords): array
    {
        return [
            ['type' => 'CNAME', 'name' => $host, 'value' => (string) config('uwh.custom_domains.cname_target'), 'purpose' => 'routing'],
            ...$providerRecords,
        ];
    }

    private function owned(string $cellKey, string $host): CustomHostname
    {
        $hostname = CustomHostname::query()->find($host)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'We could not find that domain.');
        $this->assertCellHostsGroup($cellKey, $hostname->group_id);

        return $hostname;
    }

    private function assertCellHostsGroup(string $cellKey, string $groupId): void
    {
        $group = DirectoryGroup::query()->with('cell')->find($groupId);
        if ($group === null || $group->cell?->key !== $cellKey) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can manage its domains.');
        }
    }
}
