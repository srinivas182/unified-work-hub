import { ADDRESS_HEADERS, PAGE_HEADERS, signClientHeader } from './client-header';
import { signTenantHeader } from './tenant-header';

export interface Env {
  /** e.g. `unifiedworkhub.app`. Workspaces live at `{slug}.{PLATFORM_DOMAIN}`; shared pages at `app.{PLATFORM_DOMAIN}`. */
  PLATFORM_DOMAIN: string;
  /** Secret shared with the cells (UWH_EDGE_KEY). */
  EDGE_KEY: string;
  /** Web address -> {"cell", "group"}, published by the control plane. */
  ROUTES: KVNamespace;
  /** JSON object: cell id -> origin URL, e.g. {"za-1":"https://za-1.cells.example"}. */
  CELLS: string;
  /** Cell that serves sign-up on the shared address. */
  DEFAULT_CELL: string;
  CONTROL_PLANE_ORIGIN: string;
  /** Static web app (served for every path that isn't the API). */
  WEB_ORIGIN: string;
}

export interface Route {
  cell: string;
  group: string;
}

const HEADER_LIFETIME_SECONDS = 300;

/** Paths handled by the cell rather than the static web app: the API, CSRF cookies and live updates (Reverb, /app/*). */
/** Website paths on the shared address and where the control plane serves them (Sprint 55C). */
export function sitePath(path: string): string | null {
  if (path === '/sitemap.xml') return '/api/v1/site/sitemap.xml';
  if (path === '/robots.txt') return '/api/v1/site/robots.txt';
  if (path === '/llms.txt') return '/api/v1/site/llms.txt';
  if (path === '/blog' || path === '/blog/') return '/api/v1/site/html/blog';
  const m = /^\/(solutions|blog)\/([a-z0-9-]{1,80})\/?$/.exec(path);
  return m ? `/api/v1/site/html/${m[1]}/${m[2]}` : null;
}

function isApiPath(path: string): boolean {
  return (
    path.startsWith('/api/') ||
    path.startsWith('/sanctum/') ||
    path.startsWith('/app/') ||
    path.startsWith('/apps/')
  );
}

function problem(status: number, title: string, detail: string): Response {
  return new Response(JSON.stringify({ type: 'about:blank', title, status, detail }), {
    status,
    headers: { 'Content-Type': 'application/problem+json' },
  });
}

/**
 * Where a cell is reached: the CELLS setting, or for a cell made on demand
 * (ADR-0133) the "cell:{key}" entry the control plane publishes to KV.
 */
export async function cellOrigin(env: Env, cell: string): Promise<string | undefined> {
  const cells = JSON.parse(env.CELLS) as Record<string, string>;
  if (cells[cell] !== undefined) return cells[cell];
  const published = await env.ROUTES.get<{ origin?: string }>(`cell:${cell}`, 'json');
  return typeof published?.origin === 'string' && published.origin.startsWith('https://')
    ? published.origin
    : undefined;
}

/** How long a signed visitor address is good for: just the trip to the cell. */
const CLIENT_HEADER_LIFETIME_SECONDS = 60;

/**
 * Copies the request to a new origin, removing any X-UWH-* headers and any
 * address headers the client sent, and adding the visitor's real address,
 * signed (Sprint 54A).
 */
async function forward(
  request: Request,
  env: Env,
  origin: string,
  host: string,
  extra: Record<string, string> = {},
  path?: string,
): Promise<Request> {
  const url = new URL(request.url);
  const target = new URL((path ?? url.pathname) + url.search, origin);
  const headers = new Headers(request.headers);
  // Collect first: deleting while iterating a Headers object skips entries.
  const names = Array.from(headers.keys());
  for (const name of names) {
    const lower = name.toLowerCase();
    if (lower.startsWith('x-uwh-') || ADDRESS_HEADERS.includes(lower)) headers.delete(name);
  }
  const visitor = request.headers.get('CF-Connecting-IP');
  if (visitor) {
    headers.set(
      'X-UWH-Client',
      await signClientHeader(
        visitor,
        Math.floor(Date.now() / 1000) + CLIENT_HEADER_LIFETIME_SECONDS,
        env.EDGE_KEY,
      ),
    );
  }
  headers.set('X-Forwarded-Host', host);
  headers.set('X-Forwarded-Proto', 'https');
  for (const [name, value] of Object.entries(extra)) headers.set(name, value);

  return new Request(target, {
    method: request.method,
    headers,
    body: request.body,
    redirect: 'manual',
  });
}

