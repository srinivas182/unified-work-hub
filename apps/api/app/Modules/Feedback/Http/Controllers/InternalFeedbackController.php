<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Http\Controllers;

use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Feedback\Services\Feedback;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** HQ's triage comes back to the group (signed call from the control plane). */
final readonly class InternalFeedbackController
{
    public function update(Request $request, TenantContextManager $tenancy, Feedback $feedback, string $group, string $item): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(FeedbackItem::STATUSES)], 'reply' => ['nullable', 'string', 'max:2000'],
            'reward' => ['nullable', 'integer', 'min:0', 'max:10000000']]);
        $found = $tenancy->run(new TenantContext($group), function () use ($feedback, $item, $data): bool {
            $model = FeedbackItem::query()->find($item);
            if ($model === null) {
                return false;
            }
            $feedback->answer($model, (string) $data['status'], isset($data['reply']) ? (string) $data['reply'] : null, fromHq: true,
                reward: isset($data['reward']) ? (int) $data['reward'] : null);

            return true;
        });

        return response()->json(['status' => $found ? 'updated' : 'not-found'], $found ? 200 : 404);
    }
}
