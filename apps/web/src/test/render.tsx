import type { ReactElement } from 'react';
import { render } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createMemoryRouter, RouterProvider, type RouteObject } from 'react-router';
import { vi } from 'vitest';
import { createQueryClient } from '../lib/queryClient';
import { RouteRoot } from '../components/PageErrorBoundary';
import { ConfirmHost } from '../components/ConfirmHost';

export type Handler = (request: Request) => Response | Promise<Response>;

export function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': status >= 400 ? 'application/problem+json' : 'application/json' },
  });
}

/**
 * Replaces fetch with handlers keyed by "METHOD /path". Records requests.
 * The CSRF cookie endpoint is answered automatically.
 */
export function mockApi(handlers: Record<string, Handler>): Request[] {
  const seen: Request[] = [];
  document.cookie = 'XSRF-TOKEN=test-token';
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const request =
        typeof input === 'object' && 'url' in input
          ? (input as Request)
          : new Request(new URL(String(input), 'http://localhost:3000'), init);
      seen.push(request);
      const path = new URL(request.url).pathname.replace(/^\/api\/v1/, '');
      if (path === '/sanctum/csrf-cookie') return new Response(null, { status: 204 });
      const handler = handlers[`${request.method} ${path}`];
      if (!handler) throw new Error(`Unexpected request ${request.method} ${path}`);
      return handler(request);
    }),
  );
  return seen;
}

/** Renders routes in memory with a fresh query client. */
export function renderRoutes(routes: RouteObject[], path: string) {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const view = render(
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );
  return { ...view, router };
}

export function at(path: string, element: ReactElement): RouteObject {
  return { path, element };
}

/**
 * Like renderRoutes, but with the app's own query client (failed first loads go to the page
 * boundary with Try again) and the app's "are you sure?" dialog mounted, as in main.tsx.
 */
export function renderApp(routes: RouteObject[], path: string) {
  const router = createMemoryRouter([{ element: <RouteRoot />, children: routes }], {
    initialEntries: [path],
  });
  const client = createQueryClient({ retry: false });
  const view = render(
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
      <ConfirmHost />
    </QueryClientProvider>,
  );
  return { ...view, router, client };
}
