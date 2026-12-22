<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\Template;
use Illuminate\Http\JsonResponse;

/** Published industry packs, for cells (signed internal call; ADR-0032). */
final readonly class TemplateFeedController
{
    /** @response array{data: list<array{key: string, version: int, content: array<string, mixed>}>} */
    public function industryPacks(): JsonResponse
    {
        $packs = Template::query()->where('kind', 'industry-pack')->where('status', 'published')->whereNotNull('content')->orderBy('key')->get()
            ->map(fn (Template $t): array => ['key' => $t->key, 'version' => $t->version, 'content' => ($t->content ?? []) + ['name' => $t->name, 'industry' => $t->industry, 'description' => $t->description]])
            ->values()->all();

        return response()->json(['data' => $packs]);
    }
}
