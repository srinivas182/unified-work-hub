<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

use App\Support\Http\ProblemException;

/**
 * Group rules inside company workflows: a group admin can lock a step
 * (e.g. "quotes from R100 000 need the group owner's approval"). Others may
 * change what happens before and after it, but not the step itself, not
 * remove it, and not route around it: it must stay reachable from the trigger.
 */
final class LockedSteps
{
    private const LINKS = ['next', 'then', 'else', 'approved', 'rejected'];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function check(array $before, array $after, bool $groupAdmin): void
    {
        if ($groupAdmin) {
            return;
        }
        $old = self::index($before);
        $new = self::index($after);
        foreach ($old as $id => $step) {
            if (($step['locked'] ?? false) !== true) {
                continue;
            }
            if (! isset($new[$id]) || ($new[$id]['locked'] ?? false) !== true || self::rule($new[$id]) !== self::rule($step)) {
                throw new ProblemException(403, 'locked-step', 'Group rule', "The step “{$id}” is a group rule. Only group admins can change or remove it.");
            }
        }
        foreach ($new as $id => $step) {
            if (($step['locked'] ?? false) === true && ! (($old[$id]['locked'] ?? false) === true)) {
                throw new ProblemException(403, 'locked-step', 'Group rule', 'Only group admins can lock steps as group rules.');
            }
        }
        $reachable = self::reachable($new);
        foreach ($new as $id => $step) {
            if (($step['locked'] ?? false) === true && ! isset($reachable[$id])) {
                throw new ProblemException(422, 'locked-step', 'Group rule', "The group rule “{$id}” must stay part of the flow. Connect a step to it.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $def
     * @return array<string, array<string, mixed>>
     */
    private static function index(array $def): array
    {
        $out = [];
        foreach ((array) ($def['steps'] ?? []) as $s) {
            if (is_array($s) && is_string($s['id'] ?? null)) {
                $out[$s['id']] = $s;
            }
        }

        return $out;
    }

    /**
     * What a step does, without where it leads or where it sits on the canvas.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function rule(array $step): array
    {
        $rule = array_diff_key($step, array_flip([...self::LINKS, 'ui']));
        ksort($rule);

        return $rule;
    }

    /**
     * @param  array<string, array<string, mixed>>  $steps
     * @return array<string, true>
     */
    private static function reachable(array $steps): array
    {
        $start = array_key_first(array_filter($steps, fn (array $s): bool => ($s['type'] ?? '') === 'trigger'));
        $seen = [];
        $queue = $start !== null ? [$start] : [];
        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($seen[$id]) || ! isset($steps[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach (self::LINKS as $link) {
                if (is_string($steps[$id][$link] ?? null)) {
                    $queue[] = $steps[$id][$link];
                }
            }
        }

        return $seen;
    }
}
