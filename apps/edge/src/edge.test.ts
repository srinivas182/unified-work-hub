import { afterEach, describe, expect, it, vi } from 'vitest';
import { handle, type Env } from './router';
import { signTenantHeader } from './tenant-header';

// Shared with apps/api (docs/architecture/edge-header.md).
const VECTOR =
  'v1.eyJnIjoiMDE5MGY1YTgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAxIiwiaCI6ImVrYXNpLnV3aC5leGFtcGxlIiwiYyI6InphLTEiLCJleHAiOjE4OTM0NTYwMDB9.82EbaTJ0OnzNxrbQYEfXJo0lAZTyBWMZlx0UciLuGZw';

function env(routes: Record<string, unknown> = {}): Env {
  return {
    PLATFORM_DOMAIN: 'uwh.example',
    EDGE_KEY: 'uwh-test-vector-key-0123456789abcdef',
    ROUTES: {
      get: async (key: string) => (routes[key] as never) ?? null,
    } as unknown as KVNamespace,
    CELLS: JSON.stringify({ 'za-1': 'https://za-1.cells.example' }),
    DEFAULT_CELL: 'za-1',
    CONTROL_PLANE_ORIGIN: 'https://control.example',
    WEB_ORIGIN: 'https://web.example',
  };
}

function captureFetch(): Request[] {
  const seen: Request[] = [];
  vi.stubGlobal(
    'fetch',
    vi.fn(async (request: Request) => {
      seen.push(request);
      return new Response('ok');
    }),
  );
  return seen;
}

afterEach(() => vi.unstubAllGlobals());

describe('tenant header', () => {
  it('matches the shared test vector', async () => {
    await expect(
      signTenantHeader(
        {
          group: '0190f5a8-0000-7000-8000-000000000001',
          host: 'Ekasi.UWH.example',
          cell: 'za-1',
          expiresAt: 1893456000,
        },
        'uwh-test-vector-key-0123456789abcdef',
      ),
    ).resolves.toBe(VECTOR);
  });
});

