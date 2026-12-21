<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Requests\AcceptInvitationInput;
use App\Modules\Identity\Http\Requests\BulkInviteInput;
use App\Modules\Identity\Http\Requests\InviteInput;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\InvitationService;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class InvitationController
{
    public function __construct(private InvitationService $invitations) {}

    /**
     * Invitations.
     *
     * Invitations for the companies where you may see them, newest first.
     * Addresses are hidden unless you may see contact details.
     */
    public function index(Access $access): JsonResponse
    {
        $contact = $access->companiesWhere(Permissions::PERSON_VIEW_CONTACT);
        $items = Invitation::query()->whereIn('company_id', $access->companiesWhere(Permissions::INVITATION_VIEW))
            ->latest()->limit(200)->get()
            ->map(fn (Invitation $i): array => AccountPresenter::invitation($i, in_array($i->company_id, $contact, true)))->values()->all();

        return response()->json(['data' => $items]);
    }

    /**
     * Invite someone.
     *
     * By email, we send the invitation. By cell number, you get a WhatsApp link
     * to share it in one tap.
     *
     * @response 201 array{data: array<string, mixed>, link: string, whatsapp_url: string|null}
     */
    public function store(InviteInput $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->invitations->invite(
            $user,
            $request->string('company_id')->value(),
            $request->normalisedEmail(),
            $request->normalisedPhone(),
            $request->string('role')->value(),
            $request->filled('role_id') ? $request->string('role_id')->value() : null,
        );

        return response()->json([
            'data' => AccountPresenter::invitation($result['invitation'], true),
            'link' => $result['link'],
            'whatsapp_url' => $result['whatsapp_url'],
        ], 201);
    }

    /**
     * Invite many people.
     *
     * Up to 100 email addresses or cell numbers with the same company and
     * role, e.g. pasted from a spreadsheet. Each row succeeds or fails on its
     * own; cell-number rows come back with a WhatsApp link to share.
     *
     * @response array{data: list<array{row: int, value: string, status: 'invited'|'failed', error: string|null, link: string|null, whatsapp_url: string|null}>, invited: int, failed: int}
     */
    public function bulk(BulkInviteInput $request): JsonResponse
    {
        $results = $this->invitations->inviteMany(
            self::actor($request),
            $request->string('company_id')->value(),
            $request->people(),
            $request->string('role')->value(),
            $request->filled('role_id') ? $request->string('role_id')->value() : null,
        );

        return response()->json([
            'data' => $results,
            'invited' => count(array_filter($results, static fn (array $r): bool => $r['status'] === 'invited')),
            'failed' => count(array_filter($results, static fn (array $r): bool => $r['status'] === 'failed')),
        ]);
    }

    /** Cancel an invitation. */
    public function destroy(string $invitation): JsonResponse
    {
        $model = Invitation::query()->pending()->findOrFail($invitation);
        Gate::authorize(Permissions::INVITATION_CREATE, $model->company_id);
        $this->invitations->cancel($model);

        return response()->json(['status' => 'cancelled']);
    }

    /**
     * Open an invitation link.
     *
     * Shows who invited you and to which company. The link itself is the secret.
     *
     * @unauthenticated
     */
    public function show(string $token, Organisations $organisations): JsonResponse
    {
        $invitation = $this->invitations->findPending($token) ?? throw self::notFound();
        $group = $organisations->currentGroup();

        return response()->json(['data' => [
            'company' => $group?->companies[$invitation->company_id] ?? $group?->name,
            'workspace' => $group?->name,
            'invited_by' => $invitation->inviter?->name,
            'email' => $invitation->email,
            'phone' => $invitation->phone !== null ? self::maskPhone($invitation->phone) : null,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]]);
    }

    /**
     * Accept as a new person.
     *
     * Creates your account and joins the company. Then sign in.
     *
     * @unauthenticated
     */
    public function acceptAsNew(AcceptInvitationInput $request, string $token): JsonResponse
    {
        $email = $request->input('email');
        $user = $this->invitations->acceptAsNew(
            $token,
            $request->string('name')->trim()->value(),
            $request->string('password')->value(),
            is_string($email) ? $email : null,
        );

        return response()->json(['data' => AccountPresenter::user($user), 'status' => 'joined'], 201);
    }

    /** Accept as the signed-in person. */
    public function acceptAsMe(Request $request, string $token): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->invitations->acceptAsExisting($token, $user);

        return response()->json(['status' => 'joined']);
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private static function notFound(): ProblemException
    {
        return new ProblemException(404, 'invitation-not-found', 'Invitation not found',
            'This invitation link has expired, was cancelled or has already been used. Ask for a new one.');
    }

    private static function maskPhone(string $phone): string
    {
        return substr($phone, 0, 5).str_repeat('•', max(0, strlen($phone) - 8)).substr($phone, -3);
    }
}
