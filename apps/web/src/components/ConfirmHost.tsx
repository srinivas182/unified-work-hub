import { AlertTriangle, HelpCircle } from 'lucide-react';
import { useEffect, useId, useRef, useSyncExternalStore } from 'react';
import { createPortal } from 'react-dom';
import { portalRoot } from '../lib/portalRoot';
import { confirmStore } from '../lib/confirm';

/**
 * The app's "are you sure?" dialog (see lib/confirm). Mounted once. Focus starts on the safe
 * button, Escape or a click outside backs out, and Tab stays inside while it's open.
 */
export function ConfirmHost() {
  const pending = useSyncExternalStore(confirmStore.subscribe, confirmStore.get, () => null);
  useEffect(() => confirmStore.attach(), []);
  if (!pending) return null;
  return createPortal(<ConfirmDialog key={pending.id} />, portalRoot());
}

function ConfirmDialog() {
  const p = confirmStore.get();
  const titleId = useId();
  const bodyId = useId();
  const cancelRef = useRef<HTMLButtonElement>(null);
  const boxRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const before = document.activeElement as HTMLElement | null;
    cancelRef.current?.focus();
    return () => before?.focus?.();
  }, []);
  if (!p) return null;

  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'Escape') {
      e.preventDefault();
      confirmStore.answer(false);
    }
    if (e.key === 'Tab' && boxRef.current) {
      const buttons = Array.from(boxRef.current.querySelectorAll<HTMLElement>('button'));
      const first = buttons[0];
      const last = buttons[buttons.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last?.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first?.focus();
      }
    }
  }

  const Icon = p.danger ? AlertTriangle : HelpCircle;
  return (
    <div
      className="fixed inset-0 z-[60] grid place-items-center bg-black/50 p-4 backdrop-blur-[1px]"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) confirmStore.answer(false);
      }}
    >
      <div
        ref={boxRef}
        role="alertdialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={p.body ? bodyId : undefined}
        onKeyDown={onKeyDown}
        className="uwh-pop w-full max-w-md rounded-xl border border-border bg-surface p-5 text-text shadow-2xl"
      >
        <div className="flex gap-3">
          <span
            className={`grid h-10 w-10 shrink-0 place-items-center rounded-full ${p.danger ? 'bg-danger/10 text-danger' : 'bg-brand/10 text-brand'}`}
          >
            <Icon aria-hidden className="h-5 w-5" />
          </span>
          <div className="flex min-w-0 flex-col gap-1 pt-1">
            <h2 id={titleId} className="text-base font-semibold">
              {p.title}
            </h2>
            {p.body ? (
              <p id={bodyId} className="text-sm text-text-muted">
                {p.body}
              </p>
            ) : null}
          </div>
        </div>
        <div className="mt-5 flex flex-wrap justify-end gap-2">
          <button
            ref={cancelRef}
            type="button"
            onClick={() => confirmStore.answer(false)}
            className="min-h-10 rounded-md border border-border bg-surface px-4 text-sm font-semibold hover:bg-background focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
          >
            {p.cancelLabel}
          </button>
          <button
            type="button"
            onClick={() => confirmStore.answer(true)}
            className={`min-h-10 rounded-md px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none ${p.danger ? 'bg-danger hover:brightness-110 focus-visible:ring-danger' : 'bg-brand hover:brightness-110 focus-visible:ring-brand'}`}
          >
            {p.confirmLabel}
          </button>
        </div>
      </div>
    </div>
  );
}
