<?php

declare(strict_types=1);

/*
 * Sprint 54A (ADR-0150): every page of the web app carries browser
 * protections, from the edge and (defence in depth) from the cell's Caddy.
 * The two must say the same, and the page must need no inline script.
 */
function repoFile(string $path): string
{
    return (string) file_get_contents(dirname(base_path(), 2).'/'.$path);
}

it('sends the same security policy from the edge and from Caddy, with no framing and no inline scripts', function (): void {
    preg_match('/Content-Security-Policy "([^"]+)"/', repoFile('infra/docker/app/Caddyfile'), $caddy);
    preg_match("/'Content-Security-Policy': \\[(.*?)\\]\\.join\\('; '\\)/s", repoFile('apps/edge/src/client-header.ts'), $edge);
    preg_match_all('/^\s*(?:"(.*)"|\'(.*)\'),?$/m', $edge[1] ?? '', $parts, PREG_SET_ORDER);
    $edgePolicy = implode('; ', array_map(fn (array $m): string => ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''), $parts));

    expect($caddy[1] ?? null)->toBe($edgePolicy)
        ->and($edgePolicy)->toContain("frame-ancestors 'none'")->toContain("object-src 'none'")
        ->and($edgePolicy)->not->toContain('unsafe-eval')
        ->and(preg_match("/script-src[^;]*'unsafe-inline'/", $edgePolicy))->toBe(0);
    // The page itself: every script comes from a file.
    expect(preg_match('/<script(?![^>]*\bsrc=)[^>]*>/', repoFile('apps/web/index.html')))->toBe(0);
    foreach (['X-Frame-Options "DENY"', 'Strict-Transport-Security', 'Referrer-Policy', 'Permissions-Policy'] as $h) {
        expect(repoFile('infra/docker/app/Caddyfile'))->toContain($h);
    }
});

it('lets the load balancer take only Cloudflare’s addresses', function (): void {
    $rules = repoFile('infra/kubernetes/overlays/cell-template/kustomization.yaml');
    expect($rules)->toContain('do-loadbalancer-allow-rules')->toContain('cidr:173.245.48.0/20')->toContain('cidr:2606:4700::/32');
});
