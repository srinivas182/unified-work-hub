<?php

declare(strict_types=1);

namespace App\Modules\Credits\Http\Controllers;

use App\Modules\Credits\Services\Credits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Settings → WhatsApp credit (Sprint 29D). */
final readonly class CreditsController
{
    public function __construct(private Credits $credits) {}

    /** @response array{data: array<string, mixed>} */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->credits->overview()]);
    }

    /**
     * What a send would cost, shown before sending.
     *
     * @response array{data: array{messages: int, free: int, cost: int, balance: int, enough: bool, sentence: string}}
     */
    public function estimate(Request $request): JsonResponse
    {
        $d = $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'category' => ['required', 'in:marketing,utility,authentication,service'],
            'count' => ['required_without:phones', 'integer', 'min:1', 'max:100000'],
            'phones' => ['sometimes', 'array', 'max:5000'],
            'phones.*' => ['string', 'max:20'],
        ]);

        return response()->json(['data' => $this->credits->estimate(isset($d['company_id']) ? (string) $d['company_id'] : null, (string) $d['category'],
            (int) ($d['count'] ?? 0), array_values(array_map('strval', (array) ($d['phones'] ?? []))))]);
    }

    /**
     * Top up, split between companies. Returns where to pay, or done.
     *
     * @response array{data: array{url?: string, done?: bool, message?: string}}
     */
    public function topUp(Request $request): JsonResponse
    {
        $d = $request->validate(['split' => ['required', 'array', 'min:1', 'max:100'], 'split.*' => ['integer', 'min:0', 'max:10000000']]);

        return response()->json(['data' => $this->credits->buy((array) $d['split'])]);
    }

    /** @response array{data: array<string, mixed>} */
    public function move(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['required', 'uuid'], 'to' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1', 'max:10000000']]);
        $this->credits->move((string) $d['from'], (string) $d['to'], (int) $d['amount']);

        return response()->json(['data' => $this->credits->overview()]);
    }

    /** @response array{data: array<string, mixed>} */
    public function settings(Request $request, string $wallet): JsonResponse
    {
        $d = $request->validate(['low_alert' => ['required', 'integer', 'min:0', 'max:10000000'], 'auto_topup' => ['present', 'nullable', 'integer', 'min:0', 'max:10000000']]);
        $this->credits->settings($wallet, (int) $d['low_alert'], isset($d['auto_topup']) ? (int) $d['auto_topup'] : null);

        return response()->json(['data' => $this->credits->overview()]);
    }

    /** @response array{data: array<string, mixed>} */
    public function statement(Request $request, string $wallet): JsonResponse|Response
    {
        $d = $request->validate(['month' => ['required', 'date_format:Y-m'], 'format' => ['sometimes', 'in:json,csv']]);
        $statement = $this->credits->statement($wallet, (string) $d['month']);
        if (($d['format'] ?? 'json') === 'csv') {
            return response(Credits::csv($statement), 200, ['Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="whatsapp-credit-'.$d['month'].'.csv"', 'Cache-Control' => 'private, no-store']);
        }

        return response()->json(['data' => $statement]);
    }
}
