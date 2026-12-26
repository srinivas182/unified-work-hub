<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http\Controllers;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Setup\Services\GoLive;
use Illuminate\Http\JsonResponse;

/** Settings → Go live (Sprint 49A, ADR-0141). */
final readonly class GoLiveController
{
    public function __construct(private GoLive $goLive) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->goLive->checklist()]);
    }

    public function store(Organisations $organisations): JsonResponse
    {
        $group = $organisations->currentGroup() ?? throw new \LogicException('No workspace.');

        return response()->json(['data' => $this->goLive->goLive($group->id) + $this->goLive->checklist()]);
    }
}
