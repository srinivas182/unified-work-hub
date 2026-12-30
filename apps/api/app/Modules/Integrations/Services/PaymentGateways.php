<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Integrations\Contracts\PaymentLinks;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Modules\Integrations\Services\Gateways\Gateway;
use App\Modules\Integrations\Services\Gateways\IKhokha;
use App\Modules\Integrations\Services\Gateways\Netcash;
use App\Modules\Integrations\Services\Gateways\Ozow;
use App\Modules\Integrations\Services\Gateways\PayFast;
use App\Modules\Integrations\Services\Gateways\PayPal;
use App\Modules\Integrations\Services\Gateways\Paystack;
use App\Modules\Integrations\Services\Gateways\Peach;
use App\Modules\Integrations\Services\Gateways\Stripe;
use App\Modules\Integrations\Services\Gateways\Yoco;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Container\Container;

/**
 * {@see PaymentLinks} for every provider a company can connect (Sprint 22D; all nine
 * since Sprint 56B, ADR-0159). Each provider is a {@see Gateway}. Keys never leave the
 * server; a payment counts only when the provider confirms it (signed notification,
 * or read back from the provider) and the amount matches ours.
 */
final readonly class PaymentGateways implements PaymentLinks
{
    /** provider => gateway, in the order pay buttons appear. */
    public const GATEWAYS = [
        'paystack' => Paystack::class,
        'payfast' => PayFast::class,
        'yoco' => Yoco::class,
        'ozow' => Ozow::class,
        'peach' => Peach::class,
        'ikhokha' => IKhokha::class,
        'netcash' => Netcash::class,
        'stripe' => Stripe::class,
        'paypal' => PayPal::class,
    ];

    public const SUPPORTED = ['paystack', 'payfast', 'yoco', 'ozow', 'peach', 'ikhokha', 'netcash', 'stripe', 'paypal'];

    public function __construct(private IntegrationConnections $connections, private Container $container) {}

    public function available(?string $companyId, ?string $currency = null): array
    {
        return array_values(array_filter(self::SUPPORTED, function (string $p) use ($companyId, $currency): bool {
            if ($this->connections->for($companyId, $p) === null) {
                return false;
            }
            $takes = $this->gateway($p)->currencies();

            return $currency === null || $takes === null || in_array(strtoupper($currency), $takes, true);
        }));
    }

    public function start(?string $companyId, string $provider, PaymentRequest $request): PaymentStart
    {
        return $this->gateway($provider)->start($this->connection($companyId, $provider), $request);
    }

    public function verify(?string $companyId, string $provider, string $reference, ?string $providerReference = null): PaymentResult
    {
        return $this->gateway($provider)->verify($this->connection($companyId, $provider), $reference, $providerReference);
    }

    public function lookup(string $provider, array $fields, string $rawBody): array
    {
        return in_array($provider, self::SUPPORTED, true) ? $this->gateway($provider)->lookup($fields, $rawBody) : [];
    }

    public function notification(?string $companyId, string $provider, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $c = in_array($provider, self::SUPPORTED, true) ? $this->connections->for($companyId, $provider) : null;

        return $c === null ? null : $this->gateway($provider)->notification($c, $fields, $rawBody, $headers);
    }

    private function gateway(string $provider): Gateway
    {
        $class = self::GATEWAYS[$provider] ?? throw new ProblemException(422, 'not-connected', 'Not connected', 'That way of paying isn’t connected. Choose another, or pay by EFT.');
        $gateway = $this->container->make($class);

        return $gateway instanceof Gateway ? $gateway : throw new \LogicException('Not a payment gateway.');
    }

    /** @return array{id: string, provider: string, mode: string, credentials: array<string, string>, settings: array<string, mixed>} */
    private function connection(?string $companyId, string $provider): array
    {
        $c = in_array($provider, self::SUPPORTED, true) ? $this->connections->for($companyId, $provider) : null;

        return $c ?? throw new ProblemException(422, 'not-connected', 'Not connected', 'That way of paying isn’t connected. Choose another, or pay by EFT.');
    }
}
