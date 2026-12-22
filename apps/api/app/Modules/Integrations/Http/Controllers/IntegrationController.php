<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Integrations\Services\Connections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Integrations page (ADR-0043): email, WhatsApp, calendars, payments and
 * sending email, connected in the app with keys that are tested first.
 */
final readonly class IntegrationController
{
    public function __construct(private Connections $connections) {}

    /**
     * Everything that can be connected, and what is.
     *
     * `connect` says how an entry connects: `keys` (paste keys here), `oauth`
     * (sign in with Microsoft or Google), `imap`, `forwarding`, `whatsapp`,
     * `calendar` or `soon`. Secrets are never returned.
     *
     * @response array{data: array{categories: list<array{key: string, name: string, summary: string}>, entries: list<array<string, mixed>>, manage: array{group: bool, companies: list<string>}}}
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->connections->page()]);
    }

    /**
     * Connects a provider with keys, or changes them. The keys are tested with
     * the provider first; nothing is saved unless the test passes. Leave a
     * secret empty to keep the saved one. Connecting a way of sending email
     * replaces the one used before.
     *
     * @response array{data: array{id: string, company_id: string|null, status: string, label: string, detail: string|null, mode: string, settings: array<string, mixed>, last_tested_at: string|null, message: string}}
     */
    public function save(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['present', 'nullable', 'uuid'],
            'values' => ['required', 'array', 'max:20'],
            'values.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $values = [];
        foreach ((array) $data['values'] as $key => $value) {
            if (is_string($key)) {
                $values[$key] = is_string($value) ? $value : '';
            }
        }

        return response()->json(['data' => $this->connections->save($provider, isset($data['company_id']) ? (string) $data['company_id'] : null, $values)]);
    }

    /**
     * Tests saved keys again.
     *
     * @response array{data: array{id: string, company_id: string|null, status: string, label: string, detail: string|null, mode: string, settings: array<string, mixed>, last_tested_at: string|null, message: string}}
     */
    public function test(string $connection): JsonResponse
    {
        return response()->json(['data' => $this->connections->retest($connection)]);
    }

    public function destroy(string $connection): Response
    {
        $this->connections->remove($connection);

        return response()->noContent();
    }

    /**
     * Sends a test email to you, the way the company sends email.
     *
     * @response array{data: array{sent_to: string}}
     */
    public function testEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['present', 'nullable', 'uuid']]);

        return response()->json(['data' => ['sent_to' => $this->connections->sendTestEmail(isset($data['company_id']) ? (string) $data['company_id'] : null)]]);
    }
}
