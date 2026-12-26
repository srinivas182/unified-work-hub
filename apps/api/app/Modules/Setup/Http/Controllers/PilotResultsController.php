<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http\Controllers;

use App\Modules\Setup\Services\PilotResults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Settings → Pilot results (Sprint 50, ADR-0143). */
final readonly class PilotResultsController
{
    public function __construct(private PilotResults $results) {}

    public function index(): JsonResponse
    {
        $questions = [];
        foreach (PilotResults::AFTER_QUESTIONS as $key => $q) {
            $questions[] = ['key' => $key, 'label' => $q['label'], 'max' => $q['max']];
        }

        return response()->json(['data' => $this->results->all(), 'questions' => $questions]);
    }

    public function after(Request $request, string $company): JsonResponse
    {
        $request->validate(['values' => ['required', 'array'], 'values.changed' => ['nullable', 'string', 'max:500']]);
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values');
        $this->results->saveAfter($company, $values);

        return response()->json(['data' => $this->results->all()]);
    }

    public function pdf(): Response
    {
        return response($this->results->pdf(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="pilot-results.pdf"']);
    }
}
