<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\Presenters\PeoplePresenter;
use App\Modules\Identity\Http\Requests\PersonRoleInput;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Services\PeopleService;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class PeopleController
{
    public function __construct(
        private PeopleService $people,
        private PeoplePresenter $presenter,
        private Access $access,
    ) {}

    /**
     * People.
     *
     * Everyone in the companies where you may see people, and everyone with
     * a group-wide role. Filter by `company_id`, `status` or a name (`q`).
     * Contact details show only if you may see them (`hidden_fields`).
     *
     * @response array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}}
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'company_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'in:active,pending'],
            'q' => ['sometimes', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $companies = $this->access->companiesWhere(Permissions::PERSON_VIEW);
        if ($companies === [] && ! $this->access->allowsGroupWide(Permissions::PERSON_VIEW)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to see people.');
        }
        if ($request->filled('company_id') && ! in_array($request->string('company_id')->value(), $companies, true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to see people in this company.');
        }

        $page = $this->people->list(
            $request->filled('company_id') ? [$request->string('company_id')->value()] : $companies,
            $request->filled('status') ? $request->string('status')->value() : null,
            $request->filled('q') ? $request->string('q')->trim()->value() : null,
        );

        return response()->json([
            'data' => collect($page->items())->map(fn (Membership $m): array => $this->presenter->person($m))->values()->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Change someone's role. */
    public function update(PersonRoleInput $request, string $membership): JsonResponse
    {
        $model = $this->people->changeRole(self::actor($request), $this->find($membership),
            $request->string('role')->value(), $request->filled('role_id') ? $request->string('role_id')->value() : null);

        return response()->json(['data' => $this->presenter->person($model->load(['user', 'customRole']))]);
    }

    /** Remove someone from a company (or from the group, for group-wide roles). */
    public function destroy(Request $request, string $membership): JsonResponse
    {
        $this->people->remove(self::actor($request), $this->find($membership));

        return response()->json(['status' => 'removed']);
    }

    /** Approve someone who asked to join with an invite link. */
    public function approve(Request $request, string $membership): JsonResponse
    {
        $model = $this->people->approve(self::actor($request), $this->find($membership));

        return response()->json(['data' => $this->presenter->person($model->load(['user', 'customRole']))]);
    }

    /**
     * See the app as this person.
     *
     * Their permissions, in the same shape as `GET /me`, so screens can show
     * the menus and buttons they get. Only for people who manage roles.
     * Recorded in the audit log.
     *
     * @response array{data: array{name: string|null, permissions: array{owner: bool, group: list<string>, companies: array<string, list<string>>, guest_company_ids: list<string>}}}
     */
    public function viewAs(Request $request, string $membership, PermissionResolver $resolver, TenantContextManager $tenancy, AuditTrail $audit): JsonResponse
    {
        if ($this->access->companiesWhere(Permissions::ROLE_MANAGE) === [] && ! $this->access->allowsGroupWide(Permissions::ROLE_MANAGE)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only people who manage roles can see the app as someone else.');
        }
        $model = $this->find($membership);
        $effective = $resolver->for($model->user_id);
        $actor = self::actor($request);
        $audit->record('identity.person.viewed_as', 'person', $model->user_id, $model->company_id, actorId: $actor->id, actorName: $actor->name);

        return response()->json(['data' => [
            'name' => $model->user?->name,
            'permissions' => [
                'owner' => $effective->owner,
                'group' => array_values(array_unique([...$effective->groupScoped, ...$effective->everywhere])),
                'companies' => (object) collect($tenancy->current()->companyIds ?? [])
                    ->mapWithKeys(fn (string $id): array => [$id => $effective->inCompany($id)])->all(),
                'guest_company_ids' => $effective->guestCompanyIds,
            ],
        ]]);
    }

    private function find(string $id): Membership
    {
        $membership = Membership::query()->with(['user', 'customRole'])->find($id);
        // Only people in companies you can see; others look the same as missing.
        $visible = $membership !== null && ($membership->company_id === null
            || in_array($membership->company_id, $this->access->companiesWhere(Permissions::PERSON_VIEW), true));

        if (! $visible) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This person isn’t in a company you can see.');
        }

        return $membership;
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
