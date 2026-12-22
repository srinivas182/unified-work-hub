<?php

declare(strict_types=1);

namespace App\Modules\Targets\Http\Controllers;

use App\Modules\Targets\Http\Presenters\TargetPresenter;
use App\Modules\Targets\Models\Clock;
use App\Modules\Targets\Services\Clocks;
use App\Modules\Targets\Services\TargetAccess;
use App\Modules\Targets\Services\TargetSettings;
use App\Modules\Targets\Support\SouthAfricanHolidays;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Working hours, time targets and their escalation, and a job's clocks. */
final readonly class TimeTargetController
{
    public function __construct(
        private TargetSettings $settings,
        private TargetAccess $access,
        private TargetPresenter $presenter,
        private Clocks $clocks,
        private Jobs $jobs,
    ) {}

    /** @response array{data: array<string, mixed>} */
    public function hours(Request $request): JsonResponse
    {
        $companyId = $request->validate(['company_id' => ['nullable', 'uuid']])['company_id'] ?? null;
        $this->access->assertManage($companyId);

        return response()->json(['data' => $this->settings->hours($companyId)]);
    }

    /** Set working hours: up to three opening times per weekday ("1" = Monday), public holidays, extra closed days. */
    public function saveHours(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'inherit' => ['sometimes', 'boolean'],
            'week' => ['required_unless:inherit,true', 'array'],
            'week.*' => ['array', 'max:3'],
            'week.*.*' => ['array', 'size:2'],
            'week.*.*.*' => ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/'],
            'public_holidays' => ['required_unless:inherit,true', 'boolean'],
            'closed_days' => ['nullable', 'array', 'max:100'],
            'closed_days.*' => ['date_format:Y-m-d'],
        ]);
        if (($data['inherit'] ?? false) && isset($data['company_id'])) {
            return response()->json(['data' => $this->settings->inheritHours($data['company_id'])]);
        }
        $week = $this->week((array) ($data['week'] ?? []));

        return response()->json(['data' => $this->settings->saveHours($data['company_id'] ?? null, [
            'week' => $week, 'public_holidays' => (bool) $data['public_holidays'], 'closed_days' => array_values($data['closed_days'] ?? []),
        ])]);
    }

    /**
     * South African public holidays for a year.
     *
     * @response array{data: list<array{date: string, name: string}>}
     */
    public function holidays(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? now()->year);
        $out = [];
        foreach (SouthAfricanHolidays::for($year) as $date => $name) {
            $out[] = ['date' => $date, 'name' => $name];
        }

        return response()->json(['data' => $out]);
    }

    /** @response array{data: list<array<string, mixed>>, can_manage_group: bool} */
    public function rules(): JsonResponse
    {
        return response()->json(['data' => $this->settings->rules()->map($this->presenter->rule(...))->values(), 'can_manage_group' => $this->access->canManageGroup()]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $rule = $this->settings->saveRule(null, $this->ruleInput($request) + ['company_id' => $request->input('company_id')]);

        return response()->json(['data' => $this->presenter->rule($rule)], 201);
    }

    public function updateRule(Request $request, string $rule): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->settings->saveRule($this->settings->rule($rule), $this->ruleInput($request)))]);
    }

    public function destroyRule(string $rule): Response
    {
        $this->settings->deleteRule($this->settings->rule($rule));

        return response()->noContent();
    }

    /**
     * A job's time target clocks: time used, due time, stage.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function job(string $job): JsonResponse
    {
        if ($this->jobs->find($job) === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That job doesn’t exist or you can’t see it.');
        }
        $clocks = Clock::query()->where('job_id', $job)->orderByRaw("kind = 'resolve'")->get();

        return response()->json(['data' => $clocks->map(fn (Clock $c): array => $this->presenter->clock($c, $this->clocks->used($c)))->values()]);
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<int, list<array{0: string, 1: string}>>
     */
    private function week(array $input): array
    {
        $week = [];
        foreach ([1, 2, 3, 4, 5, 6, 7] as $d) {
            $intervals = [];
            foreach ((array) ($input[$d] ?? []) as $i) {
                $intervals[] = [(string) $i[0], (string) $i[1]];
            }
            $week[$d] = $intervals;
        }

        return $week;
    }

    /** @return array<string, mixed> */
    private function ruleInput(Request $request): array
    {
        return $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'job_type' => ['nullable', 'string', 'max:40'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'respond_minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'resolve_minutes' => ['required', 'integer', 'min:1', 'max:500000'],
            'pause_statuses' => ['nullable', 'array', 'max:10'],
            'pause_statuses.*' => ['string', 'max:40'],
            'remind_at' => ['required', 'integer', 'between:10,95'],
            'warn_at' => ['required', 'integer', 'between:20,99'],
            'escalation' => ['nullable', 'array', 'min:1', 'max:6'],
            'escalation.*.after_minutes' => ['required', 'integer', 'min:0', 'max:100000'],
            'escalation.*.to' => ['required', 'array', 'min:1', 'max:5'],
            'escalation.*.to.*.kind' => ['required', 'in:owner,role,user'],
            'escalation.*.to.*.role' => ['required_if:escalation.*.to.*.kind,role', 'string', 'max:40'],
            'escalation.*.to.*.id' => ['required_if:escalation.*.to.*.kind,user', 'uuid'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
