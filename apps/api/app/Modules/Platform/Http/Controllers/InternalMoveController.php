<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\GroupMove;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The control plane moves a workspace between cells (Sprint 47A-2, ADR-0134). Signed internal calls only. */
final readonly class InternalMoveController
{
    public function __construct(private GroupMove $moves) {}

    public function export(Request $request, string $move): JsonResponse
    {
        $d = $request->validate(['group_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->moves->export($move, (string) $d['group_id'])]);
    }

    public function archive(Request $request, string $move): Response
    {
        $d = $request->validate(['group_id' => ['required', 'uuid']]);

        return response($this->moves->archive($move, (string) $d['group_id']), 200, ['Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store']);
    }

    public function import(Request $request, string $move): JsonResponse
    {
        $d = $request->validate(['group_id' => ['required', 'uuid'], 'sha256' => ['required', 'string', 'size:64'], 'expected' => ['required', 'array'], 'expected.*' => ['integer', 'min:0'],
            'archive' => ['required', 'string']]);
        /** @var array<string, int> $expected */
        $expected = $d['expected'];

        return response()->json(['data' => ['tables' => $this->moves->import((string) $d['group_id'], (string) base64_decode((string) $d['archive'], true), (string) $d['sha256'], $expected)]]);
    }

    /** HQ deletes a workspace 90 days after it cancelled (Sprint 53I, ADR-0149). */
    public function erase(Request $request, string $group): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'uuid', Rule::in([$group])]]);

        return response()->json(['data' => $this->moves->erase($group)]);
    }

    public function finish(Request $request, string $move): JsonResponse
    {
        $d = $request->validate(['group_id' => ['required', 'uuid'], 'outcome' => ['required', Rule::in(['moved', 'cancelled', 'discard'])]]);
        $group = (string) $d['group_id'];
        match ($d['outcome']) {
            'moved' => $this->moves->moved($move, $group),
            'cancelled' => $this->moves->cancelled($move, $group),
            default => $this->moves->discard($group),
        };

        return response()->json(['status' => 'ok']);
    }
}
