<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Services\JobImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Open jobs from a spreadsheet (Sprint 48B): a check of every row, then the jobs. */
final readonly class JobImportController
{
    public function __construct(private JobImport $import) {}

    /**
     * @response array{data: array{rows: list<array{row: int, title: string, company: string|null, client: string|null, who: string|null, status: string, message: string}>, ready: int, added: int, errors: int, saved: bool}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'company_id' => ['required', 'uuid'],
            'save' => ['sometimes', 'boolean'],
        ]);
        $file = $request->file('file');
        $csv = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';

        return response()->json(['data' => $this->import->run($csv, (string) $data['company_id'], (bool) ($data['save'] ?? false))]);
    }
}
