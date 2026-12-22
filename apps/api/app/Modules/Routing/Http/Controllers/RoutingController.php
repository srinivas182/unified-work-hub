<?php

declare(strict_types=1);

namespace App\Modules\Routing\Http\Controllers;

use App\Modules\Routing\Http\Presenters\RoutingPresenter;
use App\Modules\Routing\Permissions;
use App\Modules\Routing\Services\Router;
use App\Modules\Routing\Services\RoutingAccess;
use App\Modules\Routing\Services\RoutingSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** How new requests are sent to companies: rules, settings and a test box. */
final readonly class RoutingController
{
    public function __construct(private RoutingSetup $setup, private Router $router, private RoutingAccess $access, private RoutingPresenter $presenter) {}

    /** @response array{data: list<array<string, mixed>>, settings: array{auto_route: bool, known_clients_first: bool, triage_minutes: int}, roles: list<string>, can_manage: bool} */
    public function index(): JsonResponse
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can see how requests are sent to companies.');

        return response()->json([
            'data' => $this->setup->rules()->map($this->presenter->rule(...))->values(),
            'settings' => $this->presenter->settings($this->router->settings()),
            'roles' => RoutingSetup::ROLES,
            'can_manage' => true,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->setup->save(null, $this->input($request)))], 201);
    }

    public function update(Request $request, string $rule): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->setup->save($this->setup->rule($rule), $this->input($request)))]);
    }

    public function approve(string $rule): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->setup->approve($this->setup->rule($rule)))]);
    }

    public function destroy(string $rule): Response
    {
        $this->setup->delete($this->setup->rule($rule));

        return response()->noContent();
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'auto_route' => ['required', 'boolean'],
            'known_clients_first' => ['required', 'boolean'],
            'triage_minutes' => ['required', 'integer', 'min:5', 'max:2880'],
        ]);

        return response()->json(['data' => $this->presenter->settings($this->setup->saveSettings([
            'auto_route' => (bool) $data['auto_route'],
            'known_clients_first' => (bool) $data['known_clients_first'],
            'triage_minutes' => (int) $data['triage_minutes'],
        ]))]);
    }

    /** @response array{data: array{outcome: string, reason: string, companies: list<string>}} */
    public function test(Request $request): JsonResponse
    {
        $this->access->assertGroupWide(Permissions::RULES, 'Only group admins can test routing.');
        $data = $request->validate([
            'text' => ['required', 'string', 'max:4000'],
            'channel' => ['nullable', Rule::in(Permissions::CHANNELS)],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        return response()->json(['data' => $this->router->test([
            'channel' => (string) ($data['channel'] ?? 'email'),
            'mailbox_id' => null,
            'subject' => '',
            'text' => (string) $data['text'],
            'contact_email' => isset($data['email']) ? (string) $data['email'] : null,
            'contact_phone' => isset($data['phone']) ? (string) $data['phone'] : null,
        ])]);
    }

    /** @return array{name: string, active: bool, channels: list<string>, mailbox_ids: list<string>, words: list<string>, targets: list<array{company_id: string, assign: array{strategy: string, role?: string|null, skill?: string|null}}>, pick: string, position: int|null} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'active' => ['sometimes', 'boolean'],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(Permissions::CHANNELS)],
            'mailbox_ids' => ['nullable', 'array', 'max:20'],
            'mailbox_ids.*' => ['uuid'],
            'words' => ['nullable', 'array', 'max:50'],
            'words.*' => ['string', 'max:60'],
            'targets' => ['required', 'array', 'min:1', 'max:20'],
            'targets.*.company_id' => ['required', 'uuid'],
            'targets.*.assign.strategy' => ['required', Rule::in(Permissions::STRATEGIES)],
            'targets.*.assign.role' => ['nullable', 'string', 'max:40'],
            'targets.*.assign.skill' => ['nullable', 'string', 'max:40'],
            'pick' => ['nullable', Rule::in(Permissions::PICKS)],
            'position' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $targets = [];
        foreach ((array) $data['targets'] as $t) {
            $assign = (array) ($t['assign'] ?? []);
            $targets[] = ['company_id' => (string) $t['company_id'], 'assign' => [
                'strategy' => (string) ($assign['strategy'] ?? 'none'),
                'role' => isset($assign['role']) ? (string) $assign['role'] : null,
                'skill' => isset($assign['skill']) ? (string) $assign['skill'] : null,
            ]];
        }

        return [
            'name' => (string) $data['name'],
            'active' => (bool) ($data['active'] ?? true),
            'channels' => array_values(array_map(strval(...), (array) ($data['channels'] ?? []))),
            'mailbox_ids' => array_values(array_map(strval(...), (array) ($data['mailbox_ids'] ?? []))),
            'words' => array_values(array_map(strval(...), (array) ($data['words'] ?? []))),
            'targets' => $targets,
            'pick' => (string) ($data['pick'] ?? 'all'),
            'position' => isset($data['position']) ? (int) $data['position'] : null,
        ];
    }
}
