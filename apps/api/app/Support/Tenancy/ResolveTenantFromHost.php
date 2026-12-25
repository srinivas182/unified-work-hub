<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Establishes the group for a request from its web address (route middleware
 * `tenant`). In production the signed edge header must also be present and
 * agree with the lookup, so traffic that bypasses Cloudflare is rejected.
 */
final readonly class ResolveTenantFromHost
{
    public function __construct(
        private TenantResolver $resolver,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $target = $this->resolver->resolve($host);

        if ($target === null) {
            throw new NotFoundHttpException('Unknown workspace address.');
        }
        $groupId = $target->groupId;

        if ((bool) config('uwh.edge.require_signature')) {
            $this->assertSignedByEdge($request, $groupId, $host);
        }

        // A suspended workspace (HQ, ADR-0021) answers only its public branding,
        // so the sign-in page can explain; everything else is refused.
        if ($target->suspended && ! $request->routeIs('api.v1.workspace.show')) {
            throw new ProblemException(423, 'workspace-suspended', 'This workspace is paused',
                'Access to this workspace is paused. The workspace owner can contact support to restore it.');
        }

        // Moving to another cell (Sprint 47A-2, ADR-0134): read-only while it's copied; once it has
        // moved, a request that still reached this cell is told to try again (the edge now routes it there).
        if ($target->move === 'moved') {
            throw new ProblemException(503, 'workspace-moved', 'Your workspace has just moved',
                'Your workspace now runs in its new home. Please reload the page.', ['retry_after' => 5], ['Retry-After' => '5']);
        }
        if ($target->move === 'moving' && ! in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true) && ! self::allowedWhileReadOnly($request)) {
            throw new ProblemException(503, 'workspace-moving', 'Your workspace is moving',
                'We’re moving your workspace to its new home. You can look at everything, but changes are paused until it finishes. Please try again shortly.',
                ['retry_after' => 60], ['Retry-After' => '60']);
        }

        // A quarantined workspace (HQ, Sprint 31C) is read-only: people can sign in, look and
        // download, and messages keep arriving, but nothing can be changed or sent.
        if ($target->readOnly && ! in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true) && ! self::allowedWhileReadOnly($request)) {
            throw new ProblemException(423, 'workspace-read-only', 'This workspace is read-only for now',
                'Our team is checking something on this workspace, so nothing can be changed or sent for the moment. You can still see and download your work. The owner has an email with the details.');
        }

        $this->tenancy->set(new TenantContext($groupId));
        $request->attributes->set('uwh.workspace_suspended', $target->suspended);
        $request->attributes->set('uwh.workspace_read_only', $target->readOnly);
        $request->attributes->set('uwh.group_id', $groupId);
        // Set when the address is a company's own; null for the group's address.
        $request->attributes->set('uwh.company_id', $target->companyId);

        return $next($request);
    }

    /** Signing in and out, live updates, and incoming webhooks still work while read-only. */
    private static function allowedWhileReadOnly(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        foreach (['api/v1/auth/', 'api/v1/broadcasting/auth', 'api/v1/whatsapp/webhook', 'api/v1/billing/webhooks/', 'sanctum/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function assertSignedByEdge(Request $request, string $groupId, string $host): void
    {
        $key = (string) config('uwh.edge.key');
        $header = (string) $request->header((string) config('uwh.edge.header'), '');
        $edge = $key !== '' && $header !== ''
            ? EdgeTenantHeader::verify($header, $key, time(), (int) config('uwh.edge.max_age_seconds'))
            : null;

        // Same response as an unknown address: reveal nothing to direct callers.
        if ($edge === null || $edge->groupId !== $groupId || $edge->host !== $host || $edge->cell !== config('uwh.cell')) {
            throw new NotFoundHttpException('Unknown workspace address.');
        }
    }
}
