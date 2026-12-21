/**
 * Typed client for the Unified Work Hub API.
 *
 * Types in `schema.d.ts` are generated from `openapi.json`, which the Laravel API
 * exports. CI fails if the generated types are out of date (`check:fresh`).
 */
import createFetchClient, { type Middleware } from 'openapi-fetch';
import type { paths } from './schema';

export type { paths, components } from './schema';

export interface ApiClientOptions {
  /** Base URL including `/api/v1`, e.g. `https://ekasi.co.za/api/v1`. */
  baseUrl: string;
  /** Returns the current bearer token (mobile) or undefined (web uses cookies). */
  getToken?: () => string | undefined | Promise<string | undefined>;
  /** Active company for the request; sent as `X-Company-Id`. */
  getCompanyId?: () => string | undefined;
  fetch?: typeof fetch;
}

/** Creates a typed API client with auth, company context and JSON defaults. */
export function createApiClient(options: ApiClientOptions) {
  const client = createFetchClient<paths>({
    baseUrl: options.baseUrl,
    credentials: 'include',
    headers: { Accept: 'application/json' },
    ...(options.fetch ? { fetch: options.fetch } : {}),
  });

  const context: Middleware = {
    async onRequest({ request }) {
      const token = await options.getToken?.();
      if (token) request.headers.set('Authorization', `Bearer ${token}`);
      const companyId = options.getCompanyId?.();
      if (companyId) request.headers.set('X-Company-Id', companyId);
      return request;
    },
  };
  client.use(context);
  return client;
}

export type ApiClient = ReturnType<typeof createApiClient>;
