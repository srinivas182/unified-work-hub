import { useEffect, useRef, useState, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { useKeepTyping } from '../../lib/useKeepTyping';

/**
 * The app's form dialog (a bottom sheet on phones). Moved here from the stock pages (UX batch B)
 * so every dialog behaves the same:
 *
 * - Once something has been typed, a stray tap outside or Escape doesn't throw it away: the app
 *   asks "Discard what you typed?" first. Cancel, Close (×) and saving close straight away.
 * - Focus moves into the dialog, Tab stays inside it, and goes back to where it was on close.
 *
 * Typing is noticed by itself (text boxes; not ticks, lists or searches). Pass `dirty` to say so
 * directly instead, for example when a form is filled from a draft.
 */
export function Dialog({
  title,
  subtitle,
  onClose,
  children,
  wide,
  dirty,
}: {
  title: string;
  subtitle?: string;
  onClose: () => void;
  children: ReactNode;
  wide?: boolean;
  dirty?: boolean;
}) {
  const box = useRef<HTMLElement>(null);
  const pressedOutside = useRef(false);
  const { closeUnlessTyped, watch } = useKeepTyping(onClose, dirty);

  // Where focus was before opening (read while drawing, before any autoFocus field inside).
  const [before] = useState(() => document.activeElement as HTMLElement | null);
  useEffect(() => {
    if (!box.current?.contains(document.activeElement)) box.current?.focus({ preventScroll: true });
    return () => before?.focus?.({ preventScroll: true });
  }, [before]);

  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      closeUnlessTyped();
      return;
    }
    if (e.key !== 'Tab' || !box.current) return;
    const focusable = Array.from(
      box.current.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    );
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) return;
    const here = document.activeElement;
    if (e.shiftKey && (here === first || here === box.current)) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && here === last) {
      e.preventDefault();
      first.focus();
    }
  }

  return (
    <div
      className="fixed inset-0 z-40 flex items-end justify-center bg-black/40 p-0 sm:items-center sm:p-4"
      // Only a tap that starts and ends outside counts: selecting text and letting go outside
      // the box doesn't close it.
      onMouseDown={(e) => {
        pressedOutside.current = e.target === e.currentTarget;
      }}
      onClick={(e) => {
        if (e.target === e.currentTarget && pressedOutside.current) closeUnlessTyped();
        pressedOutside.current = false;
      }}
    >
      <section
        ref={box}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        tabIndex={-1}
        onKeyDown={onKeyDown}
        {...watch}
        className={`flex max-h-[92vh] w-full ${wide ? 'max-w-2xl' : 'max-w-lg'} flex-col gap-4 overflow-y-auto rounded-t-2xl bg-background p-5 shadow-xl outline-none sm:rounded-lg`}
      >
        <header className="flex items-start gap-2">
          <div className="flex-1">
            <h2 className="text-lg font-semibold">{title}</h2>
            {subtitle ? <p className="text-sm text-text-muted">{subtitle}</p> : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="rounded p-1 hover:bg-surface"
          >
            <X aria-hidden className="h-5 w-5" />
          </button>
        </header>
        {children}
      </section>
    </div>
  );
}