describe('routing', () => {
  const group = '0190f5a8-0000-7000-8000-000000000001';

  it('forwards workspace API calls to the right cell with a signed header', async () => {
    const seen = captureFetch();
    await handle(
      new Request('https://ekasi.uwh.example/api/v1/me?x=1'),
      env({ 'ekasi.uwh.example': { cell: 'za-1', group } }),
      () => 1893456000_000 - 300_000,
    );

    expect(seen[0]?.url).toBe('https://za-1.cells.example/api/v1/me?x=1');
    expect(seen[0]?.headers.get('X-Forwarded-Host')).toBe('ekasi.uwh.example');
    expect(seen[0]?.headers.get('X-UWH-Tenant')).toBe(VECTOR);
  });

  it('sends live-update sockets (/app/*) to the workspace cell, not the web app', async () => {
    const seen = captureFetch();
    await handle(
      new Request('https://ekasi.uwh.example/app/test-key?protocol=7', {
        headers: { Upgrade: 'websocket' },
      }),
      env({ 'ekasi.uwh.example': { cell: 'za-1', group } }),
    );
    expect(seen[0]?.url).toBe('https://za-1.cells.example/app/test-key?protocol=7');

    await handle(
      new Request('https://ekasi.uwh.example/approvals'),
      env({ 'ekasi.uwh.example': { cell: 'za-1', group } }),
    );
    expect(seen[1]?.url).toBe('https://web.example/approvals');
  });

  it('removes tenant headers sent by the client', async () => {
    const seen = captureFetch();
    await handle(
      new Request('https://ekasi.uwh.example/api/v1/me', {
        headers: { 'X-UWH-Tenant': 'forged', 'X-UWH-Key-Id': 'za-1' },
      }),
      env({ 'ekasi.uwh.example': { cell: 'za-1', group } }),
    );

    expect(seen[0]?.headers.get('X-UWH-Tenant')).not.toBe('forged');
    expect(seen[0]?.headers.has('X-UWH-Key-Id')).toBe(false);
  });

  it('answers 404 for unknown addresses without calling any cell', async () => {
    const seen = captureFetch();
    const response = await handle(new Request('https://nobody.uwh.example/api/v1/me'), env());

    expect(response.status).toBe(404);
    expect(seen).toHaveLength(0);
  });

  it('never exposes the internal API', async () => {
    const seen = captureFetch();
    const response = await handle(
      new Request('https://ekasi.uwh.example/internal/v1/directory/groups/x', { method: 'PUT' }),
      env({ 'ekasi.uwh.example': { cell: 'za-1', group } }),
    );

    expect(response.status).toBe(404);
    expect(seen).toHaveLength(0);
  });

  it('sends sign-up to the default cell and the workspace finder to the control plane', async () => {
    const seen = captureFetch();
    await handle(new Request('https://app.uwh.example/api/v1/sign-up', { method: 'POST' }), env());
    await handle(
      new Request('https://app.uwh.example/api/v1/workspaces/find', { method: 'POST' }),
      env(),
    );

    expect(seen[0]?.url).toBe('https://za-1.cells.example/api/v1/sign-up');
    expect(seen[0]?.headers.has('X-UWH-Tenant')).toBe(false);
    expect(seen[1]?.url).toBe('https://control.example/api/v1/workspaces/find');
  });

  it('reaches a cell made on demand through the origin the control plane published', async () => {
    const seen = captureFetch();
    const routes = {
      'mzansi.uwh.example': { cell: 'za-e1', group: 'g-1' },
      'cell:za-e1': { cell: 'za-e1', group: 'g-1', origin: 'https://za-e1.cells.example' },
      'nowhere.uwh.example': { cell: 'za-e9', group: 'g-9' },
      'cell:za-e9': { cell: 'za-e9', group: 'g-9', origin: 'http://insecure.example' },
    };
    await handle(new Request('https://mzansi.uwh.example/api/v1/me'), env(routes));
    const refused = await handle(new Request('https://nowhere.uwh.example/api/v1/me'), env(routes));
    await handle(
      new Request('https://app.uwh.example/api/v1/provisioning/cells/za-e1/steps', {
        method: 'POST',
      }),
      env(),
    );

    expect(seen[0]?.url).toBe('https://za-e1.cells.example/api/v1/me');
    expect(refused.status).toBe(503);
    expect(seen[1]?.url).toBe('https://control.example/api/v1/provisioning/cells/za-e1/steps');
  });

  it('sends sign-ups to the cell the control plane chose, falling back to the default cell', async () => {
    const seen = captureFetch();
    const routes = {
      'signup:cell': { cell: 'za-2', group: '', origin: 'https://za-2.cells.example' },
      'cell:za-2': { cell: 'za-2', group: '', origin: 'https://za-2.cells.example' },
    };
    await handle(
      new Request('https://app.uwh.example/api/v1/sign-up', { method: 'POST' }),
      env(routes),
    );
    await handle(new Request('https://app.uwh.example/api/v1/sign-up', { method: 'POST' }), env());

    expect(seen[0]?.url).toBe('https://za-2.cells.example/api/v1/sign-up');
    expect(seen[1]?.url).toBe('https://za-1.cells.example/api/v1/sign-up');
  });

  it('sends the website pages on the shared address to the control plane, server-rendered (Sprint 55C)', async () => {
    const seen = captureFetch();
    for (const path of [
      '/solutions/job-card-app',
      '/blog',
      '/blog/whatsapp-for-business',
      '/sitemap.xml',
      '/robots.txt',
      '/llms.txt',
    ]) {
      await handle(new Request(`https://app.uwh.example${path}`), env());
    }
    expect(seen.map((r) => r.url)).toEqual([
      'https://control.example/api/v1/site/html/solutions/job-card-app',
      'https://control.example/api/v1/site/html/blog',
      'https://control.example/api/v1/site/html/blog/whatsapp-for-business',
      'https://control.example/api/v1/site/sitemap.xml',
      'https://control.example/api/v1/site/robots.txt',
      'https://control.example/api/v1/site/llms.txt',
    ]);
  });

  it('keeps workspaces out of search engines', async () => {
    const seen = captureFetch();
    const robots = await handle(new Request('https://acme.uwh.example/robots.txt'), env());
    expect(await robots.text()).toContain('Disallow: /');
    const page = await handle(new Request('https://acme.uwh.example/inbox'), env());
    expect(page.headers.get('X-Robots-Tag')).toBe('noindex');
    const shared = await handle(new Request('https://app.uwh.example/'), env());
    expect(shared.headers.get('X-Robots-Tag')).toBeNull();
    expect(seen.map((r) => r.url)).toEqual(['https://web.example/inbox', 'https://web.example/']);
  });

  it('answers security.txt on any address, pointing at the bug bounty page', async () => {
    const seen = captureFetch();
    const response = await handle(
      new Request('https://acme.uwh.example/.well-known/security.txt'),
      env(),
      () => Date.parse('2027-03-08T00:00:00Z'),
    );
    const text = await response.text();

    expect(seen).toHaveLength(0);
    expect(response.headers.get('Content-Type')).toContain('text/plain');
    expect(text).toContain('Contact: https://app.uwh.example/security');
    expect(text).toContain('Expires: 2027-09-04T00:00:00.000Z');
    expect(text).toContain('Policy: https://app.uwh.example/security#rules'); // Sprint 54D
  });

  it('sends security reports and the hall of thanks to the control plane', async () => {
    const seen = captureFetch();
    await handle(
      new Request('https://app.uwh.example/api/v1/security/reports', { method: 'POST' }),
      env(),
    );
    await handle(new Request('https://app.uwh.example/api/v1/security/thanks'), env());

    expect(seen[0]?.url).toBe('https://control.example/api/v1/security/reports');
    expect(seen[0]?.headers.has('X-UWH-Tenant')).toBe(false);
    expect(seen[1]?.url).toBe('https://control.example/api/v1/security/thanks');
  });

  it('sends HQ and partner portal API calls to the control plane, without a tenant header', async () => {
    const seen = captureFetch();
    await handle(new Request('https://partners.uwh.example/api/v1/partners/me'), env());
    await handle(new Request('https://hq.uwh.example/api/v1/hq/me'), env());

    expect(seen[0]?.url).toBe('https://control.example/api/v1/partners/me');
    expect(seen[0]?.headers.has('X-UWH-Tenant')).toBe(false);
    expect(seen[1]?.url).toBe('https://control.example/api/v1/hq/me');
  });

  it('serves the web app for every other path', async () => {
    const seen = captureFetch();
    await handle(new Request('https://ekasi.uwh.example/settings/devices'), env());

    expect(seen[0]?.url).toBe('https://web.example/settings/devices');
  });
});