export async function handle(
  request: Request,
  env: Env,
  now: () => number = () => Date.now(),
): Promise<Response> {
  const url = new URL(request.url);
  const host = url.hostname.toLowerCase();
  const path = url.pathname;

  // The internal API is only reachable inside our network, never through the edge.
  if (path.startsWith('/internal/')) {
    return problem(404, 'Not found', 'We could not find what you were looking for.');
  }

  // Where to report security problems, on every address (RFC 9116; ADR-0132).
  if (path === '/.well-known/security.txt' || path === '/security.txt') {
    return securityTxt(env.PLATFORM_DOMAIN, now());
  }

  // The public website pages are server-rendered on the control plane (Sprint 55C, ADR-0155).
  if (host === `app.${env.PLATFORM_DOMAIN}`) {
    const site = sitePath(path);
    if (site !== null) {
      return fetch(await forward(request, env, env.CONTROL_PLANE_ORIGIN, host, {}, site));
    }
  } else if (path === '/robots.txt') {
    // Workspaces are private: only the shared address is for search engines.
    return new Response('User-agent: *\nDisallow: /\n', {
      headers: {
        'Content-Type': 'text/plain; charset=utf-8',
        'Cache-Control': 'public, max-age=86400',
      },
    });
  }

  if (!isApiPath(path)) {
    const page = withPageHeaders(await fetch(await forward(request, env, env.WEB_ORIGIN, host)));
    if (host !== `app.${env.PLATFORM_DOMAIN}`) page.headers.set('X-Robots-Tag', 'noindex');
    return page;
  }

  // HQ and the partner portal live on the control plane (ADR-0021, ADR-0131).
  if (host === `hq.${env.PLATFORM_DOMAIN}` || host === `partners.${env.PLATFORM_DOMAIN}`) {
    return fetch(await forward(request, env, env.CONTROL_PLANE_ORIGIN, host));
  }

  if (host === `app.${env.PLATFORM_DOMAIN}`) {
    // The workspace finder and the security bug bounty live on the control plane (ADR-0132).
    // ...and so do the provisioning pipeline's calls for new cells (ADR-0133).
    if (
      path.startsWith('/api/v1/workspaces/') ||
      path.startsWith('/api/v1/security/') ||
      path.startsWith('/api/v1/provisioning/')
    ) {
      return fetch(await forward(request, env, env.CONTROL_PLANE_ORIGIN, host));
    }
    // New sign-ups go to the open shared cell with most room (ADR-0135), else the default cell.
    const placed = await env.ROUTES.get<{ cell?: string }>('signup:cell', 'json');
    const origin =
      (typeof placed?.cell === 'string' ? await cellOrigin(env, placed.cell) : undefined) ??
      (await cellOrigin(env, env.DEFAULT_CELL));
    if (origin === undefined)
      return problem(503, 'Temporarily unavailable', 'Please try again shortly.');
    return fetch(await forward(request, env, origin, host));
  }

  const route = await env.ROUTES.get<Route>(host, 'json');
  if (route === null) {
    return problem(404, 'Unknown workspace', 'There is no workspace at this address.');
  }

  const origin = await cellOrigin(env, route.cell);
  if (origin === undefined) {
    return problem(503, 'Temporarily unavailable', 'Please try again shortly.');
  }

  const header = await signTenantHeader(
    {
      group: route.group,
      host,
      cell: route.cell,
      expiresAt: Math.floor(now() / 1000) + HEADER_LIFETIME_SECONDS,
    },
    env.EDGE_KEY,
  );

  return fetch(await forward(request, env, origin, host, { 'X-UWH-Tenant': header }));
}

/** The web app's pages get the browser protections (Sprint 54A). */
function withPageHeaders(response: Response): Response {
  const out = new Response(response.body, response);
  for (const [name, value] of Object.entries(PAGE_HEADERS)) out.headers.set(name, value);
  return out;
}

/** RFC 9116 security.txt pointing at the bug bounty page; Expires stays about 6 months ahead. */
export function securityTxt(domain: string, nowMs: number): Response {
  const page = `https://app.${domain}/security`;
  const expires = new Date(nowMs + 180 * 24 * 3600 * 1000).toISOString();
  const body = [
    `Contact: ${page}`,
    `Contact: mailto:security@${domain}`,
    `Expires: ${expires}`,
    `Policy: ${page}#rules`,
    `Acknowledgments: ${page}#hall`,
    'Preferred-Languages: en',
    `Canonical: https://app.${domain}/.well-known/security.txt`,
    '',
  ].join('\n');
  return new Response(body, {
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'public, max-age=86400',
    },
  });
}
