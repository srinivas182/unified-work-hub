<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks an optional module's routes for a company that has switched it off
 * (Sprint 26C, ADR-0065). Added to every route of a module that isn't core,
 * after the route's own middleware, so the workspace is already known.
 *
 * The company comes from the `{company}` route value or `company_id`. With
 * neither, the module is blocked only when it is off in every company the
 * person can see.
 */
final readonly class EnsureModuleOn
{
    public function __construct(private ModuleSwitches $switches, private TenantContextManager $tenancy, private ModuleRegistry $modules) {}

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        $context = $this->tenancy->current();
        if ($context === null) {
            return $next($request);
        }
        $company = $request->route('company');
        $company = is_string($company) ? $company : $request->input('company_id');
        // Only a real company id is looked up; anything else is left to the request's own checks (422, not a 500).
        if (is_string($company) && Str::isUuid($company)) {
            // A visitor without an account (a client on a booking or help page) sees the group, not its companies:
            // read the named company's switch as that company, still inside this group.
            $off = $context->companyIds === [] && $context->userId === null
                ? ! $this->tenancy->run(new TenantContext($context->groupId, [$company]), fn (): bool => $this->switches->isOn($moduleKey, $company))
                : ! $this->switches->isOn($moduleKey, $company);
        } else {
            $companies = $context->companyIds;
            $off = $companies !== [] && count(array_filter($this->switches->offFor($companies), fn (array $keys): bool => in_array($moduleKey, $keys, true))) === count($companies);
        }
        if ($off) {
            $name = $this->modules->get($moduleKey)->name ?? $moduleKey;
            throw new ProblemException(403, 'module-off', "{$name} is switched off", "An owner can switch {$name} on in Settings → Modules.");
        }

        return $next($request);
    }
}
