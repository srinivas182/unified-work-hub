<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Documents\Http\Presenters\DocumentPresenter;
use App\Modules\Documents\Models\Template;
use App\Modules\Documents\Services\Templates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Document templates in Markdown with {{merge.fields}}. */
final readonly class TemplateController
{
    public function __construct(private Templates $templates, private DocumentPresenter $presenter) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(Request $request): JsonResponse
    {
        $companyId = $request->validate(['company_id' => ['nullable', 'uuid']])['company_id'] ?? null;

        return response()->json(['data' => $this->templates->list($companyId)->map(fn (Template $t): array => $this->presenter->template($t))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);

        return response()->json(['data' => $this->presenter->template($this->templates->save(null, $data['company_id'] ?? null, $data['name'], $data['body']))], 201);
    }

    public function update(Request $request, string $template): JsonResponse
    {
        $data = $this->validated($request, false);

        return response()->json(['data' => $this->presenter->template($this->templates->save($this->templates->find($template), null, $data['name'], $data['body']))]);
    }

    public function destroy(string $template): Response
    {
        $this->templates->archive($this->templates->find($template));

        return response()->noContent();
    }

    /** @return array{company_id?: string|null, name: string, body: string} */
    private function validated(Request $request, bool $creating): array
    {
        /** @var array{company_id?: string|null, name: string, body: string} */
        return $request->validate([
            'company_id' => $creating ? ['present', 'nullable', 'uuid'] : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:50000'],
        ]);
    }
}
