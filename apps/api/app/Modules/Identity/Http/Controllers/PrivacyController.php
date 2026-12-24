<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\DataDeletionInput;
use App\Modules\Identity\Http\Requests\DeclineDataRequestInput;
use App\Modules\Identity\Models\PrivacyRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\Privacy\PrivacyRequests;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Privacy\PersonalDataSources;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Your data": download a copy, ask for deletion, and the admins' side (Sprint 31D). */
final readonly class PrivacyController
{
    public function __construct(private PrivacyRequests $requests, private Organisations $organisations) {}

    /**
     * Your requests and what a copy covers.
     *
     * @response array{data: array{requests: list<array<string, mixed>>, covers: list<string>, export_days: int, answer_days: int}}
     */
    public function mine(Request $request, PersonalDataSources $sources): JsonResponse
    {
        $user = self::user($request);

        return response()->json(['data' => [
            'requests' => array_map($this->present(...), $this->requests->mine($user->id)),
            'covers' => array_map(static fn ($s): string => $s->label(), $sources->all()),
            'export_days' => PrivacyRequests::EXPORT_DAYS,
            'answer_days' => PrivacyRequests::ANSWER_DAYS,
        ]]);
    }

    /** Make a copy of your data now. */
    public function export(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->requests->export(self::user($request)))], 201);
    }

    /** Ask for your data to be deleted. The workspace's owners decide. */
    public function askToDelete(DataDeletionInput $request): JsonResponse
    {
        $made = $this->requests->askToDelete(self::user($request), $request->string('note')->toString(), $request->getSchemeAndHttpHost());

        return response()->json(['data' => $this->present($made)], 201);
    }

    /** Download a copy (signed link, ten minutes). */
    public function file(Request $request, string $privacyRequest, TenantContextManager $tenancy): StreamedResponse
    {
        $model = $tenancy->run(new TenantContext((string) $request->attributes->get('uwh.group_id'), $this->organisations->companyIds()),
            static fn (): ?PrivacyRequest => PrivacyRequest::query()->find($privacyRequest));
        if ($model === null || $model->path === null || $model->expires_at?->isPast() !== false || ! PrivacyRequests::disk()->exists($model->path)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This copy is no longer available. Make a new one from Your data.');
        }

        return PrivacyRequests::disk()->download($model->path, 'my-data-'.$model->created_at->format('Y-m-d').'.json', [
            'Content-Type' => 'application/json', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Deletion requests in this workspace.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function index(): JsonResponse
    {
        Gate::authorize(Permissions::PRIVACY_MANAGE);
        $requests = $this->requests->waiting();
        $names = User::query()->whereIn('id', array_map(static fn (PrivacyRequest $r): string => $r->user_id, $requests))->pluck('name', 'id');

        return response()->json(['data' => array_map(fn (PrivacyRequest $r): array => [...$this->present($r), 'person' => (string) ($names[$r->user_id] ?? PrivacyRequests::FORMER_NAME)], $requests)]);
    }

    public function approve(Request $request, string $privacyRequest): JsonResponse
    {
        Gate::authorize(Permissions::PRIVACY_MANAGE);

        return response()->json(['data' => $this->present($this->requests->approve(self::user($request), self::find($privacyRequest), $this->workspaceName()))]);
    }

    public function decline(DeclineDataRequestInput $request, string $privacyRequest): JsonResponse
    {
        Gate::authorize(Permissions::PRIVACY_MANAGE);

        return response()->json(['data' => $this->present($this->requests->decline(self::user($request), self::find($privacyRequest), $request->string('reason')->toString(), $this->workspaceName()))]);
    }

    /** @return array<string, mixed> */
    private function present(PrivacyRequest $r): array
    {
        $expired = $r->kind === PrivacyRequest::EXPORT && $r->expires_at?->isPast() === true;

        return [
            'id' => $r->id,
            'kind' => $r->kind,
            'status' => $expired ? PrivacyRequest::EXPIRED : $r->status,
            'note' => $r->note,
            'answer' => $r->answer,
            'kept' => $r->kept ?? [],
            'download_url' => $this->requests->downloadUrl($r),
            'expires_at' => $r->expires_at?->toIso8601String(),
            'due_on' => $r->due_on?->toDateString(),
            'decided_at' => $r->decided_at?->toIso8601String(),
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }

    private function workspaceName(): string
    {
        return $this->organisations->currentGroup()->name ?? 'Your workspace';
    }

    private static function find(string $id): PrivacyRequest
    {
        return PrivacyRequest::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This request isn’t here any more.');
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in to continue.');
        }

        return $user;
    }
}
