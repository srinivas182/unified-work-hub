<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\PayrollJournals;

use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Read-only calls to SimplePay's API (Sprint 38D). Amounts come back in rands. */
final readonly class SimplePayClient
{
    public const BASE = 'https://api.payroll.simplepay.cloud/v1';

    public function __construct(private string $apiKey) {}

    /** @return list<array{id: string, name: string}> */
    public function clients(): array
    {
        return array_values(array_filter(array_map(static fn ($c): ?array => is_array($c) && isset($c['client']['id'])
            ? ['id' => (string) $c['client']['id'], 'name' => (string) ($c['client']['name'] ?? '')] : null, (array) $this->get('/clients/'))));
    }

    /** @return list<array{id: string, period_end: string, total: float, special: bool}> */
    public function runs(string $clientId): array
    {
        return array_values(array_filter(array_map(static fn ($r): ?array => is_array($r) && isset($r['payment_run']['id'])
            ? ['id' => (string) $r['payment_run']['id'], 'period_end' => (string) ($r['payment_run']['period_end_date'] ?? ''), 'total' => (float) ($r['payment_run']['total'] ?? 0),
                'special' => (bool) ($r['payment_run']['special'] ?? false)] : null, (array) $this->get('/clients/'.rawurlencode($clientId).'/payment_runs'))));
    }

    /**
     * A pay run's accounting lines: debits and credits with their labels.
     *
     * @return list<array{side: string, category: string, label: string, amount_minor: int}>
     */
    public function accounting(string $runId): array
    {
        $data = (array) $this->get('/payment_runs/'.rawurlencode($runId).'/accounting');
        $out = [];
        foreach (['debit', 'credit'] as $side) {
            foreach ((array) ($data[$side] ?? []) as $line) {
                if (! is_array($line)) {
                    continue;
                }
                $amount = $line['amount'] ?? 0;
                $total = is_array($amount) ? array_sum(array_map('floatval', $amount)) : (float) $amount;
                $minor = (int) round($total * 100);
                if ($minor !== 0) {
                    $out[] = ['side' => $side, 'category' => (string) ($line['category'] ?? ''), 'label' => trim((string) ($line['label'] ?? $line['line_item'] ?? 'Payroll')), 'amount_minor' => $minor];
                }
            }
        }

        return $out;
    }

    private function get(string $path): mixed
    {
        try {
            $response = Http::timeout(20)->withHeaders(['Authorization' => $this->apiKey])->acceptJson()->get(self::BASE.$path);
        } catch (ConnectionException) {
            throw new ProblemException(503, 'simplepay-down', 'SimplePay didn’t answer', 'Try again in a few minutes.');
        }

        return $this->body($response);
    }

    private function body(Response $r): mixed
    {
        if ($r->status() === 401 || $r->status() === 403) {
            throw new ProblemException(409, 'simplepay-key', 'SimplePay refused the key', 'Check the SimplePay connection on the Integrations page.');
        }
        if (! $r->successful()) {
            throw new ProblemException(502, 'simplepay-error', 'SimplePay answered with an error', 'Try again shortly ('.$r->status().').');
        }

        return $r->json();
    }
}
