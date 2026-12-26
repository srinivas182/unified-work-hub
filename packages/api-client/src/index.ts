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
  /**
   * Web only: send Laravel's CSRF token (`XSRF-TOKEN` cookie) as `X-XSRF-TOKEN`
   * on changing requests, fetching the cookie first if needed (ADR-0014).
   */
  csrf?: { cookieUrl: string; readCookie?: () => string };
  fetch?: typeof fetch;
  /**
   * Sprint 54A-2: called when a risky action needs "confirm it's you". Resolve
   * true once the person has confirmed, and the request is sent again once;
   * false (cancelled) returns the original answer.
   */
  onConfirmItIsYou?: () => Promise<boolean>;
}

/** RFC 9457 problem details, as every API error is returned. */
export interface ApiProblem {
  type: string;
  title: string;
  status: number;
  detail?: string;
  errors?: Record<string, string[]>;
  retry_after?: number;
  /** Sprint 54A: the human check's site key, with `human-check`. */
  site_key?: string;
  /** Sprint 54A-2: how long a confirmation lasts, with `confirm-it-is-you`. */
  minutes?: number;
}

/** True for the answer that asks the person to confirm it's them first. */
export async function needsConfirmation(response: Response): Promise<boolean> {
  if (response.status !== 403) return false;
  const body: unknown = await response
    .clone()
    .json()
    .catch(() => undefined);
  return problemCode(asProblem(body)) === 'confirm-it-is-you';
}

/** Narrows an unknown error body to problem details. */
export function asProblem(error: unknown): ApiProblem | undefined {
  if (typeof error !== 'object' || error === null) return undefined;
  const e = error as Partial<ApiProblem>;
  return typeof e.title === 'string' && typeof e.status === 'number'
    ? (e as ApiProblem)
    : undefined;
}

/** The last path segment of a problem type, e.g. `two-factor-code-wrong`. */
export function problemCode(problem: ApiProblem | undefined): string | undefined {
  return problem?.type.split('/').pop();
}

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);

function readXsrfCookie(): string {
  const match = (globalThis.document?.cookie ?? '').match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match?.[1] ? decodeURIComponent(match[1]) : '';
}

/** Creates a typed API client with auth, company context and JSON defaults. */
export function createApiClient(options: ApiClientOptions) {
  const client = createFetchClient<paths>({
    baseUrl: options.baseUrl,
    credentials: 'include',
    headers: { Accept: 'application/json' },
    // Resolve fetch at call time, so tests and polyfills that replace it later still apply.
    fetch: async (request: Request) => {
      const send = options.fetch ?? globalThis.fetch;
      if (!options.onConfirmItIsYou) return send(request);
      const again = request.clone();
      const response = await send(request);
      if (!(await needsConfirmation(response))) return response;
      return (await options.onConfirmItIsYou()) ? send(again) : response;
    },
  });

  const context: Middleware = {
    async onRequest({ request }) {
      const token = await options.getToken?.();
      if (token) request.headers.set('Authorization', `Bearer ${token}`);
      const companyId = options.getCompanyId?.();
      if (companyId) request.headers.set('X-Company-Id', companyId);
      if (options.csrf && !SAFE_METHODS.has(request.method)) {
        const read = options.csrf.readCookie ?? readXsrfCookie;
        if (!read()) {
          await (options.fetch ?? globalThis.fetch)(options.csrf.cookieUrl, {
            credentials: 'include',
          });
        }
        const token = read();
        if (token) request.headers.set('X-XSRF-TOKEN', token);
      }
      return request;
    },
  };
  client.use(context);
  return client;
}

export type ApiClient = ReturnType<typeof createApiClient>;
