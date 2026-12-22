<?php

declare(strict_types=1);

namespace App\Modules\Routing\Http\Controllers;

use App\Modules\Routing\Http\Presenters\RoutingPresenter;
use App\Modules\Routing\Permissions;
use App\Modules\Routing\Services\Router;
use App\Modules\Routing\Services\RoutingAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Requests nobody could place, and what happened to recent ones. */
final readonly class TriageController
{
    public function __construct(private Router $router, private RoutingAccess $access, private RoutingPresenter $presenter) {}

    /** @response array{data: list<array<string, mixed>>, waiting: int} */
    public function index(Request $request): JsonResponse
    {
        $this->access->assertGroupWide(Permissions::SORT, 'You can’t sort requests.');
        $data = $request->validate(['status' => ['nullable', Rule::in(['triage', 'done'])]]);

        return response()->json([
            'data' => $this->presenter->requests($this->router->requests(($data['status'] ?? 'triage') === 'triage')),
            'waiting' => $this->router->waitingCount(),
        ]);
    }

    public function sort(Request $request, string $routed): JsonResponse
    {
        $this->access->assertGroupWide(Permissions::SORT, 'You can’t sort requests.');
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'min:1', 'max:10'],
            'company_ids.*' => ['uuid'],
            'remember_client' => ['sometimes', 'boolean'],
        ]);
        $sorted = $this->router->sort($this->router->find($routed), array_values(array_map(strval(...), (array) $data['company_ids'])), (bool) ($data['remember_client'] ?? false), $this->access->me());

        return response()->json(['data' => $this->presenter->requests(collect([$sorted]))[0]]);
    }

    public function dismiss(string $routed): JsonResponse
    {
        $this->access->assertGroupWide(Permissions::SORT, 'You can’t sort requests.');

        return response()->json(['data' => $this->presenter->requests(collect([$this->router->dismiss($this->router->find($routed), $this->access->me())]))[0]]);
    }
}
