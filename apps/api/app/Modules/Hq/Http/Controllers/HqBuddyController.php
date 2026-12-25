<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqBuddy;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The HQ assistant (Sprint 47B-2): read-only answers for our own team. */
final readonly class HqBuddyController
{
    public function __construct(private HqBuddy $buddy) {}

    public function ask(Request $request): JsonResponse
    {
        $staff = Auth::guard('hq')->user();
        if (! $staff instanceof HqStaff) {
            throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
        }
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_VIEW);
        $d = $request->validate(['text' => ['required', 'string', 'max:2000'], 'history' => ['sometimes', 'array', 'max:20'], 'history.*.role' => ['required', Rule::in(['person', 'buddy'])], 'history.*.text' => ['required', 'string', 'max:4000']]);
        /** @var list<array{role: string, text: string}> $history */
        $history = array_values($d['history'] ?? []);

        return response()->json(['data' => $this->buddy->ask($staff, (string) $d['text'], $history)]);
    }
}
