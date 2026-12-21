<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Requests\AcceptInvitationInput;
use App\Modules\Identity\Http\Requests\InviteInput;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\InvitationService;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InvitationController
{
    public function __construct(private InvitationService $invitations) {}

    /**
     * Invitations.
     *
     * Invitations for the companies you can see, newest first.
     */
    public function index(): JsonResponse
    {
        $items = Invitation::query()->latest()->limit(200)->get()
            ->map(fn (Invitation $i): array => AccountPresenter::invitation($i))->values()->all();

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
        );

        return response()->json([
            'data' => AccountPresenter::invitation($result['invitation']),
            'link' => $result['link'],
            'whatsapp_url' => $result['whatsapp_url'],
        ], 201);
    }

    /** Cancel an invitation. */
    public function destroy(string $invitation): JsonResponse
    {
        $model = Invitation::query()->pending()->findOrFail($invitation);
        $model->forceFill(['revoked_at' => now()])->save();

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
