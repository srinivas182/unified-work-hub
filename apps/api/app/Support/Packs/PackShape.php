<?php

declare(strict_types=1);

namespace App\Support\Packs;

/**
 * The shape of an industry pack (ADR-0032), shared by HQ's template studio
 * (which writes packs) and company setup in the cells (which reads them).
 * Packs are data (ADR-0008): words to recognise the industry, wording,
 * job types with fields, starter workflows, suggested roles and routing words.
 */
final class PackShape
{
    public const FIELD_TYPES = ['text', 'long_text', 'number', 'money', 'date', 'select', 'checkbox', 'phone', 'email'];

    public const STATUS_PRESETS = ['quoted'];

    public const ROLES = ['supervisor', 'job_lead', 'staff', 'finance', 'hr', 'company_admin'];

    public const DASHBOARDS = ['company', 'team', 'me'];

    /**
     * Problems with a pack, in plain words (empty when it is fine).
     *
     * @param  array<mixed>  $pack
     * @param  list<string>|null  $workflowKeys  starter workflows that exist (null: not checked here, e.g. in HQ; cells check)
     * @return list<string>
     */
    public static function problems(array $pack, ?array $workflowKeys): array
    {
        $problems = [];
        if (! is_string($pack['name'] ?? null) || trim($pack['name']) === '' || mb_strlen($pack['name']) > 80) {
            $problems[] = 'Give the pack a name (up to 80 characters).';
        }
        foreach (['words', 'routing_words'] as $list) {
            if (! is_array($pack[$list] ?? []) || count((array) ($pack[$list] ?? [])) > 60) {
                $problems[] = "“{$list}” must be a list of up to 60 words.";
            }
        }
        $types = $pack['job_types'] ?? [];
        if (! is_array($types) || count($types) > 10) {
            $problems[] = 'A pack can have up to 10 job types.';
            $types = [];
        }
        foreach (array_values($types) as $i => $type) {
            $n = $i + 1;
            if (! is_array($type) || ! is_string($type['name'] ?? null) || trim($type['name']) === '') {
                $problems[] = "Job type {$n} needs a name.";

                continue;
            }
            if (isset($type['statuses']) && ! in_array($type['statuses'], self::STATUS_PRESETS, true)) {
                $problems[] = "Job type {$n}: statuses must be empty (the usual ones) or “quoted”.";
            }
            $keys = [];
            foreach (array_values((array) ($type['fields'] ?? [])) as $j => $f) {
                $m = $j + 1;
                $key = is_array($f) ? (string) ($f['key'] ?? '') : '';
                if (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) !== 1 || in_array($key, $keys, true)) {
                    $problems[] = "Job type {$n}, field {$m}: needs a different short name (lowercase letters, numbers and _).";
                }
                $keys[] = $key;
                if (! is_array($f) || ! is_string($f['label'] ?? null) || ! in_array($f['type'] ?? null, self::FIELD_TYPES, true)) {
                    $problems[] = "Job type {$n}, field {$m}: needs a label and a type.";
                } elseif ($f['type'] === 'select' && ((array) ($f['options'] ?? [])) === []) {
                    $problems[] = "Job type {$n}, field {$m}: a choice needs options.";
                }
            }
        }
        foreach ((array) ($pack['workflows'] ?? []) as $key) {
            if (! is_string($key) || ($workflowKeys !== null && ! in_array($key, $workflowKeys, true))) {
                $problems[] = 'Unknown starter workflow “'.(is_scalar($key) ? (string) $key : '?').'”.';
            }
        }
        foreach ((array) ($pack['roles'] ?? []) as $role) {
            if (! is_array($role) || ! in_array($role['role'] ?? null, self::ROLES, true)) {
                $problems[] = 'Suggested roles must be one of: '.implode(', ', self::ROLES).'.';
                break;
            }
        }
        $checks = $pack['checks'] ?? [];
        if (! is_array($checks) || count($checks) > 12 || array_filter($checks, fn ($k): bool => ! is_string($k) || preg_match('/^[a-z][a-z0-9-]{0,39}$/', $k) !== 1) !== []) {
            $problems[] = 'Checks must be up to 12 names of ready-made compliance checks.';
        }
        if (isset($pack['dashboard']) && ! in_array($pack['dashboard'], self::DASHBOARDS, true)) {
            $problems[] = 'Dashboard must be company, team or me.';
        }

        return $problems;
    }
}
