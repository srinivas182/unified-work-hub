<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\AccessGrants;
use App\Modules\Identity\Contracts\Invitations;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Models\GuestInvitation;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Sharing one job with a client, supplier or outside helper (free guests,
 * ADR-0020). Existing guests get access at once; new people get an
 * invitation and the job is shared when they accept.
 */
final readonly class JobSharing
{
    public const RESOURCE = 'work.job';

    public function __construct(
        private JobAccess $access,
        private AccessGrants $grants,
        private Invitations $invitations,
        private People $people,
        private JobHistory $history,
        private AuditTrail $audit,
    ) {}

    /** @return array{status: 'shared'|'invited', link: string|null} */
    public function share(Job $job, ?string $userId, ?string $email, string $role = 'guest_client'): array
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::JOB_SHARE, $job->company_id, 'You can’t share jobs with guests.');

        if ($userId !== null) {
            if (! $this->people->isGuest($userId, $job->company_id)) {
                throw new ProblemException(422, 'validation', 'Some details need fixing',
                    'Choose a guest of this company. People who work here see jobs through their role.',
                    ['errors' => ['user_id' => ['Choose a guest of this company.']]]);
            }
            DB::transaction(fn () => $this->grant($job, $userId));

            return ['status' => 'shared', 'link' => null];
        }

        $email = mb_strtolower(trim((string) $email));
        $invitation = $this->invitations->inviteGuest($job->company_id, $email, $role);
        DB::transaction(function () use ($job, $invitation, $email): void {
            GuestInvitation::query()->firstOrCreate(['job_id' => $job->id, 'invitation_id' => $invitation['invitation_id']], ['company_id' => $job->company_id]);
            $this->history->add($job, 'shared', ['invited' => $email], 'internal');
            $this->audit->record('work.job.shared', 'job', $job->id, $job->company_id, ['after' => ['invitation_id' => $invitation['invitation_id']]]);
        });

        return ['status' => 'invited', 'link' => $invitation['link']];
    }

    public function unshare(Job $job, string $userId): void
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::JOB_SHARE, $job->company_id, 'You can’t change who this job is shared with.');

        DB::transaction(function () use ($job, $userId): void {
            $this->grants->revoke($userId, self::RESOURCE, $job->id);
            JobWatcher::query()->where('job_id', $job->id)->where('user_id', $userId)->delete();
            $this->history->add($job, 'unshared', ['name' => $this->people->names([$userId])[$userId] ?? null], 'internal');
            $this->audit->record('work.job.unshared', 'job', $job->id, $job->company_id, ['before' => ['user_id' => $userId]]);
        });
    }

    /** @return list<array{id: string, name: string}> */
    public function guests(Job $job): array
    {
        $ids = $this->grants->holders(self::RESOURCE, $job->id);
        $names = $this->people->names($ids);

        return array_values(array_map(static fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? 'Guest'], array_keys($names)));
    }

    /** Called when an invited guest accepts (InvitationAccepted). */
    public function grantPending(string $invitationId, string $userId): void
    {
        foreach (GuestInvitation::query()->where('invitation_id', $invitationId)->get() as $pending) {
            $job = Job::query()->find($pending->job_id);
            if ($job !== null) {
                $this->grant($job, $userId);
            }
            $pending->delete();
        }
    }

    private function grant(Job $job, string $userId): void
    {
        $this->grants->grant($userId, $job->company_id, self::RESOURCE, $job->id);
        JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $userId], ['company_id' => $job->company_id]);
        $this->history->add($job, 'shared', ['name' => $this->people->names([$userId])[$userId] ?? null], 'internal');
        $this->audit->record('work.job.shared', 'job', $job->id, $job->company_id, ['after' => ['user_id' => $userId]]);
    }
}
