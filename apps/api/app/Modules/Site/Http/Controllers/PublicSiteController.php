<?php

declare(strict_types=1);

namespace App\Modules\Site\Http\Controllers;

use App\Modules\Site\Services\Snags;
use App\Modules\Site\Services\Variations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The client's pages: approve a variation, sign off the snag list (Sprint 27B; no account, the link is the key). */
final readonly class PublicSiteController
{
    public function __construct(private Variations $variations, private Snags $snags) {}

    public function variation(string $token): JsonResponse
    {
        return response()->json(['data' => $this->variations->page($token)]);
    }

    public function decide(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', 'in:approve,decline'], 'name' => ['required', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->variations->decide($token, $d['decision'] === 'approve', (string) $d['name'], isset($d['note']) ? (string) $d['note'] : null, $request->ip())]);
    }

    public function snags(string $token): JsonResponse
    {
        return response()->json(['data' => $this->snags->page($token)]);
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $this->snags->sign($token, (string) $d['name'], $request->ip())]);
    }
}
