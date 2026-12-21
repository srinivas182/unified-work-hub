<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Presenters\PeoplePresenter;
use App\Modules\Identity\Http\Requests\InviteLinkInput;
use App\Modules\Identity\Http\Requests\JoinWithLinkInput;
use App\Modules\Identity\Models\InviteLink;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\InviteLinkService;
use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InviteLinkController
{
    public function __construct(private InviteLinkService $links, private PeoplePresenter $people) {}

    /**
     * Invite links.
     *
     * Links for the companies where you may see invitations, newest first.
     */
    public function index(Access $access): JsonResponse
    {
        $items = InviteLink::query()->with('customRole')->whereIn('company_id', $access->companiesWhere(Permissions::INVITATION_VIEW))
            ->latest()->limit(100)->get()->map(fn (InviteLink $l): array => $this->present($l))->values()->all();

        return response()->json(['data' => $items]);
    }

    /**
     * Create an invite link.
     *
     * Share it in a team chat. People who use it wait for approval under
     * People. Only company roles. The link is shown once.
     *
     * @response 201 array{data: array<string, mixed>, url: string}
     */
    public function store(InviteLinkInput $request): JsonResponse
    {
        $result = $this->links->create(
            self::actor($request),
            $request->string('company_id')->value(),
            $request->string('role')->value(),
            $request->filled('role_id') ? $request->string('role_id')->value() : null,
            $request->integer('expires_in_days', 14),
            $request->filled('max_uses') ? $request->integer('max_uses') : null,
            $request->allowedDomain(),
            $request->boolean('auto_approve'),
        );

        return response()->json(['data' => $this->present($result['link']), 'url' => $result['url']], 201);
    }

    /** Turn off an invite link. */
    public function destroy(Request $request, string $link): JsonResponse
    {
        $this->links->revoke(self::actor($request), InviteLink::query()->findOrFail($link));

        return response()->json(['status' => 'off']);
    }

    /**
     * Open an invite link.
     *
     * Shows the company and role. The link itself is the secret.
     *
     * @unauthenticated
     */
    public function show(string $token, Organisations $organisations): JsonResponse
    {
        $link = $this->links->findOpen($token) ?? throw InviteLinkService::notFound();
        $group = $organisations->currentGroup();

        return response()->json(['data' => [
            'company' => $group?->companies[$link->company_id] ?? $group?->name,
            'workspace' => $group?->name,
            'role_name' => $this->people->roleName($link->role, $link->customRole),
            'allowed_domain' => $link->allowed_domain,
            // With an auto-approving link, confirming a company email is enough.
            'needs_approval' => ! ($link->auto_approve && $link->allowed_domain !== null),
            'auto_approve' => $link->auto_approve && $link->allowed_domain !== null,
        ]]);
    }

    /**
     * Ask to join as a new person.
     *
     * Creates your account. An admin approves you before you can sign in.
     *
     * @unauthenticated
     */
    public function join(JoinWithLinkInput $request, string $token): JsonResponse
    {
        $result = $this->links->joinAsNew($token, $request->string('name')->trim()->value(),
            $request->string('email')->trim()->value(), $request->string('password')->value());

        return response()->json(['data' => AccountPresenter::user($result['user']), 'status' => $result['status']], 201);
    }

    /** Ask to join another company as the signed-in person. */
    public function joinAsMe(Request $request, string $token): JsonResponse
    {
        return response()->json(['status' => $this->links->joinAsExisting($token, self::actor($request))]);
    }

    /**
     * Confirm your email from a domain-limited invite link. You're in.
     *
     * @unauthenticated
     *
     * @response array{status: 'joined'|'waiting_for_approval'}
     */
    public function confirmEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);

        return response()->json(['status' => $this->links->confirmEmail($data['token'])]);
    }

    /** @return array<string, mixed> */
    private function present(InviteLink $link): array
    {
        return [
            'id' => $link->id,
            'company_id' => $link->company_id,
            'role' => $link->role,
            'role_id' => $link->role_id,
            'role_name' => $this->people->roleName($link->role, $link->customRole),
            'allowed_domain' => $link->allowed_domain,
            'auto_approve' => $link->auto_approve,
            'max_uses' => $link->max_uses,
            'uses' => $link->uses,
            'status' => $link->status(),
            'expires_at' => $link->expires_at->toIso8601String(),
            'created_at' => $link->created_at?->toIso8601String(),
        ];
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
