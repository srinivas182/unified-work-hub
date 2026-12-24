<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Services\SupplierPortal;
use App\Modules\Purchasing\Services\Suppliers;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** The free supplier portal, reached by a private link (Sprint 23B, ADR-0051). */
final readonly class SupplierPortalController
{
    public function __construct(private SupplierPortal $portal) {}

    /**
     * The supplier's orders from every company in the group, their details and documents.
     *
     * @response array{data: array<string, mixed>}
     */
    public function home(string $token): JsonResponse
    {
        return response()->json(['data' => $this->portal->home($token)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function order(string $token, string $order): JsonResponse
    {
        return response()->json(['data' => $this->portal->order($token, $order)]);
    }

    public function pdf(string $token, string $order): Response
    {
        [$name, $bytes] = $this->portal->pdf($token, $order);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Accepts the order (with the delivery date) or declines it (with the reason).
     *
     * @response array{data: array<string, mixed>}
     */
    public function answer(Request $request, string $token, string $order): JsonResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'promised_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'], 'name' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $this->portal->answer($token, $order, (bool) $data['accept'], isset($data['promised_on']) ? (string) $data['promised_on'] : null,
            isset($data['note']) ? (string) $data['note'] : null, (string) $data['name'])]);
    }

    /** @response 201 array{data: array<string, mixed>} */
    public function message(Request $request, string $token, string $order): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $this->portal->message($token, $order, (string) $data['name'], (string) $data['body'])], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function details(Request $request, string $token): JsonResponse
    {
        $rules = SupplierController::rules(false);
        unset($rules['name'], $rules['notes'], $rules['company_ids'], $rules['company_ids.*']);

        return response()->json(['data' => $this->portal->details($token, $request->validate($rules))]);
    }

    /** @response 201 array{data: array<string, mixed>} */
    public function document(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:10240'], 'kind' => ['required', Rule::in(Suppliers::DOCUMENT_KINDS)],
            'expires_on' => ['nullable', 'date_format:Y-m-d']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the document.', ['errors' => ['file' => ['Add the document.']]]);
        }

        return response()->json(['data' => $this->portal->document($token, $file, (string) $data['kind'], isset($data['expires_on']) ? (string) $data['expires_on'] : null)], 201);
    }

    /**
     * The supplier sends their invoice for an order (PDF or photo).
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function invoice(Request $request, string $token, string $order): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:10240']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the invoice.', ['errors' => ['file' => ['Add the invoice.']]]);
        }

        return response()->json(['data' => $this->portal->invoice($token, $order, $file)], 201);
    }

    /**
     * Asks to change bank details, with the bank's confirmation letter. The company phones to check before using them.
     *
     * @response array{data: array<string, mixed>}
     */
    public function bank(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(SupplierController::bankRules() + ['name' => ['required', 'string', 'max:120'], 'letter' => ['required', 'file', 'max:10240']]);
        $letter = $request->file('letter');
        if (! $letter instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the bank’s letter.', ['errors' => ['letter' => ['Add the bank’s letter.']]]);
        }
        $name = (string) $data['name'];
        unset($data['name'], $data['letter']);

        /** @var array{bank: string, account_holder: string, account_number: string, branch_code?: string|null, account_type?: string|null} $data */
        return response()->json(['data' => $this->portal->bank($token, $data, $name, $letter)]);
    }
}
