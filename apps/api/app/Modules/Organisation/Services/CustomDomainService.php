<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Data\HostnameState;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Support\Http\ControlPlaneClient;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;

/**
 * A company's own domain (ADR-0018). The control plane creates a Cloudflare
 * custom hostname and returns the DNS records to show; the domain routes only
 * once Cloudflare reports it active.
 */
final readonly class CustomDomainService
{
    public function __construct(
        private TenantContextManager $tenancy,
        private ControlPlaneClient $controlPlane,
        private TenantResolver $resolver,
        private AuditTrail $audit,
    ) {}

    public function add(Company $company, string $host): Domain
    {
        $host = self::normalise($host);
        $platform = (string) config('uwh.platform_domain');

        if ($host === null) {
            throw self::invalid('Enter a domain like work.yourcompany.co.za, without http:// or slashes.');
        }
        if ($host === $platform || str_ends_with($host, '.'.$platform)) {
            throw self::invalid('That’s one of our own addresses. Enter a domain your company owns.');
        }
        if (Domain::query()->where('host', $host)->exists()) {
            throw self::invalid('That domain is already in use.');
        }

        $state = $this->call(fn () => $this->controlPlane->post('custom-hostnames', ['host' => $host, 'group_id' => $this->groupId()]));

        return DB::transaction(fn (): Domain => tap(Domain::create([
            'group_id' => $this->groupId(),
            'company_id' => $company->id,
            'host' => $host,
            'kind' => Domain::KIND_CUSTOM,
            'is_primary' => false,
            'status' => $state->status,
            'provider_id' => $state->providerId,
            'dns_records' => $state->dnsRecords,
            'failure_reason' => $state->failureReason,
            'last_checked_at' => now(),
            'verified_at' => $state->status === Domain::STATUS_ACTIVE ? now() : null,
        ]), fn (Domain $d) => $this->audit->record('organisation.domain.added', 'domain', $d->id, $company->id, ['after' => ['host' => $host]])));
    }

    /** Asks again whether the DNS records are in place and HTTPS is ready. */
    public function refresh(Domain $domain): Domain
    {
        if ($domain->kind !== Domain::KIND_CUSTOM) {
            return $domain;
        }

        $state = $this->call(fn () => $this->controlPlane->get('custom-hostnames/'.rawurlencode($domain->host)));
        $becameActive = $domain->status !== Domain::STATUS_ACTIVE && $state->status === Domain::STATUS_ACTIVE;

        DB::transaction(function () use ($domain, $state, $becameActive): void {
            $domain->forceFill([
                'status' => $state->status,
                'dns_records' => $state->dnsRecords !== [] ? $state->dnsRecords : $domain->dns_records,
                'failure_reason' => $state->failureReason,
                'last_checked_at' => now(),
                'verified_at' => $state->status === Domain::STATUS_ACTIVE ? ($domain->verified_at ?? now()) : null,
            ])->save();

            if ($becameActive) {
                // Make it the company's main address and tell the directory, so the edge routes it.
                Domain::query()->where('group_id', $domain->group_id)->where('company_id', $domain->company_id)
                    ->whereKeyNot($domain->id)->update(['is_primary' => false]);
                $domain->forceFill(['is_primary' => true])->save();
                $this->audit->record('organisation.domain.activated', 'domain', $domain->id, $domain->company_id, ['after' => ['host' => $domain->host]]);
                SyncGroupToDirectory::dispatch($domain->group_id)->afterCommit();
            }
        });

        $this->resolver->forget($domain->host);

        return $domain;
    }

    public function remove(Domain $domain): void
    {
        if ($domain->kind !== Domain::KIND_CUSTOM) {
            throw new ProblemException(409, 'platform-address', 'Can’t remove this address', 'Every company keeps its free address.');
        }

        $this->controlPlane->delete('custom-hostnames/'.rawurlencode($domain->host));

        DB::transaction(function () use ($domain): void {
            if ($domain->is_primary) {
                Domain::query()->where('group_id', $domain->group_id)->where('company_id', $domain->company_id)
                    ->where('kind', Domain::KIND_PLATFORM)->update(['is_primary' => true]);
            }
            $domain->delete();
            $this->audit->record('organisation.domain.removed', 'domain', $domain->id, $domain->company_id, ['before' => ['host' => $domain->host]]);
            SyncGroupToDirectory::dispatch($domain->group_id)->afterCommit();
        });

        $this->resolver->forget($domain->host);
    }

    public static function normalise(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = (string) preg_replace('#^https?://#', '', $host);
        $host = rtrim($host, '/.');

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        return preg_match('/^(?:'.$label.'\.)+[a-z]{2,63}$/', $host) === 1 && strlen($host) <= 253 ? $host : null;
    }

    /** @param callable(): Response $request */
    private function call(callable $request): HostnameState
    {
        try {
            $data = $request()->json();
        } catch (RequestException $e) {
            if ($e->response->status() === 409) {
                throw self::invalid('That domain is already in use.');
            }
            report($e);

            throw new ProblemException(503, 'unavailable', 'Temporarily unavailable', 'We couldn’t reach our domain service. Please try again in a minute.');
        }

        return HostnameState::fromArray(is_array($data) ? $data : []);
    }

    private function groupId(): string
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');

        return $context->groupId;
    }

    private static function invalid(string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => ['host' => [$message]]]);
    }
}