// Shared with apps/api tests/Feature/Security/EdgeClientAddressTest.php (Sprint 54A).
const CLIENT_VECTOR =
  'v1.eyJpcCI6IjE5Ni4yNS4xLjIwMCIsImV4cCI6MTg5MzQ1NjAwMH0.d3rdNPfy_2FpAGWqj2dyQkjuLW41S3cBQbAOqS-RNUg';

describe('the visitor’s address (54A)', () => {
  it('matches the shared test vector', async () => {
    const { signClientHeader } = await import('./client-header');
    await expect(signClientHeader('196.25.1.200', 1893456000, env().EDGE_KEY)).resolves.toBe(
      CLIENT_VECTOR,
    );
  });

  it('signs Cloudflare’s address and drops any address the visitor claimed', async () => {
    const seen = captureFetch();
    await handle(
      new Request('https://ekasi.uwh.example/api/v1/me', {
        headers: {
          'CF-Connecting-IP': '196.25.1.200',
          'X-Forwarded-For': '10.0.0.1',
          'X-Real-IP': '1.2.3.4',
          'X-UWH-Client': 'forged',
        },
      }),
      env({ 'ekasi.uwh.example': { group: '0190f5a8-0000-7000-8000-000000000001', cell: 'za-1' } }),
    );
    const sent = seen[0]!;
    expect(sent.headers.get('X-Forwarded-For')).toBeNull();
    expect(sent.headers.get('X-Real-IP')).toBeNull();
    const header = sent.headers.get('X-UWH-Client') ?? '';
    expect(header).toMatch(/^v1\.[\w-]+\.[\w-]+$/);
    expect(
      JSON.parse(atob(header.split('.')[1]!.replaceAll('-', '+').replaceAll('_', '/'))),
    ).toMatchObject({ ip: '196.25.1.200' });
  });

  it('gives every web page the browser protections', async () => {
    captureFetch();
    const r = await handle(new Request('https://ekasi.uwh.example/jobs'), env());
    expect(r.headers.get('Content-Security-Policy')).toContain("frame-ancestors 'none'");
    expect(r.headers.get('Content-Security-Policy')).toContain(
      "script-src 'self' https://challenges.cloudflare.com",
    );
    expect(r.headers.get('X-Frame-Options')).toBe('DENY');
    expect(r.headers.get('Strict-Transport-Security')).toContain('preload');
  });
});
