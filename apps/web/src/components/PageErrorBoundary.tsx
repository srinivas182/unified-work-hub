import { AlertTriangle } from 'lucide-react';
import { Component, type ErrorInfo, type ReactNode } from 'react';
import { useLocation } from 'react-router';

interface State {
  error: Error | null;
}

/**
 * When a page fails while drawing, say so instead of leaving the content area blank (tester
 * observation, 31 Dec 2026: HQ → Packages showed nothing). The menu keeps working, the message
 * offers Reload and Back, and the technical reason is there to copy for support. Moving to another
 * page clears it.
 */
class Boundary extends Component<{ children: ReactNode }, State> {
  override state: State = { error: null };

  static getDerivedStateFromError(error: Error): State {
    return { error };
  }

  override componentDidCatch(error: Error, info: ErrorInfo): void {
    console.error('Page failed to draw', error, info.componentStack);
  }

  override render(): ReactNode {
    const { error } = this.state;
    if (!error) return this.props.children;
    return (
      <div
        role="alert"
        className="mx-auto mt-6 flex max-w-xl flex-col gap-4 rounded-lg border border-border bg-surface p-6 text-text"
      >
        <div className="flex items-start gap-3">
          <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-danger/10 text-danger">
            <AlertTriangle aria-hidden className="h-5 w-5" />
          </span>
          <div className="flex flex-col gap-1">
            <h1 className="text-lg font-semibold">This page didn’t load properly</h1>
            <p className="text-sm text-text-muted">
              Reloading usually fixes it, for example right after an update. If it keeps happening,
              send us the details below.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => window.location.reload()}
            className="min-h-10 rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast hover:brightness-110"
          >
            Reload the page
          </button>
          <button
            type="button"
            onClick={() => window.history.back()}
            className="min-h-10 rounded-md border border-border px-4 text-sm font-semibold hover:bg-background"
          >
            Go back
          </button>
        </div>
        <details className="text-xs text-text-muted">
          <summary className="cursor-pointer font-semibold">Details for support</summary>
          <pre className="mt-2 overflow-x-auto rounded bg-background p-3 whitespace-pre-wrap">
            {`${window.location.pathname}\n${error.name}: ${error.message}`}
          </pre>
        </details>
      </div>
    );
  }
}

/** Wraps a shell's page area; a new address starts fresh. */
export function PageErrorBoundary({ children }: { children: ReactNode }) {
  const { pathname } = useLocation();
  return <Boundary key={pathname}>{children}</Boundary>;
}
