<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Http\Requests\SavePurchaseRequest;
use App\Modules\Purchasing\Services\PhotoReader;
use App\Modules\Purchasing\Services\Photos;
use App\Modules\Purchasing\Services\PurchaseRequests;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** Asking to buy things, with photos (Sprint 23A, ADR-0050). */
final readonly class PurchaseRequestController
{
    public function __construct(private PurchaseRequests $requests, private Photos $photos, private PhotoReader $reader) {}

    /**
     * A company's purchase requests: `mine`, `all` or `to_order`.
     *
     * @response array{data: array{requests: list<array{id: string, number: string, status: string, title: string, total_minor: int, supplier_name: string|null, needed_by: string|null, requested_by_name: string, requested_at: string, photo_count: int, order_id: string|null, order_number: string|null}>, to_order_count: int, can_see_all: bool, can_order: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'show' => ['nullable', 'in:mine,all,to_order']]);

        return response()->json(['data' => $this->requests->list((string) $data['company_id'], (string) ($data['show'] ?? 'mine'))]);
    }

    /**
     * Asks to buy something. With `ask` it goes for approval straight away.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(SavePurchaseRequest $request): JsonResponse
    {
        $extra = $request->validate(['company_id' => ['required', 'uuid'], 'ask' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->requests->create((string) $extra['company_id'], $request->validated(), (bool) ($extra['ask'] ?? false))], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $purchaseRequest): JsonResponse
    {
        return response()->json(['data' => $this->requests->show($purchaseRequest)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function update(SavePurchaseRequest $request, string $purchaseRequest): JsonResponse
    {
        return response()->json(['data' => $this->requests->save($purchaseRequest, $request->validated())]);
    }

    /** @response array{data: array<string, mixed>} */
    public function submit(string $purchaseRequest): JsonResponse
    {
        return response()->json(['data' => $this->requests->submit($purchaseRequest)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function cancel(string $purchaseRequest): JsonResponse
    {
        return response()->json(['data' => $this->requests->cancel($purchaseRequest)]);
    }

    /**
     * Keeps a photo (or PDF) for a request or delivery about to be saved. Up to 10 MB.
     *
     * @response 201 array{data: array{id: string, name: string, mime: string, size: int, url: string, shows_inline: bool}}
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'for' => ['required', 'in:request,receipt'], 'file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add a photo.', ['errors' => ['file' => ['Add a photo.']]]);
        }
        $photo = $this->photos->upload($file, (string) $data['company_id'], (string) $data['for']);

        return response()->json(['data' => ['id' => $photo->id, 'name' => $photo->name, 'mime' => $photo->mime, 'size' => $photo->size, 'url' => $this->photos->link($photo),
            'shows_inline' => in_array($photo->mime, Photos::INLINE, true)]], 201);
    }

    /**
     * Suggests what's being bought from a photo the person just added (AI; they check it).
     *
     * @response array{data: array{title: string|null, supplier_name: string|null, prices_include_vat: bool, lines: list<array{description: string, quantity_milli: int, unit_price_minor: int|null}>}}
     */
    public function readPhoto(string $photo): JsonResponse
    {
        return response()->json(['data' => $this->reader->suggest($photo)]);
    }

    /** Opens a photo through its signed link (the signature is the permission). */
    public function file(Request $request, string $photo): Response
    {
        $model = $this->photos->forDownload((string) $request->attributes->get('uwh.group_id'), $photo)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This photo is no longer available.');
        $inline = in_array($model->mime, Photos::INLINE, true);

        return response($this->photos->bytes($model), 200, [
            'Content-Type' => $inline ? $model->mime : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($model->name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store',
        ]);
    }
}
