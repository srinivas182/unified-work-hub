<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http\Controllers;

use App\Modules\Setup\Services\Baselines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Settings → Starting point: how each company works before the pilot, and what the app measures (Sprint 48B, ADR-0140). */
final readonly class BaselineController
{
    public function __construct(private Baselines $baselines) {}

    public function index(): JsonResponse
    {
        $questions = [];
        foreach (Baselines::QUESTIONS as $key => $q) {
            $questions[] = ['key' => $key, 'label' => $q['label'], 'help' => $q['help'], 'unit' => $q['unit'], 'max' => $q['max'], 'measured' => $q['measured']];
        }

        return response()->json(['data' => $this->baselines->overview(), 'questions' => $questions, 'tools' => Baselines::TOOLS]);
    }

    public function save(Request $request, string $company): JsonResponse
    {
        $request->validate([
            'values' => ['required', 'array'],
            'values.tools' => ['nullable', 'array', 'max:10'],
            'values.tools.*' => ['string', 'max:60'],
            'values.pain' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values');
        $this->baselines->saveBefore($company, $values);

        return response()->json(['data' => $this->baselines->overview()]);
    }

    public function measure(string $company): JsonResponse
    {
        return response()->json(['data' => $this->baselines->measure($company)], 201);
    }
}
