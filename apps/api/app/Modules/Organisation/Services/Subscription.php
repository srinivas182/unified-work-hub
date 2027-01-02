<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Contracts\CreditTopUps;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ControlPlaneClient;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * Paying for the package, from the workspace (Sprint 29C, ADR-0076). The
 * money side lives at HQ; the cell asks on the owner's behalf with a signed
 * call and sends the owner back to their own workspace afterwards.
 */
final readonly class Subscription implements CreditTopUps
{
    public function __construct(private ControlPlaneClient $controlPlane, private Organisations $organisations) {}

    /** @return array<string, mixed> */
    public function show(): array
    {
        return $this->data(fn (): Response => $this->controlPlane->get($this->path()));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function send(string $action, array $body): array
    {
        if (in_array($action, ['checkout', 'payment-method', 'topup', 'addons', 'ai-credits'], true)) {
            $body['return_url'] = $this->returnUrl($action === 'topup' ? '/settings/credits' : '/settings/plan');
        }

        return $this->data(fn (): Response => $this->controlPlane->post($this->path().'/'.$action, $body));
    }

    public function topUp(array $split, bool $automatic): array
    {
        return $this->send('topup', ['split' => $split, 'automatic' => $automatic]);
    }

    public function pdf(string $invoiceId): string
    {
        $data = $this->data(fn (): Response => $this->controlPlane->get($this->path().'/invoices/'.$invoiceId.'/pdf'));
        $pdf = base64_decode(is_string($data['pdf'] ?? null) ? $data['pdf'] : '', true);

        return $pdf !== false ? $pdf : throw new ProblemException(502, 'billing-unavailable', 'Try again', 'We couldn’t get the invoice just now.');
    }

    private function path(): string
    {
        return 'billing/groups/'.($this->organisations->currentGroup()->id ?? throw new \LogicException('No workspace.'));
    }

    private function returnUrl(string $path): string
    {
        $host = $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    /**
     * HQ's answer, or its problem passed on as it is.
     *
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     */
    private function data(callable $call): array
    {
        try {
            $response = $call();
        } catch (RequestException $e) {
            $response = $e->response;
        } catch (ConnectionException|\RuntimeException) {
            throw new ProblemException(502, 'billing-unavailable', 'Billing is busy', 'We couldn’t reach billing just now. Nothing was charged. Try again in a minute.');
        }
        $json = $response->json();
        if ($response->successful() && is_array($json) && is_array($json['data'] ?? null)) {
            return $json['data'];
        }
        if (is_array($json) && $response->status() >= 400 && $response->status() < 500 && is_string($json['detail'] ?? null)) {
            $extra = is_array($json['errors'] ?? null) ? ['errors' => $json['errors']] : [];
            throw new ProblemException($response->status(), (string) ($json['type'] ?? 'billing'), (string) ($json['title'] ?? 'That didn’t work'), $json['detail'], $extra);
        }
        throw new ProblemException(502, 'billing-unavailable', 'Billing is busy', 'We couldn’t reach billing just now. Nothing was charged. Try again in a minute.');
    }
}
