<?php

declare(strict_types=1);

namespace App\Modules\Work\Setup;

use App\Modules\Work\Models\JobType;
use App\Modules\Work\Models\TaskTemplate;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;

/** Copying job types (their statuses and form fields) and checklists (Sprint 48A, ADR-0139). */
final readonly class JobTypeSetupSection implements SetupSection
{
    public function key(): string
    {
        return 'job_types';
    }

    public function label(): string
    {
        return 'Job types and checklists';
    }

    public function export(array $refs): array
    {
        $items = [];
        foreach (JobType::query()->where(fn ($q) => $q->whereIn('company_id', array_keys($refs))->orWhereNull('company_id'))->whereNull('archived_at')->orderBy('created_at')->get() as $t) {
            $items[] = SetupRefs::out(['kind' => 'job_type', 'company' => $t->company_id ?? SetupRefs::GROUP, 'key' => $t->key, 'name' => $t->name, 'statuses' => $t->statuses,
                'default_status' => $t->default_status, 'is_default' => $t->is_default, 'fields' => $t->fields], $refs);
        }
        foreach (TaskTemplate::query()->whereIn('company_id', array_keys($refs))->orderBy('created_at')->get() as $c) {
            $items[] = SetupRefs::out(['kind' => 'checklist', 'company' => $c->company_id, 'name' => $c->name, 'tasks' => $c->tasks], $refs);
        }

        return $items;
    }

    public function describe(array $items): array
    {
        return array_map(fn (array $i): string => ($i['kind'] ?? null) === 'checklist'
            ? 'Checklist “'.SetupRefs::text($i, 'name', 80, '?').'” ('.count((array) ($i['tasks'] ?? [])).' tasks)'
            : 'Job type “'.SetupRefs::text($i, 'name', 80, '?').'” ('.count((array) ($i['statuses'] ?? [])).' statuses, '.count((array) ($i['fields'] ?? [])).' fields)', $items);
    }

    public function import(array $items): array
    {
        $added = $skipped = 0;
        foreach ($items as $i) {
            $company = SetupRefs::owner($i);
            $name = SetupRefs::text($i, 'name', 80);
            if ($company === false || $name === null || ($company === null && ($i['kind'] ?? null) === 'checklist')) {
                $skipped++;

                continue;
            }
            if (($i['kind'] ?? null) === 'checklist') {
                $tasks = array_values(array_filter((array) ($i['tasks'] ?? []), fn (mixed $t): bool => is_array($t) && is_string($t['title'] ?? null)));
                if (TaskTemplate::query()->where('company_id', $company)->where('name', $name)->exists() || $tasks === []) {
                    $skipped++;

                    continue;
                }
                TaskTemplate::create(['company_id' => $company, 'name' => $name, 'tasks' => array_map(fn (array $t): array => ['title' => mb_substr((string) $t['title'], 0, 200),
                    'due_days' => is_int($t['due_days'] ?? null) ? $t['due_days'] : null], array_slice($tasks, 0, 100))]);
                $added++;

                continue;
            }
            $key = SetupRefs::text($i, 'key', 40);
            $statuses = array_values(array_filter((array) ($i['statuses'] ?? []), 'is_array'));
            if ($key === null || preg_match('/^[a-z0-9_]+$/', $key) !== 1 || $statuses === [] || JobType::query()->where('company_id', $company)->where('key', $key)->whereNull('archived_at')->exists()) {
                $skipped++;

                continue;
            }
            JobType::create(['company_id' => $company, 'key' => $key, 'name' => $name, 'statuses' => array_slice($statuses, 0, 30),
                'default_status' => SetupRefs::text($i, 'default_status', 40, (string) ($statuses[0]['key'] ?? 'new')), 'is_default' => false,
                'fields' => array_slice(array_values(array_filter((array) ($i['fields'] ?? []), 'is_array')), 0, 60)]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'notes' => []];
    }
}
