<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\TestMail;
use App\Support\Http\ProblemException;
use App\Support\Security\TestTwoFactorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Settings → Test emails (test servers only, 2 Jan 2027): what the hub would have sent to the sample
 * people's made-up addresses, newest first, with the links and codes picked out. Owners and admins.
 */
final readonly class TestMailController
{
    /** @response array{data: list<array{id: string, to: list<string>, subject: string, body: string, links: list<string>, codes: list<string>, sent_at: string|null}>} */
    public function index(): JsonResponse
    {
        if (! TestTwoFactorCode::active()) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This page is only on test servers.');
        }
        Gate::authorize('organisation.group.manage');

        return response()->json(['data' => TestMail::query()->latest()->limit(100)->get()->map(function (TestMail $m): array {
            preg_match_all('#https?://[^\s()<>"\'\[\]]+#', $m->body, $links);
            preg_match_all('/\b\d{6}\b/', $m->body, $codes);

            return ['id' => $m->id, 'to' => $m->recipients, 'subject' => $m->subject, 'body' => $m->body,
                'links' => array_values(array_unique($links[0])), 'codes' => array_values(array_unique($codes[0])), 'sent_at' => $m->created_at?->toIso8601String()];
        })->values()->all()]);
    }
}
