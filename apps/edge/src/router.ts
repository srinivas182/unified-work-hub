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

function cellOrigin(env: Env, cell: string): string | undefined {
  const cells = JSON.parse(env.CELLS) as Record<string, string>;
  return cells[cell];
}

/** Copies the request to a new origin, removing any X-UWH-* headers the client sent. */
function forward(
  request: Request,
  origin: string,
  host: string,
  extra: Record<string, string> = {},
): Request {
  const url = new URL(request.url);
  const target = new URL(url.pathname + url.search, origin);
  const headers = new Headers(request.headers);
  // Collect first: deleting while iterating a Headers object skips entries.
  const names = Array.from(headers.keys());
  for (const name of names) {
    if (name.toLowerCase().startsWith('x-uwh-')) headers.delete(name);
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

  if (!isApiPath(path)) {
    return fetch(forward(request, env.WEB_ORIGIN, host));
  }

  // HQ and the partner portal live on the control plane (ADR-0021, ADR-0131).
  if (host === `hq.${env.PLATFORM_DOMAIN}` || host === `partners.${env.PLATFORM_DOMAIN}`) {
    return fetch(forward(request, env.CONTROL_PLANE_ORIGIN, host));
  }

  if (host === `app.${env.PLATFORM_DOMAIN}`) {
    if (path.startsWith('/api/v1/workspaces/')) {
      return fetch(forward(request, env.CONTROL_PLANE_ORIGIN, host));
    }
    const origin = cellOrigin(env, env.DEFAULT_CELL);
    if (origin === undefined)
      return problem(503, 'Temporarily unavailable', 'Please try again shortly.');
    return fetch(forward(request, origin, host));
  }

  const route = await env.ROUTES.get<Route>(host, 'json');
  if (route === null) {
    return problem(404, 'Unknown workspace', 'There is no workspace at this address.');
  }

  const origin = cellOrigin(env, route.cell);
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

  return fetch(forward(request, origin, host, { 'X-UWH-Tenant': header }));
}
