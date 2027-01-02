<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

/** A workflow in a few plain sentences, for lists, emails and checking a draft made by chat or voice. */
final class Describer
{
    private const ROLES = [
        'supervisor' => 'supervisor', 'company_owner' => 'company owner', 'company_admin' => 'company admin', 'finance' => 'finance',
        'hr' => 'HR', 'group_owner' => 'group owner', 'group_admin' => 'group admin', 'staff' => 'staff member', 'job_lead' => 'job lead',
    ];

    private const EVENTS = ['job.created' => 'a job is created', 'job.status_changed' => 'a job changes status', 'job.priority_changed' => 'a job’s priority changes'];

    /** @param array<string, string> $companies id => name */
    public static function summary(Definition $def, array $companies = []): string
    {
        $seen = [];
        $trigger = $def->trigger();
        $when = 'When '.(Triggers::ALL[$trigger['event']]['label'] ?? self::EVENTS[$trigger['event']] ?? 'something happens');
        $conds = (array) ($trigger['conditions'] ?? []);
        if ($conds !== []) {
            $when .= ' and '.implode(' and ', array_map(fn (mixed $c): string => is_array($c) ? self::condition($c) : '', $conds));
        }
        $rest = self::chain($def, is_string($trigger['next'] ?? null) ? $trigger['next'] : null, $companies, $seen);

        return $when.': '.($rest === '' ? 'nothing happens yet.' : lcfirst($rest));
    }

    /**
     * @param  array<string, string>  $companies
     * @param  array<string, true>  $seen
     */
    private static function chain(Definition $def, ?string $id, array $companies, array &$seen): string
    {
        $parts = [];
        while ($id !== null && ! isset($seen[$id]) && isset($def->steps[$id])) {
            $seen[$id] = true;
            $s = $def->steps[$id];
            switch ($s['type']) {
                case 'condition':
                    // Each branch reads on its own, even if both end at the same step.
                    $seenYes = $seen;
                    $seenNo = $seen;
                    $yes = lcfirst(self::chain($def, is_string($s['then'] ?? null) ? $s['then'] : null, $companies, $seenYes));
                    $no = lcfirst(self::chain($def, is_string($s['else'] ?? null) ? $s['else'] : null, $companies, $seenNo));
                    $parts[] = 'if '.implode(($s['match'] ?? 'all') === 'any' ? ' or ' : ' and ', array_map(fn (mixed $c): string => is_array($c) ? self::condition($c) : '', (array) $s['conditions']))
                        .', '.rtrim($yes !== '' ? $yes : 'nothing more', '.').($no !== '' ? '; otherwise '.rtrim($no, '.') : '');
                    $id = null;
                    break;
                case 'approval':
                    $seenOk = $seen;
                    $seenNot = $seen;
                    $ok = lcfirst(self::chain($def, is_string($s['approved'] ?? null) ? $s['approved'] : null, $companies, $seenOk));
                    $notOk = lcfirst(self::chain($def, is_string($s['rejected'] ?? null) ? $s['rejected'] : null, $companies, $seenNot));
                    $parts[] = 'ask for approval of the '.($s['subject_type'] ?? 'request').($ok !== '' ? '; once approved, '.rtrim($ok, '.') : '').($notOk !== '' ? '; if not, '.rtrim($notOk, '.') : '');
                    $id = null;
                    break;
                default:
                    $parts[] = self::step($s, $companies);
                    $id = is_string($s['next'] ?? null) ? $s['next'] : null;
            }
        }

        return $parts === [] ? '' : ucfirst(implode(', then ', $parts)).'.';
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  array<string, string>  $companies
     */
    private static function step(array $s, array $companies): string
    {
        $text = fn (string $k): string => self::readable((string) ($s[$k] ?? ''));

        return match ($s['type']) {
            'task' => 'give '.self::who($s['assign'] ?? null).' a task (“'.$text('title').'”)'.(($s['wait'] ?? false) ? ' and wait until it’s done' : ''),
            'message' => ($s['to'] ?? null) === 'client' ? 'message the client' : 'tell '.self::whoList((array) ($s['to'] ?? [])),
            'escalation' => (isset($s['after_minutes']) ? 'if it’s still open after '.self::minutes((int) $s['after_minutes']).', escalate' : 'escalate').' to '.self::whoList((array) ($s['to'] ?? [])),
            'handover' => is_string($s['to_company'] ?? null) ? 'hand over to '.($companies[$s['to_company']] ?? 'another company') : 'hand the job to '.self::who($s['to'] ?? null),
            default => '',
        };
    }

    /** @param array<array-key, mixed> $c */
    private static function condition(array $c): string
    {
        $field = (string) ($c['field'] ?? '');
        $name = match ($field) {
            'job.priority' => 'priority', 'job.status' => 'status', 'job.source' => 'it came from', 'event.to' => 'the new value',
            default => str_replace('_', ' ', (string) preg_replace('/^(job\.custom\.|job\.|event\.)/', '', $field)),
        };
        $op = ['is' => 'is', 'is_not' => 'is not', 'in' => 'is', 'not_in' => 'is not', 'contains' => 'contains', 'gt' => 'is more than', 'gte' => 'is at least',
            'lt' => 'is less than', 'lte' => 'is at most', 'is_empty' => 'is empty', 'is_not_empty' => 'is filled in'][(string) ($c['op'] ?? '')] ?? '';
        $value = $c['value'] ?? null;
        $shown = match (true) {
            is_array($value) => implode(' or ', array_map(fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $value)),
            str_contains($field, 'amount') && is_numeric($value) => 'R'.number_format((float) $value, 0, ',', ' '),
            $field === 'job.source' && $value === 'inbox' => 'email or WhatsApp',
            is_scalar($value) => (string) $value,
            default => '',
        };

        return trim("{$name} {$op} {$shown}");
    }

    private static function who(mixed $w): string
    {
        if (! is_array($w)) {
            return 'someone';
        }

        return match ($w['kind'] ?? null) {
            'job_owner' => 'the job owner',
            'user' => 'a named person',
            'role' => 'the least busy '.(self::ROLES[(string) ($w['role'] ?? '')] ?? (string) ($w['role'] ?? '')),
            default => 'someone',
        };
    }

    /** @param array<array-key, mixed> $list */
    private static function whoList(array $list): string
    {
        $names = array_map(fn (mixed $w): string => is_array($w) && ($w['kind'] ?? null) === 'role'
            ? (self::ROLES[(string) ($w['role'] ?? '')] ?? (string) ($w['role'] ?? '')).'s'
            : self::who($w), array_values($list));

        return $names === [] ? 'nobody' : implode(' and ', $names);
    }

    private static function readable(string $text): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', fn (array $m): string => match ($m[1]) {
            'job.reference' => '[job number]', 'job.title' => '[job title]', default => '['.str_replace('_', ' ', (string) preg_replace('/^job\.(custom\.)?/', '', $m[1])).']',
        }, $text);
    }

    private static function minutes(int $m): string
    {
        $h = intdiv($m, 60);
        $r = $m % 60;

        return $h === 0 ? "{$r} min" : ($r === 0 ? "{$h} h" : "{$h} h {$r} min");
    }
}
