<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Permissions;
use App\Modules\Billing\Services\BillingAccess;
use App\Modules\Billing\Services\BillingSettings;
use App\Modules\Billing\Services\Statements;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Client statements (Sprint 34C). */
final readonly class StatementController
{
    public function __construct(private Statements $statements, private BillingAccess $access, private BillingSettings $settings) {}

    /** @response array{data: array<string, mixed>} */
    public function show(Request $request, string $client): JsonResponse
    {
        [$company, $from, $to] = $this->period($request);
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s invoices.');

        return response()->json(['data' => $this->statements->build($company, $client, $from, $to)]);
    }

    public function pdf(Request $request, string $client): Response
    {
        [$company, $from, $to] = $this->period($request);

        return response($this->statements->pdf($company, $client, $from, $to), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="statement-'.$to.'.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function send(Request $request, string $client): JsonResponse
    {
        [$company, $from, $to] = $this->period($request);
        $data = $request->validate(['email' => ['nullable', 'email:strict', 'max:200'], 'message' => ['nullable', 'string', 'max:2000']]);
        $to = $this->statements->send($company, $client, $from, $to, isset($data['email']) ? (string) $data['email'] : null, isset($data['message']) ? (string) $data['message'] : null);

        return response()->json(['data' => ['sent_to' => $to]]);
    }

    public function sendAll(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'as_at' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->statements->sendAll((string) $data['company_id'], (string) ($data['as_at'] ?? CarbonImmutable::today()->toDateString()), $this->access->userId())]);
    }

    /** @response array{data: array{day: int|null}} */
    public function schedule(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $this->access->assert(Permissions::VIEW, (string) $data['company_id'], 'You can’t see this company’s invoices.');

        return response()->json(['data' => ['day' => $this->settings->for((string) $data['company_id'])->statement_day]]);
    }

    public function setSchedule(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'day' => ['nullable', 'integer', 'between:1,28']]);

        return response()->json(['data' => ['day' => $this->statements->setDay((string) $data['company_id'], isset($data['day']) ? (int) $data['day'] : null)]]);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function period(Request $request): array
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $to = (string) ($data['to'] ?? CarbonImmutable::today()->toDateString());
        $from = (string) ($data['from'] ?? CarbonImmutable::parse($to)->subMonthsNoOverflow(2)->startOfMonth()->toDateString());

        return [(string) $data['company_id'], $from, $to];
    }
}
