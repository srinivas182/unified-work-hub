<?php

declare(strict_types=1);

namespace App\Modules\Desk\Http\Controllers;

use App\Modules\Desk\Services\Articles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Help articles: staff drafts, the AI's drafts from tickets, publishing, suggestions (Sprint 25C). */
final readonly class ArticleController
{
    public function __construct(private Articles $articles) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'q' => ['nullable', 'string', 'max:120']]);

        return response()->json(['data' => $this->articles->list((string) $data['company_id'], isset($data['q']) ? (string) $data['q'] : null)]);
    }

    public function show(string $article): JsonResponse
    {
        return response()->json(['data' => $this->articles->show($article)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:300'], 'body' => ['required', 'string', 'max:50000'], 'client_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->articles->save(null, (string) $data['company_id'], ['title' => (string) $data['title'], 'summary' => $data['summary'] ?? null, 'body' => (string) $data['body'], 'client_id' => isset($data['client_id']) ? (string) $data['client_id'] : null])], 201);
    }

    public function update(Request $request, string $article): JsonResponse
    {
        $data = $request->validate(['title' => ['sometimes', 'string', 'max:200'], 'summary' => ['sometimes', 'nullable', 'string', 'max:300'], 'body' => ['sometimes', 'string', 'max:50000'], 'client_id' => ['sometimes', 'nullable', 'uuid']]);
        /** @var array{title?: string, summary?: string|null, body?: string, client_id?: string|null} $fields */
        $fields = $data;

        return response()->json(['data' => $this->articles->save($article, '', $fields)]);
    }

    public function publish(Request $request, string $article): JsonResponse
    {
        $data = $request->validate(['publish' => ['required', 'boolean']]);

        return response()->json(['data' => $this->articles->publish($article, (bool) $data['publish'])]);
    }

    public function fromTicket(string $job): JsonResponse
    {
        $r = $this->articles->draftFromTicket($job);

        return response()->json(['data' => $r], $r['created'] ? 201 : 200);
    }

    public function repeats(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->articles->repeats((string) $d['company_id'])]);
    }

    public function fromTickets(Request $request): JsonResponse
    {
        $d = $request->validate(['job_ids' => ['required', 'array', 'min:1', 'max:10'], 'job_ids.*' => ['uuid']]);
        $r = $this->articles->draftFrom(array_values(array_map('strval', (array) $d['job_ids'])));

        return response()->json(['data' => $r], $r['created'] ? 201 : 200);
    }

    public function forTicket(string $job): JsonResponse
    {
        return response()->json(['data' => $this->articles->forTicket($job)]);
    }
}
