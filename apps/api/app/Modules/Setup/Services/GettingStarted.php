<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Entitlements;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Setup\Models\NudgeDue;
use App\Modules\Setup\Models\Onboarding;
use App\Modules\Setup\Notifications\GettingStartedTip;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * Getting started after self sign-up (Sprint 29B, ADR-0075): the free trial,
 * the hub to check that was built from the sign-up description, and one short
 * tip a day by email about the next thing not yet done. Tips stop when every
 * step is done, when the owner says stop, or a few days after the trial ends.
 */
final readonly class GettingStarted
{
    public const TZ = 'Africa/Johannesburg';

    /** Days after sign-up with a step tip, when there's no trial to follow. */
    private const STEP_DAYS = [2, 4, 7];

    private const LAST_DAY_WITHOUT_TRIAL = 10;

    public function __construct(
        private Entitlements $entitlements,
        private Organisations $organisations,
        private FirstSteps $steps,
        private People $people,
        private Access $access,
    ) {}

    /** @return array{trial: array{package: string, ends_on: string, days_left: int}|null, description: string|null, tips_off: bool, signed_up: bool} */
    public function show(): array
    {
        $onboarding = Onboarding::query()->first();
        $company = $this->organisations->companyIds()[0] ?? null;
        $canSetUp = $company !== null && in_array($company, $this->access->companiesWhere('setup.company.run'), true);
        $setUp = $company !== null && $this->steps->steps($company)['pack'] !== null;

        return [
            'trial' => $this->entitlements->trial(),
            // The hub to check, only for someone who can set it up, until it's done.
            'description' => $canSetUp && ! $setUp ? $onboarding?->description : null,
            'tips_off' => $onboarding->tips_off ?? false,
            'signed_up' => $onboarding !== null,
        ];
    }

    public function stopTips(): void
    {
        if (! $this->access->allowsGroupWide('setup.company.run') && $this->access->companiesWhere('setup.company.run') === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only owners and admins get these tips.');
        }
        $onboarding = Onboarding::query()->first();
        $onboarding?->forceFill(['tips_off' => true])->save();
        NudgeDue::query()->whereKey($onboarding?->group_id)->delete();
    }

    /** Sends today's tip, if any, for the workspace in context; plans the next visit. */
    public function sendDue(string $groupId): void
    {
        $onboarding = Onboarding::query()->first();
        $owners = $this->people->withRole('group_owner', null);
        $company = $this->organisations->companyIds()[0] ?? null;
        if ($onboarding === null || $onboarding->tips_off || $owners === [] || $company === null) {
            $this->finish($groupId, $onboarding);

            return;
        }

        $today = Carbon::parse(Carbon::now(self::TZ)->toDateString());
        $day = (int) Carbon::parse($onboarding->signed_up_at->setTimezone(self::TZ)->toDateString())->diffInDays($today);
        $trial = $this->entitlements->trial();
        $steps = $this->steps->steps($company);
        $sent = $onboarding->nudges;
        $host = $this->organisations->currentGroup()->primaryHost ?? '';
        $tip = null;

        if ($trial === null && isset($sent['days-left'])) {
            // The trial was on and has ended: one last note, then stop.
            $tip = isset($sent['ended']) ? null : ['ended', new GettingStartedTip('ended', $host, null, $steps)];
            $this->record($onboarding, $tip);
            $this->finish($groupId, $onboarding);

            return;
        }
        if ($steps['done'] === $steps['total'] || ($trial === null && $day > self::LAST_DAY_WITHOUT_TRIAL)) {
            $this->finish($groupId, $onboarding);

            return;
        }

        if ($day >= 1 && $steps['pack'] === null && $onboarding->description !== null && ! isset($sent['hub'])) {
            $tip = ['hub', new GettingStartedTip('hub', $host, null, $steps)];
        } elseif ($trial !== null && $trial['days_left'] <= 3 && ! isset($sent['days-left'])) {
            $tip = ['days-left', new GettingStartedTip('days-left', $host, $trial['package'], $steps, $trial['days_left'])];
        } elseif (in_array($day, self::STEP_DAYS, true) || ($day > 7 && $day % 3 === 0)) {
            foreach ($steps['steps'] as $s) {
                if ($s['done_at'] === null && ! isset($sent['step:'.$s['key']])) {
                    $tip = ['step:'.$s['key'], new GettingStartedTip('step', $host, null, $steps, null, $s)];
                    break;
                }
            }
        }

        if ($tip !== null) {
            $this->people->notify($owners, $tip[1]);
        }
        $this->record($onboarding, $tip);
        NudgeDue::query()->updateOrCreate(['group_id' => $groupId], ['remind_on' => $today->copy()->addDay()->toDateString()]);
    }

    /** @param  array{0: string, 1: GettingStartedTip}|null  $tip */
    private function record(Onboarding $onboarding, ?array $tip): void
    {
        if ($tip === null) {
            return;
        }
        if ($tip[0] === 'ended') {
            $this->people->notify($this->people->withRole('group_owner', null), $tip[1]);
        }
        $onboarding->forceFill(['nudges' => [...$onboarding->nudges, $tip[0] => now()->toIso8601String()]])->save();
    }

    /** No more tips: the cell number was only for tips, so it goes too (POPIA). */
    private function finish(string $groupId, ?Onboarding $onboarding): void
    {
        $onboarding?->forceFill(['phone' => null])->save();
        NudgeDue::query()->whereKey($groupId)->delete();
    }
}
