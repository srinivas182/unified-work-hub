<?php

declare(strict_types=1);

namespace App\Modules\Home\Http\Controllers;

use App\Support\Http\ProblemException;
use App\Support\Summaries\RecordSummary;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;

/** The summary strip at the top of a record's page (Sprint 53E, ADR-0146). */
final readonly class SummaryController
{
    public function __construct(private Container $app) {}

    public function show(string $subject, string $id): JsonResponse
    {
        /** @var list<RecordSummary> $all */
        $all = array_values(array_filter(iterator_to_array($this->app->tagged(RecordSummary::TAG), false), fn (RecordSummary $s): bool => $s->subject() === $subject));
        $owner = array_values(array_filter($all, fn (RecordSummary $s): bool => $s->owns()))[0] ?? null;
        $mine = $owner?->figures($id);
        if ($owner === null || $mine === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That doesn’t exist or you can’t see it.');
        }
        $figures = $mine;
        foreach ($all as $s) {
            if (! $s->owns()) {
                $figures = [...$figures, ...($s->figures($id) ?? [])];
            }
        }

        return response()->json(['data' => ['figures' => $figures]]);
    }
}
