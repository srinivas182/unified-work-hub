import { CloudOff, RotateCw } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { useIsFetching } from '@tanstack/react-query';
import { errorStatus, loadProblem } from '../lib/queryClient';

/**
 * The shared states of anything that loads (UX batch B): a grey placeholder while it loads, a
 * plain message with Try again when it fails, and a teaching empty state. Never shows raw error
 * text; the reason is worked out from the kind of failure.
 */

/** A failed load: what happened, and a Try again button. */
export function LoadError({
  error,
  onRetry,
  title = 'This didn’t load',
  notFound,
  compact,
  back,
}: {
  error: unknown;
  onRetry?: () => unknown;
  title?: string;
  /** What to say when the thing isn't there, e.g. "That job isn’t there, or you can’t see it." */
  notFound?: string;
  /** A one-line version for cards and panels. */
  compact?: boolean;
  /** Offer "Go back" when the thing isn't there (whole pages). */
  back?: boolean;
}) {
  const [busy, setBusy] = useState(false);
  const status = errorStatus(error);
  const missing = status === 404 || (status === 403 && notFound !== undefined);
  const retry =
    onRetry && !missing ? (
      <button
        type="button"
        disabled={busy}
        onClick={async () => {
          setBusy(true);
          try {
            await onRetry();
          } finally {
            setBusy(false);
          }
        }}
        className="inline-flex min-h-10 items-center gap-1.5 self-start rounded-md border border-border bg-surface px-3 text-sm font-semibold hover:bg-background disabled:opacity-50"
      >
        <RotateCw aria-hidden className={`h-4 w-4 ${busy ? 'animate-spin' : ''}`} /> Try again
      </button>
    ) : missing && back ? (
      <button
        type="button"
        onClick={() => window.history.back()}
        className="inline-flex min-h-10 items-center self-start rounded-md border border-border bg-surface px-3 text-sm font-semibold hover:bg-background"
      >
        Go back
      </button>
    ) : null;
  if (compact)
    return (
      <div role="alert" className="flex flex-wrap items-center gap-2 text-sm text-text-muted">
        <span>{loadProblem(error, notFound)}</span>
        {retry}
      </div>
    );
  return (
    <div
      role="alert"
      className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-5 text-text"
    >
      <div className="flex items-start gap-3">
        <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-danger/10 text-danger">
          <CloudOff aria-hidden className="h-5 w-5" />
        </span>
        <div className="flex flex-col gap-1">
          <h2 className="text-base font-semibold">{missing ? 'Not available' : title}</h2>
          <p className="text-sm text-text-muted">{loadProblem(error, notFound)}</p>
        </div>
      </div>
      {retry}
    </div>
  );
}

/** Grey lines where the content will appear, announced as "Loading…" to screen readers. */
export function Loading({ lines = 3, label = 'Loading…' }: { lines?: number; label?: string }) {
  return (
    <div role="status" aria-live="polite" className="flex flex-col gap-2">
      <span className="sr-only">{label}</span>
      {Array.from({ length: lines }, (_, i) => (
        <span
          key={i}
          aria-hidden
          className={`block h-4 animate-pulse rounded bg-border/60 ${i === lines - 1 ? 'w-full max-w-xs' : 'w-full'}`}
        />
      ))}
    </div>
  );
}

interface QueryLike<T> {
  data: T | undefined;
  error: unknown;
  refetch: () => unknown;
}

/**
 * Loading, failed, empty or ready, for one query:
 * `<QueryState query={q} isEmpty={(d) => d.length === 0} empty={<EmptyState …/>}>{(d) => …}</QueryState>`.
 * Use with `throwOnError: false` on the query when the page should keep its frame on failure.
 * A query that is switched off (`enabled: false`) shows the placeholder until it runs.
 */
export function QueryState<T>({
  query,
  children,
  isEmpty,
  empty,
  notFound,
  lines,
}: {
  query: QueryLike<T>;
  children: (data: T) => ReactNode;
  isEmpty?: (data: T) => boolean;
  empty?: ReactNode;
  notFound?: string;
  lines?: number;
}) {
  if (query.data !== undefined) {
    if (empty !== undefined && isEmpty?.(query.data)) return <>{empty}</>;
    return <>{children(query.data)}</>;
  }
  if (query.error)
    return (
      <LoadError
        error={query.error}
        onRetry={() => query.refetch()}
        {...(notFound ? { notFound } : {})}
      />
    );
  return <Loading {...(lines ? { lines } : {})} />;
}

/**
 * A thin bar along the top while anything is loading for the first time, so no screen looks
 * blank and stuck (mounted once in main.tsx). Shown only after a short wait, so quick answers
 * don't flicker.
 */
export function PageLoadBar() {
  const loading = useIsFetching({ predicate: (q) => q.state.data === undefined }) > 0;
  const [waited, setWaited] = useState(false);
  useEffect(() => {
    if (!loading) return;
    const t = setTimeout(() => setWaited(true), 300);
    return () => {
      clearTimeout(t);
      setWaited(false);
    };
  }, [loading]);
  if (!loading || !waited) return null;
  return (
    <div
      role="progressbar"
      aria-label="Loading"
      className="pointer-events-none fixed inset-x-0 top-0 z-[60] h-1 animate-pulse bg-brand"
    />
  );
}
