<?php

declare(strict_types=1);

namespace App\Modules\Developers\Http\Controllers;

use App\Modules\Developers\Services\ApiKeys;
use App\Modules\Developers\Services\Webhooks;
use App\Support\Security\ApiKeyCaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** API keys, webhooks and the key check (Sprint 45B, ADR-0128). */
final readonly class DeveloperController
{
    public function __construct(private ApiKeys $keys, private Webhooks $webhooks) {}

    /** Settings → Developers: keys, webhooks, the scopes and events to choose from. */
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);
        $company = (string) $d['company_id'];

        return response()->json(['data' => [
            'keys' => $this->keys->list($company),
            'webhooks' => $this->webhooks->list($company),
            'scopes' => $this->keys->scopes($company),
            'events' => array_map(fn (string $k, string $l): array => ['event' => $k, 'label' => $l], array_keys(Webhooks::EVENTS), Webhooks::EVENTS),
            'expiry_choices' => ApiKeys::EXPIRY_CHOICES,
            'per_minute' => ApiKeys::PER_MINUTE,
        ]]);
    }

    public function createKey(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'scopes' => ['required', 'array', 'min:1', 'max:40'],
            'scopes.*' => ['string', 'max:60'], 'expires_in_days' => ['nullable', 'integer'], 'allowed_ips' => ['nullable', 'array', 'max:20'], 'allowed_ips.*' => ['string', 'max:50']]);

        /** @var list<string> $scopes */
        $scopes = array_values($d['scopes']);

        return response()->json(['data' => $this->keys->create((string) $d['company_id'], (string) $d['name'], $scopes,
            isset($d['expires_in_days']) ? (int) $d['expires_in_days'] : null, array_values(array_map(strval(...), $d['allowed_ips'] ?? [])))], 201);
    }

    public function keyRequests(string $key): JsonResponse
    {
        return response()->json(['data' => $this->keys->requests($key)]);
    }

    public function revokeKey(string $key): JsonResponse
    {
        return response()->json(['data' => $this->keys->revoke($key)]);
    }

    public function addWebhook(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'url' => ['required', 'string', 'max:500'], 'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(Webhooks::EVENTS))], 'description' => ['nullable', 'string', 'max:120']]);

        /** @var list<string> $events */
        $events = array_values($d['events']);

        return response()->json(['data' => $this->webhooks->add((string) $d['company_id'], (string) $d['url'], $events, isset($d['description']) ? (string) $d['description'] : null)], 201);
    }

    public function changeWebhook(Request $request, string $webhook): JsonResponse
    {
        /** @var array{url?: string, events?: list<string>, description?: string|null, active?: bool} $d */
        $d = $request->validate(['url' => ['sometimes', 'string', 'max:500'], 'events' => ['sometimes', 'array', 'min:1'], 'events.*' => ['string', Rule::in(array_keys(Webhooks::EVENTS))],
            'description' => ['sometimes', 'nullable', 'string', 'max:120'], 'active' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->webhooks->change($webhook, $d)]);
    }

    public function removeWebhook(string $webhook): Response
    {
        $this->webhooks->remove($webhook);

        return response()->noContent();
    }

    public function rotate(string $webhook): JsonResponse
    {
        return response()->json(['data' => $this->webhooks->rotate($webhook)]);
    }

    public function test(string $webhook): JsonResponse
    {
        return response()->json(['data' => $this->webhooks->test($webhook)]);
    }

    public function deliveries(string $webhook): JsonResponse
    {
        return response()->json(['data' => $this->webhooks->deliveries($webhook)]);
    }

    public function resend(string $delivery): JsonResponse
    {
        return response()->json(['data' => $this->webhooks->resend($delivery)]);
    }

    /** For a partner's key: which key and company this is. */
    public function me(Request $request): JsonResponse
    {
        $caller = $request->attributes->get(ApiKeyCaller::ATTRIBUTE);
        abort_unless($caller instanceof ApiKeyCaller, 404);

        return response()->json(['data' => $this->keys->me($caller)]);
    }

    /** The public API's OpenAPI file: for partners with a key, and for owners in Settings → Developers. */
    public function spec(Request $request): Response
    {
        if (! $request->attributes->get(ApiKeyCaller::ATTRIBUTE) instanceof ApiKeyCaller) {
            $this->keys->assertManager((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id']);
        }

        return response((string) file_get_contents(base_path('resources/openapi/public-api.json')), 200, [
            'Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="unified-work-hub-public-api.json"', 'Cache-Control' => 'private, max-age=3600']);
    }
}
