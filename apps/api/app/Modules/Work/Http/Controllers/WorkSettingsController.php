<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Http\Presenters\JobPresenter;
use App\Modules\Work\Models\JobType;
use App\Modules\Work\Models\SavedView;
use App\Modules\Work\Permissions;
use App\Modules\Work\Services\JobAccess;
use App\Modules\Work\Services\JobTypes;
use App\Modules\Work\Services\SavedViews;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Job types and statuses, and saved views. */
final readonly class WorkSettingsController
{
    public function __construct(private JobTypes $types, private JobAccess $access, private JobPresenter $presenter) {}

    /**
     * Job types for a company.
     *
     * Group-wide types plus the company's own, with their statuses.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function types(string $company): JsonResponse
    {
        if (! $this->access->can(Permissions::JOB_VIEW, $company) && ! $this->access->can(Permissions::JOB_VIEW_OWN, $company)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see this company’s jobs.');
        }

        return response()->json(['data' => $this->types->forCompany($company)->map(fn (JobType $t): array => $this->presenter->type($t))->values()->all()]);
    }

    /**
     * Create or change a job type.
     *
     * Each status is open, active, done or cancelled. Leave `company_id`
     * empty for a type every company can use (group admins).
     */
    public function saveType(Request $request, ?string $type = null): JsonResponse
    {
        $data = $request->validate([
            'company_id' => [$type === null ? 'nullable' : 'prohibited', 'uuid'],
            'key' => [$type === null ? 'required' : 'prohibited', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'],
            'name' => ['required', 'string', 'max:60'],
            'statuses' => ['required', 'array', 'min:2', 'max:12'],
            'statuses.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'],
            'statuses.*.name' => ['required', 'string', 'max:40'],
            'statuses.*.category' => ['required', Rule::in(JobType::CATEGORIES)],
            'default_status' => ['required', 'string', 'max:40'],
            'fields' => ['sometimes', 'array', 'max:30'],
        ]);

        $model = $type !== null ? JobType::query()->findOrFail($type) : null;
        $companyId = $model !== null ? $model->company_id : ($data['company_id'] ?? null);
        $allowed = $companyId === null ? $this->access->canGroupWide(Permissions::TYPE_MANAGE) : $this->access->can(Permissions::TYPE_MANAGE, (string) $companyId);
        if (! $allowed) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t set up job types here.');
        }

        /** @var list<array{key: string, name: string, category: string}> $statuses */
        $statuses = array_map(static fn (array $s): array => ['key' => (string) $s['key'], 'name' => trim(strip_tags((string) $s['name'])), 'category' => (string) $s['category']], $data['statuses']);
        $saved = $this->types->save($model, is_string($companyId) ? $companyId : null, $model->key ?? (string) $data['key'],
            trim(strip_tags((string) $data['name'])), $statuses, (string) $data['default_status'], isset($data['fields']) ? (array) $data['fields'] : null);

        return response()->json(['data' => $this->presenter->type($saved)], $model === null ? 201 : 200);
    }

    /**
     * Saved views.
     *
     * Yours, plus those shared with your companies or the whole group.
     *
     * @response array{data: list<array{id: string, name: string, layout: string, filters: array<string, mixed>, scope: string, company_id: string|null}>}
     */
    public function views(SavedViews $views): JsonResponse
    {
        return response()->json(['data' => $views->forMe()->map(fn (SavedView $v): array => self::view($v))->values()->all()]);
    }

    /** Save a view (scope "me", "company" or "group"). */
    public function saveView(Request $request, SavedViews $views, ?string $view = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'layout' => ['required', Rule::in(SavedView::LAYOUTS)],
            'filters' => ['present', 'array'],
            'scope' => ['required', 'in:me,company,group'],
            'company_id' => ['required_if:scope,company', 'nullable', 'uuid'],
        ]);
        $model = $view !== null ? SavedView::query()->findOrFail($view) : null;
        /** @var array<string, mixed> $filters */
        $filters = $data['filters'];
        $scope = match ((string) $data['scope']) {
            'company' => 'company',
            'group' => 'group',
            default => 'me',
        };
        $saved = $views->save($model, trim(strip_tags((string) $data['name'])), (string) $data['layout'], $filters, $scope,
            isset($data['company_id']) ? (string) $data['company_id'] : null);

        return response()->json(['data' => self::view($saved)], $model === null ? 201 : 200);
    }

    public function deleteView(string $view, SavedViews $views): JsonResponse
    {
        $views->delete(SavedView::query()->findOrFail($view));

        return response()->json(['status' => 'deleted']);
    }

    /** @return array{id: string, name: string, layout: string, filters: array<string, mixed>, scope: string, company_id: string|null} */
    private static function view(SavedView $v): array
    {
        return [
            'id' => $v->id,
            'name' => $v->name,
            'layout' => $v->layout,
            'filters' => $v->filters,
            'scope' => $v->user_id !== null ? 'me' : ($v->company_id !== null ? 'company' : 'group'),
            'company_id' => $v->company_id,
        ];
    }
}
