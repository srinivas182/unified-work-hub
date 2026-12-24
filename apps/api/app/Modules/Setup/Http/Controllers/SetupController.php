<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http\Controllers;

use App\Modules\Setup\Services\FirstSteps;
use App\Modules\Setup\Services\GettingStarted;
use App\Modules\Setup\Services\PackCatalogue;
use App\Modules\Setup\Services\SetupAdvisor;
use App\Modules\Setup\Services\SetupApplier;
use App\Support\Packs\PackShape;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Setting a company up from a description (ADR-0032). */
final readonly class SetupController
{
    public function __construct(private SetupAdvisor $advisor, private SetupApplier $applier, private PackCatalogue $packs) {}

    /** @response array{data: list<array{key: string, name: string, industry: string, description: string}>} */
    public function packs(): JsonResponse
    {
        $out = [];
        foreach ($this->packs->all() as $key => $pack) {
            $out[] = ['key' => $key, 'name' => (string) ($pack['name'] ?? $key), 'industry' => (string) ($pack['industry'] ?? ''), 'description' => (string) ($pack['description'] ?? '')];
        }

        return response()->json(['data' => $out]);
    }

    /** Suggests a start from the owner's description; with `pack`, shows that pack instead. */
    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'pack' => ['nullable', 'string', 'max:60'],
        ]);
        $plan = $this->advisor->suggest((string) $data['description'], isset($data['pack']) ? (string) $data['pack'] : null);

        return response()->json(['data' => $plan]);
    }

    /** @response array{data: list<array{part: string, done: bool, text: string, link: string|null}>} */
    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'pack' => ['required', 'string', 'max:60'],
            'wording' => ['required', 'boolean'],
            'job_types' => ['present', 'array', 'max:10'],
            'job_types.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{0,39}$/'],
            'job_types.*.name' => ['required', 'string', 'max:60'],
            'job_types.*.statuses' => ['nullable', Rule::in(PackShape::STATUS_PRESETS)],
            'job_types.*.fields' => ['present', 'array', 'max:30'],
            'workflows' => ['present', 'array', 'max:10'],
            'workflows.*' => ['string', 'max:60'],
            'routing_words' => ['present', 'array', 'max:20'],
            'routing_words.*' => ['string', 'max:40'],
        ]);
        $types = [];
        foreach ((array) $data['job_types'] as $t) {
            $types[] = [
                'key' => (string) $t['key'],
                'name' => (string) $t['name'],
                'statuses' => isset($t['statuses']) ? (string) $t['statuses'] : null,
                'fields' => array_values(array_filter((array) $t['fields'], 'is_array')),
            ];
        }

        return response()->json(['data' => $this->applier->apply((string) $data['company_id'], [
            'pack' => (string) $data['pack'],
            'wording' => (bool) $data['wording'],
            'job_types' => $types,
            'workflows' => array_values(array_map(strval(...), (array) $data['workflows'])),
            'routing_words' => array_values(array_map(strval(...), (array) $data['routing_words'])),
        ])]);
    }

    /** A new company's first steps, ticked off from what happened (Sprint 27C). */
    public function firstSteps(Request $request, FirstSteps $steps): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $steps->for((string) $d['company_id'])]);
    }

    /**
     * Getting started after sign-up: the free trial and the hub to check (Sprint 29B).
     *
     * @response array{data: array{trial: array{package: string, ends_on: string, days_left: int}|null, description: string|null, tips_off: bool, signed_up: bool}}
     */
    public function gettingStarted(GettingStarted $gettingStarted): JsonResponse
    {
        return response()->json(['data' => $gettingStarted->show()]);
    }

    /** Stops the getting-started tips. */
    public function tipsOff(GettingStarted $gettingStarted): JsonResponse
    {
        $gettingStarted->stopTips();

        return response()->json(['status' => 'stopped']);
    }
}
