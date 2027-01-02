<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Services\BankDetails;
use App\Modules\Purchasing\Services\Payables;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\Suppliers;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** The group's suppliers and their documents (Sprint 23B, ADR-0051). */
final readonly class SupplierController
{
    public function __construct(private Suppliers $suppliers, private PurchaseOrders $orders, private Payables $payables) {}

    /** @return array<string, mixed> */
    public static function rules(bool $create): array
    {
        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:160'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{6,30}$/'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'vat_number' => ['sometimes', 'nullable', 'regex:/^4\d{9}$/'],
            'registration_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'bbbee_level' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:8'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'company_ids' => ['sometimes', 'array', 'max:50'], 'company_ids.*' => ['uuid'],
        ];
    }

    /**
     * The group's suppliers, with what's on order, spend over the last year and document status.
     *
     * @response array{data: array{suppliers: list<array<string, mixed>>, can_manage: bool}}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'company_id' => ['nullable', 'uuid'], 'archived' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->suppliers->list(isset($data['q']) ? (string) $data['q'] : null, isset($data['company_id']) ? (string) $data['company_id'] : null,
            (bool) ($data['archived'] ?? false))]);
    }

    /**
     * Supplier names for the "which supplier?" box (everyone who can ask to buy).
     *
     * @response array{data: list<array{id: string, name: string, email: string|null, phone: string|null}>}
     */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $this->suppliers->search((string) $data['q'])]);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $supplier): JsonResponse
    {
        $show = $this->suppliers->show($supplier);

        // What we owe them (Sprint R3), for people who can see it; null otherwise.
        return response()->json(['data' => $show + ['balance' => $this->payables->supplierBalance((string) $show['id'])]]);
    }

    /**
     * Adds a supplier for the whole group. A supplier with the same VAT number or email answers 409 `duplicate` unless `force`.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(self::rules(true) + ['force' => ['sometimes', 'boolean']]);
        $force = (bool) ($data['force'] ?? false);
        unset($data['force']);

        return response()->json(['data' => $this->suppliers->create($data, $force)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function update(Request $request, string $supplier): JsonResponse
    {
        $data = $request->validate(self::rules(false) + ['archived' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->suppliers->update($supplier, $data)]);
    }

    /**
     * Adds a document to a supplier's record: B-BBEE certificate, tax clearance, registration.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function document(Request $request, string $supplier): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:10240'], 'kind' => ['required', Rule::in(Suppliers::DOCUMENT_KINDS)],
            'expires_on' => ['nullable', 'date_format:Y-m-d']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the document.', ['errors' => ['file' => ['Add the document.']]]);
        }

        return response()->json(['data' => $this->suppliers->staffDocument($supplier, $file, (string) $data['kind'], isset($data['expires_on']) ? (string) $data['expires_on'] : null)], 201);
    }

    /**
     * A private link to the supplier portal, to send to the supplier yourself (works for 90 days).
     *
     * @response array{data: array{url: string}}
     */
    public function link(string $supplier): JsonResponse
    {
        return response()->json(['data' => ['url' => $this->suppliers->shareLink($supplier)]]);
    }

    /** Opens a supplier document through its signed link. */
    public function file(Request $request, string $document): Response
    {
        $doc = $this->suppliers->documentForDownload((string) $request->attributes->get('uwh.group_id'), $document)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This document is no longer available.');

        return response((string) $this->suppliers->disk()->get($doc->path), 200, [
            'Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="'.addcslashes($doc->name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Writes to the supplier about an order; they reply in the supplier portal.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function message(Request $request, string $order): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $this->orders->message($order, (string) $data['body'])], 201);
    }

    /** @return array<string, mixed> */
    public static function bankRules(): array
    {
        return [
            'bank' => ['required', Rule::in(BankDetails::BANKS)], 'account_holder' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'regex:/^[0-9 ]{6,20}$/'], 'branch_code' => ['nullable', 'regex:/^\d{6}$/'],
            'account_type' => ['nullable', 'in:cheque,savings,transmission'],
        ];
    }

    /**
     * Records new bank details for a supplier. They're used only after someone else phones the supplier to check.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function bank(Request $request, string $supplier, BankDetails $bank): JsonResponse
    {
        /** @var array{bank: string, account_holder: string, account_number: string, branch_code?: string|null, account_type?: string|null} $data */
        $data = $request->validate(self::bankRules());

        return response()->json(['data' => $bank->request($this->suppliers->find($supplier), $data, 'staff', null)], 201);
    }

    /**
     * Confirms a bank change after phoning the supplier on the number on file (someone other than whoever asked).
     *
     * @response array{data: array<string, mixed>}
     */
    public function verifyBank(Request $request, string $account, BankDetails $bank): JsonResponse
    {
        $data = $request->validate(['phoned' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $bank->verify($account, (bool) $data['phoned'], isset($data['note']) ? (string) $data['note'] : null)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function rejectBank(Request $request, string $account, BankDetails $bank): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $bank->reject($account, (string) $data['note'])]);
    }
}
