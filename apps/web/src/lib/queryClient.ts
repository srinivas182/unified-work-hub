import { createContext, use } from 'react';
import { QueryClient, type DefaultOptions, type Query } from '@tanstack/react-query';

/**
 * The app's query client (UX batch B). Two defaults stop pages from showing "Loading…" forever
 * when a request fails:
 *
 * - A first load that fails is thrown to the nearest page boundary (PageErrorBoundary), which
 *   shows a plain message and a Try again button. A refresh that fails while the page already has
 *   data keeps showing that data.
 * - "Not signed in" (401) and "not allowed / switched off" (403) are not thrown: many small cards
 *   ask for things a person may not see and quietly hide themselves.
 *
 * - Only queries drawn inside a page area throw (LoadErrorsHere, set by the router root and each
 *   PageErrorBoundary). The menu, bars and badges around a page never throw, so one failed count
 *   can't blank the whole app.
 *
 * A component that shows its own message for a failed request passes `throwOnError: false`.
 */

/** True inside a page area, where a failed first load is shown by the page boundary. */
export const LoadErrorsHere = createContext(false);

/**
 * Reads LoadErrorsHere. React Query asks `throwOnError` only while the component using the query
 * is drawing (useBaseQuery → getHasError), so `use` can read the context there; `use` of a context
 * may be conditional. If that ever changes and it is asked outside drawing, `use` fails and we
 * fall back to not throwing, which is how the app behaved before.
 */
function inPageArea(): boolean {
  try {
    // oxlint-disable-next-line react-hooks/rules-of-hooks -- context read during render, see above
    return use(LoadErrorsHere);
  } catch {
    return false;
  }
}

const failedLoads = new WeakSet<object>();

/** The HTTP status of a failed request, if there was an answer at all. */
export function errorStatus(error: unknown): number | undefined {
  if (error && typeof error === 'object' && 'status' in error) {
    const status = (error as { status?: unknown }).status;
    return typeof status === 'number' && status > 0 ? status : undefined;
  }
  return undefined;
}

/** True when this error came from a failed first load (so Try again should fetch again). */
export function isFailedLoad(error: unknown): boolean {
  return typeof error === 'object' && error !== null && failedLoads.has(error);
}

export function shouldThrow(
  error: Error,
  query: Query<unknown, Error, unknown, readonly unknown[]>,
): boolean {
  if (query.state.data !== undefined) return false;
  if (!inPageArea()) return false;
  const status = errorStatus(error);
  if (status === 401 || status === 403) return false;
  if (typeof error === 'object' && error !== null) failedLoads.add(error);
  return true;
}

/** Retry twice when the server or the network stumbles; never for answers like "not found". */
export function shouldRetry(failureCount: number, error: Error): boolean {
  const status = errorStatus(error);
  if (status !== undefined && status < 500 && status !== 408 && status !== 429) return false;
  return failureCount < 2;
}

/** `overrides` is for tests (e.g. `{ retry: false }`). */
export function createQueryClient(overrides: DefaultOptions['queries'] = {}): QueryClient {
  return new QueryClient({
    defaultOptions: { queries: { retry: shouldRetry, throwOnError: shouldThrow, ...overrides } },
  });
}

/** What went wrong and what to do next, in plain words. */
export function loadProblem(error: unknown, notFound?: string): string {
  const status = errorStatus(error);
  if (status === undefined && (error instanceof Error || error === undefined))
    return 'We couldn’t reach the server. Check your internet connection, then try again.';
  if (status === 404 || (status === 403 && notFound))
    return notFound ?? 'We couldn’t find this. It may have been removed, or the link is old.';
  if (status === 403) {
    const detail = (error as { detail?: unknown }).detail;
    return typeof detail === 'string' && detail.length > 0 && detail.length < 200
      ? detail
      : 'You don’t have access to this. Ask your company owner if you need it.';
  }
  if (status === 429) return 'Lots of requests at once. Wait a moment, then try again.';
  return 'Something went wrong on our side. Try again in a moment. If it keeps happening, tell us.';
}

/** "Not there, or you can't see it": a 404, or a 403 on a single thing. */
export function isMissing(error: unknown): boolean {
  const status = errorStatus(error);
  return status === 404 || status === 403;
}
