<?php

declare(strict_types=1);

namespace App\Modules\Drives\Http\Controllers;

use App\Modules\Drives\Services\Drives;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** OneDrive and Google Drive (Sprint 45C, ADR-0129). */
final readonly class DriveController
{
    public function __construct(private Drives $drives) {}

    public function status(): JsonResponse
    {
        return response()->json(['data' => $this->drives->status()]);
    }

    public function connect(Request $request): JsonResponse
    {
        $d = $request->validate(['provider' => ['required', 'in:google,microsoft'], 'back' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => ['url' => $this->drives->start((string) $d['provider'], (string) ($d['back'] ?? '/settings/preferences'))]]);
    }

    /** Microsoft and Google come back to the shared app address; send the browser on to the workspace. */
    public function relay(Request $request): RedirectResponse
    {
        $target = Drives::relayTarget((string) $request->query('state', ''), $request->query());
        abort_if($target === null, 404);

        return redirect()->away($target);
    }

    public function callback(Request $request): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($this->drives->finish($request->getHost(), (string) $request->query('state', ''), is_string($code) ? $code : null, is_string($error) ? $error : null));
    }

    public function disconnect(): Response
    {
        $this->drives->disconnect();

        return response()->noContent();
    }

    public function browse(Request $request): JsonResponse
    {
        $d = $request->validate(['folder' => ['nullable', 'string', 'max:200'], 'q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->drives->browse(isset($d['folder']) ? (string) $d['folder'] : null, isset($d['q']) ? (string) $d['q'] : null)]);
    }

    public function links(string $job): JsonResponse
    {
        return response()->json(['data' => $this->drives->links($job)]);
    }

    public function attach(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['file_ids' => ['required', 'array', 'min:1', 'max:20'], 'file_ids.*' => ['string', 'max:200']]);

        return response()->json(['data' => $this->drives->attach($job, array_values(array_map(strval(...), $d['file_ids'])))], 201);
    }

    public function detach(string $link): Response
    {
        $this->drives->detach($link);

        return response()->noContent();
    }

    public function copies(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->drives->copies((string) $d['company_id'])]);
    }

    public function setFolder(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'folder_id' => ['nullable', 'string', 'max:200'], 'folder_name' => ['nullable', 'string', 'max:250'],
            'invoices' => ['sometimes', 'boolean'], 'month_folders' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->drives->setFolder((string) $d['company_id'], isset($d['folder_id']) ? (string) $d['folder_id'] : null,
            isset($d['folder_name']) ? (string) $d['folder_name'] : null, (bool) ($d['invoices'] ?? true), (bool) ($d['month_folders'] ?? true))]);
    }

    public function retry(string $copy): Response
    {
        $this->drives->retry($copy);

        return response()->noContent();
    }
}
