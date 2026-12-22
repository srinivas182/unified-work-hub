<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Routing\Models\Skill;
use App\Modules\Routing\Models\Turn;
use App\Modules\Work\Contracts\Jobs;
use Illuminate\Support\Facades\DB;

/**
 * Picks a company among several, and the person in a company who gets new
 * work: by workload (fewest open jobs), in turns, or by skill (then workload).
 */
final readonly class Assigner
{
    public function __construct(private People $people, private Jobs $jobs) {}

    /**
     * @param  list<string>  $companyIds
     */
    public function company(array $companyIds, string $pick, string $key): ?string
    {
        if ($companyIds === []) {
            return null;
        }
        if ($pick === 'workload') {
            $counts = $this->jobs->openInCompanies($companyIds);
            asort($counts);

            return (string) array_key_first($counts);
        }

        return $this->nextTurn("company:{$key}", $companyIds);
    }

    /** @param array{strategy: string, role?: string|null, skill?: string|null} $assign */
    public function person(string $companyId, array $assign): ?string
    {
        $strategy = $assign['strategy'];
        if ($strategy === 'none') {
            return null;
        }
        $role = $assign['role'] ?? null;
        $people = $role !== null && $role !== '' ? $this->people->withRole($role, $companyId) : array_column($this->people->assignable($companyId), 'id');
        $people = array_values(array_filter($people, fn (string $id): bool => $this->people->isAssignable($id, $companyId)));
        sort($people);
        if ($strategy === 'skill' && ($assign['skill'] ?? '') !== '') {
            $skilled = Skill::query()->where('company_id', $companyId)->where('skill', mb_strtolower((string) $assign['skill']))->pluck('user_id')->map(strval(...))->all();
            $withSkill = array_values(array_intersect($people === [] ? $skilled : $people, $skilled));
            $people = $withSkill !== [] ? $withSkill : $people;
        }
        if ($people === []) {
            return null;
        }
        if ($strategy === 'turns') {
            return $this->nextTurn("person:{$companyId}:".($role ?? 'any'), $people);
        }
        $counts = $this->jobs->openCounts($people, $companyId);
        asort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @param  list<string>  $options  sorted, so turns are stable
     */
    private function nextTurn(string $key, array $options): string
    {
        return DB::transaction(function () use ($key, $options): string {
            $turn = Turn::query()->lockForUpdate()->find($key) ?? new Turn(['key' => $key, 'position' => 0]);
            $choice = $options[$turn->position % count($options)];
            $turn->position = ($turn->position + 1) % 100000;
            $turn->save();

            return $choice;
        });
    }
}
