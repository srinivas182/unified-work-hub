<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Http\Requests\MakeBatchRequest;
use App\Modules\Purchasing\Http\Requests\MarkPaidRequest;
use App\Modules\Purchasing\Http\Requests\OwedRequest;
use App\Modules\Purchasing\Services\PaymentBatches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Bank batches: invoices ready to pay, one bulk payment file to upload to the bank (Sprint R3, ADR-0169). */
final readonly class PaymentBatchController
{
    public function __construct(private PaymentBatches $batches) {}

    /**
     * The company's bank batches, newest first.
     *
     * @response array{data: array{company_id: string, batches: list<array<string, mixed>>}}
     */
    public function index(OwedRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->batches->list(isset($data['company_id']) ? (string) $data['company_id'] : null)]);
    }

    /**
     * Makes a bank batch from invoices that are ready to pay.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(MakeBatchRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', (array) $data['invoice_ids']));

        return response()->json(['data' => $this->batches->create((string) $data['company_id'], $ids)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $batch): JsonResponse
    {
        return response()->json(['data' => $this->batches->show($batch)]);
    }

    /**
     * Takes an invoice out of a batch that isn't at the bank yet; it's ready to pay again.
     *
     * @response array{data: array<string, mixed>}
     */
    public function removeInvoice(string $batch, string $invoice): JsonResponse
    {
        return response()->json(['data' => $this->batches->removeInvoice($batch, $invoice)]);
    }

    /** Deletes a batch that isn't at the bank yet; its invoices are ready to pay again. */
    public function destroy(string $batch): Response
    {
        $this->batches->cancel($batch);

        return response()->noContent();
    }

    /** The bulk payment file (CSV) to upload to the bank. */
    public function bankFile(string $batch): Response
    {
        [$csv, $name] = $this->batches->bankFile($batch);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.addcslashes($name, '"\\').'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Says the file is uploaded to the bank: the batch can't change any more.
     *
     * @response array{data: array<string, mixed>}
     */
    public function sent(string $batch): JsonResponse
    {
        return response()->json(['data' => $this->batches->markSent($batch)]);
    }

    /**
     * The bank paid the batch: records each payment, posts it to the books and emails each supplier.
     *
     * @response array{data: array<string, mixed>}
     */
    public function paid(MarkPaidRequest $request, string $batch): JsonResponse
    {
        $data = $request->validated();
        /** @var list<string> $notPaid */
        $notPaid = array_values(array_map('strval', (array) ($data['not_paid_invoice_ids'] ?? [])));

        return response()->json(['data' => $this->batches->markPaid($batch, (string) $data['paid_on'], isset($data['reference']) ? (string) $data['reference'] : null, $notPaid)]);
    }
}
