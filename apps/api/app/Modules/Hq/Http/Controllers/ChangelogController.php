<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\Hq\Models\HqChangelog;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** What's new: published from HQ, shown in every workspace at once (Sprint 30C). */
final readonly class ChangelogController
{
    public function __construct(private Cells $cells, private PlatformSettings $platform, private HqAudit $audit) {}

    /** @response array{data: list<array{id: string, title: string, body: string, published_on: string}>} */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => HqChangelog::recent(50)]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::FEATURES_MANAGE);
        $data = $request->validate(['title' => ['required', 'string', 'min:3', 'max:120'], 'body' => ['required', 'string', 'max:2000'], 'published_on' => ['required', 'date'],
            'feedback_ids' => ['sometimes', 'array', 'max:50'], 'feedback_ids.*' => ['uuid']]);
        // Sprint 46B: thank, by name, the people behind the ideas and issues this ships (only those who chose to be named).
        $ids = array_values(array_unique(array_map(strval(...), $data['feedback_ids'] ?? [])));
        $thanks = array_values(array_unique(array_filter(HqFeedback::query()->whereIn('id', $ids)->pluck('credit')->all(), fn (mixed $c): bool => is_string($c) && $c !== '')));
        sort($thanks);
        $entry = HqChangelog::create(['title' => trim(strip_tags((string) $data['title'])), 'body' => trim(strip_tags((string) $data['body'])), 'published_on' => $data['published_on'], 'created_by' => $staff->id,
            'feedback_ids' => $ids, 'thanks' => $thanks]);
        $this->audit->record('hq.changelog.published', 'changelog', $entry->id, ['after' => ['title' => $entry->title]], $staff);
        $cells = $this->cells->putToAll('platform/settings', ['settings' => $this->platform->feed()]);

        return response()->json(['data' => HqChangelog::recent(50), 'cells' => $cells], 201);
    }

    public function destroy(string $entry): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::FEATURES_MANAGE);
        HqChangelog::query()->findOrFail($entry)->delete();
        $this->audit->record('hq.changelog.removed', 'changelog', $entry, [], $staff);
        $this->cells->putToAll('platform/settings', ['settings' => $this->platform->feed()]);

        return response()->json(['data' => HqChangelog::recent(50)]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.');
    }
}
