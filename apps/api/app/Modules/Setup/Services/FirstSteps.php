<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * A new company's first steps (Sprint 27C, ADR-0069): the few things that
 * show the pack fits, ticked off from what actually happened (the audit log),
 * with how long setup took. Founding businesses use this in their trial; every
 * company sees it on Home until it's done.
 */
final readonly class FirstSteps
{
    /** Steps every company has, when its pack doesn't list its own. */
    public const DEFAULT = [
        ['action' => 'setup.company.applied', 'label' => 'Set up from your industry pack', 'link' => '/setup'],
        ['action' => 'work.job.created', 'label' => 'Add your first job', 'link' => '/jobs'],
        ['action' => 'identity.invitation.created', 'label' => 'Invite your team', 'link' => '/settings/people'],
        ['action' => 'billing.invoice.created', 'label' => 'Start your first invoice', 'link' => '/invoices'],
    ];

    public function __construct(private AuditTrail $audit, private Access $access, private PackCatalogue $packs) {}

    /** @return array<string, mixed> */
    public function for(string $companyId): array
    {
        if ($this->access->isGuestIn($companyId) || ! in_array($companyId, $this->access->companiesWhere('setup.company.run'), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only owners and admins see the first steps.');
        }

        return $this->steps($companyId);
    }

    /**
     * The steps and what's done, with no permission check (the getting-started tips, Sprint 29B).
     *
     * @return array<string, mixed>
     */
    public function steps(string $companyId): array
    {
        $applied = $this->audit->firsts($companyId, ['setup.company.applied'])['setup.company.applied'] ?? null;
        $after = $applied !== null && is_array($applied['changes']['after'] ?? null) ? $applied['changes']['after'] : [];
        $packKey = is_string($after['pack'] ?? null) ? $after['pack'] : null;
        $pack = $packKey !== null ? $this->packs->find($packKey) : null;
        $steps = is_array($pack['first_steps'] ?? null) && $pack['first_steps'] !== [] ? array_values($pack['first_steps']) : self::DEFAULT;
        $done = $this->audit->firsts($companyId, array_values(array_map(fn (array $s): string => (string) $s['action'], $steps)));
        $start = $applied !== null ? Carbon::parse($applied['at']) : null;
        $out = [];
        foreach ($steps as $s) {
            $at = $done[(string) $s['action']]['at'] ?? null;
            $out[] = ['key' => (string) $s['action'], 'label' => (string) $s['label'], 'link' => $s['link'] ?? null, 'done_at' => $at,
                'minutes' => $at !== null && $start !== null ? max(0, (int) round($start->diffInSeconds(Carbon::parse($at), false) / 60)) : null];
        }
        $finished = count(array_filter($out, fn (array $s): bool => $s['done_at'] !== null));
        $last = $finished === count($out) ? max(array_map(fn (array $s): string => (string) $s['done_at'], $out)) : null;

        return ['pack' => $packKey, 'pack_name' => $pack['name'] ?? null, 'started_at' => $start?->toIso8601String(), 'steps' => $out, 'done' => $finished, 'total' => count($out),
            'minutes_to_finish' => $last !== null && $start !== null ? (int) round($start->diffInSeconds(Carbon::parse($last), false) / 60) : null];
    }
}
