<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services\Privacy;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Identity\Models\KnownDevice;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Identity\Models\PrivacyRequest;
use App\Modules\Identity\Models\PushToken;
use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\DataDeletionRequested;
use App\Modules\Identity\Notifications\DataRequestAnswered;
use App\Support\Http\ProblemException;
use App\Support\Privacy\PersonalDataSources;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * "Download my data" and "delete my data" (POPIA s23 and s24; Sprint 31D, ADR-0085).
 *
 * A copy is made at once from every registered PersonalDataSource and kept for
 * seven days behind a short-lived signed link. A deletion goes to the group's
 * owners and admins: when approved, every source erases what it may, records
 * the law makes us keep are named to the person, the person leaves the
 * workspace, and their sign-in account is blanked if no other workspace has them.
 */
final readonly class PrivacyRequests
{
    public const EXPORT_DAYS = 7;

    /** POPIA asks for a "reasonable time"; PAIA's 30 days is the yardstick we show. */
    public const ANSWER_DAYS = 30;

    public const FORMER_NAME = 'Former member';

    public function __construct(
        private PersonalDataSources $sources,
        private AuditTrail $audit,
        private People $people,
        private TenantContextManager $tenancy,
    ) {}

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('uwh.privacy.disk', 'local'));
    }

    /** @return list<PrivacyRequest> */
    public function mine(string $userId): array
    {
        return array_values(PrivacyRequest::query()->where('user_id', $userId)->latest()->limit(20)->get()->all());
    }

    /** @return list<PrivacyRequest> */
    public function waiting(): array
    {
        return array_values(PrivacyRequest::query()->where('kind', PrivacyRequest::DELETE)->latest()->limit(100)->get()->all());
    }

    public function export(User $user): PrivacyRequest
    {
        $request = PrivacyRequest::query()->create(['user_id' => $user->id, 'kind' => PrivacyRequest::EXPORT, 'status' => PrivacyRequest::PREPARING]);
        $parts = [];
        foreach ($this->sources->all() as $source) {
            $parts[] = ['part' => $source->label(), 'data' => $source->export($user->id)];
        }
        $path = 'privacy/'.$request->group_id.'/'.$request->id.'.json';
        self::disk()->put($path, (string) json_encode([
            'about' => $user->name,
            'made_at' => now()->toIso8601String(),
            'note' => 'This is the personal data this workspace holds about you (POPIA section 23). Ask the workspace’s owner if anything is wrong; you can have it corrected.',
            'parts' => $parts,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $request->fill(['status' => PrivacyRequest::READY, 'path' => $path, 'expires_at' => now()->addDays(self::EXPORT_DAYS)])->save();
        $this->audit->record('identity.privacy.export_requested', 'privacy_request', $request->id, actorId: $user->id);

        return $request;
    }

    public function downloadUrl(PrivacyRequest $request): ?string
    {
        if ($request->kind !== PrivacyRequest::EXPORT || $request->status !== PrivacyRequest::READY || $request->expires_at?->isPast() !== false) {
            return null;
        }

        return URL::temporarySignedRoute('api.v1.privacy.file', now()->addMinutes(10), ['privacyRequest' => $request->id]);
    }

    public function askToDelete(User $user, ?string $note, string $workspaceUrl): PrivacyRequest
    {
        $open = PrivacyRequest::query()->where('user_id', $user->id)->where('kind', PrivacyRequest::DELETE)->where('status', PrivacyRequest::WAITING)->first();
        if ($open !== null) {
            return $open; // asking twice doesn't start the clock again
        }
        $request = PrivacyRequest::query()->create([
            'user_id' => $user->id, 'kind' => PrivacyRequest::DELETE, 'status' => PrivacyRequest::WAITING,
            'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 1000) : null,
            'due_on' => now()->addDays(self::ANSWER_DAYS)->toDateString(),
        ]);
        $this->audit->record('identity.privacy.deletion_requested', 'privacy_request', $request->id, actorId: $user->id);
        $admins = array_values(array_unique([...$this->people->withRole('group_owner', null), ...$this->people->withRole('group_admin', null)]));
        $this->people->notify(array_values(array_diff($admins, [$user->id])),
            new DataDeletionRequested($user->name, now()->addDays(self::ANSWER_DAYS)->format('j M Y'), rtrim($workspaceUrl, '/').'/settings/people?tab=requests'));

        return $request;
    }

    /** Approve a deletion: erase, leave, blank the account where nobody else has it. */
    public function approve(User $actor, PrivacyRequest $request, string $workspaceName): PrivacyRequest
    {
        $this->assertWaiting($request);
        $person = User::query()->findOrFail($request->user_id);
        if ($this->isLastOwner($person->id)) {
            throw new ProblemException(409, 'last-owner', 'Make someone else the owner first', 'This person is the only owner of the workspace. Give another person the owner role, then approve this.');
        }
        $email = $person->email;
        $kept = [];

        DB::transaction(function () use ($actor, $request, $person, &$kept): void {
            // Erase as the person: some data, like chats, is only visible to the people in it.
            $here = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
            $kept = $this->tenancy->run(new TenantContext($here->groupId, $here->companyIds, $person->id), function () use ($person): array {
                $kept = [];
                foreach ($this->sources->all() as $source) {
                    array_push($kept, ...$source->erase($person->id));
                }

                return $kept;
            });
            $others = DB::selectOne('select identity_other_memberships(?) as n', [$person->id]);
            Membership::query()->where('user_id', $person->id)->get()->each->delete(); // one by one, so seat counts follow
            if ((int) (((array) $others)['n'] ?? 1) === 0) {
                $this->blankAccount($person);
            } else {
                $kept[] = 'Your sign-in account stays, because another workspace you belong to still uses it.';
            }
            $request->fill(['status' => PrivacyRequest::DONE, 'kept' => $kept, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->audit->record('identity.privacy.deletion_done', 'privacy_request', $request->id, changes: ['after' => ['kept' => count($kept)]]);
        });
        $this->tellPerson($email, new DataRequestAnswered(true, $workspaceName, $kept, null));

        return $request;
    }

    public function decline(User $actor, PrivacyRequest $request, string $reason, string $workspaceName): PrivacyRequest
    {
        $this->assertWaiting($request);
        $request->fill(['status' => PrivacyRequest::DECLINED, 'answer' => Str::limit(trim($reason), 1000), 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        $this->audit->record('identity.privacy.deletion_declined', 'privacy_request', $request->id);
        $email = User::query()->whereKey($request->user_id)->value('email');
        $this->tellPerson(is_string($email) ? $email : null, new DataRequestAnswered(false, $workspaceName, [], $request->answer));

        return $request;
    }

    /**
     * Copies past their seven days are deleted (scheduled daily).
     *
     * Works from the files, not the table, so it needs no tenant context: the
     * request rows show "expired" from their expires_at.
     */
    public function purgeExpired(): int
    {
        $gone = 0;
        $cutoff = now()->subDays(self::EXPORT_DAYS)->getTimestamp();
        foreach (self::disk()->allFiles('privacy') as $file) {
            if (self::disk()->lastModified($file) < $cutoff) {
                self::disk()->delete($file);
                $gone++;
            }
        }

        return $gone;
    }

    private function blankAccount(User $person): void
    {
        $person->forceFill([
            // Every account needs an email or a cell number; .invalid can never be delivered to (RFC 2606).
            'name' => self::FORMER_NAME, 'email' => 'removed-'.$person->id.'@deleted.invalid', 'phone' => null, 'email_verified_at' => null, 'phone_verified_at' => null,
            'password' => Hash::make(Str::random(64)), 'remember_token' => null,
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();
        $person->tokens()->delete();
        foreach ([Passkey::class, SocialAccount::class, PushToken::class, RefreshToken::class, KnownDevice::class] as $model) {
            $model::query()->where('user_id', $person->id)->delete();
        }
    }

    private function isLastOwner(string $userId): bool
    {
        $owners = $this->people->withRole('group_owner', null);

        return $owners === [$userId];
    }

    private function assertWaiting(PrivacyRequest $request): void
    {
        if ($request->kind !== PrivacyRequest::DELETE || $request->status !== PrivacyRequest::WAITING) {
            throw new ProblemException(409, 'already-answered', 'Already answered', 'Someone has already answered this request.');
        }
    }

    private function tellPerson(?string $email, DataRequestAnswered $notification): void
    {
        if ($email !== null && $email !== '') {
            Notification::route('mail', $email)->notify($notification);
        }
    }
}
