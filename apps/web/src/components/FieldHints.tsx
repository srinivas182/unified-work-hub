import { useEffect, useRef, useState } from 'react';
import { plainMessage, type Fillable } from '../lib/fieldMessages';

/**
 * One way of saying a field needs fixing, everywhere (tester observation, 30 Dec 2026).
 *
 * Forms that still lean on the browser's own checks (required, type="email", min…) would
 * show the browser's grey bubble, which looks different in every browser and vanishes.
 * This catches those checks for the whole app, outlines the field, moves to it, and shows
 * a plain message in the app's own style under it until the person changes it.
 */
interface Hint {
  text: string;
  top: number;
  left: number;
  width: number;
}

export function FieldHints() {
  const [hint, setHint] = useState<Hint | null>(null);
  const target = useRef<Fillable | null>(null);

  useEffect(() => {
    let first = true;
    let shownFor: Fillable | null = null;
    function place(el: Fillable) {
      const r = el.getBoundingClientRect();
      setHint({
        text: plainMessage(el),
        top: r.bottom + window.scrollY + 4,
        left: r.left + window.scrollX,
        width: Math.max(r.width, 160),
      });
    }
    function onInvalid(e: Event) {
      const el = e.target as Fillable;
      if (!(
        el instanceof HTMLInputElement ||
        el instanceof HTMLSelectElement ||
        el instanceof HTMLTextAreaElement
      ))
        return;
      e.preventDefault(); // no browser bubble
      el.setAttribute('data-problem', 'true');
      // Several fields fail together: point at the first one only.
      if (first) {
        first = false;
        shownFor = el;
        target.current = el;
        el.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
        el.focus({ preventScroll: true });
        window.setTimeout(() => {
          place(el);
          first = true;
        }, 250);
      }
    }
    function onChange(e: Event) {
      const el = e.target as HTMLElement;
      if (
        el.getAttribute?.('data-problem') === 'true' &&
        (el as Fillable).validity?.valid !== false
      )
        el.removeAttribute('data-problem');
      if (el === shownFor) {
        shownFor = null;
        target.current = null;
        setHint(null);
      }
    }
    document.addEventListener('invalid', onInvalid, true);
    document.addEventListener('input', onChange, true);
    document.addEventListener('change', onChange, true);
    return () => {
      document.removeEventListener('invalid', onInvalid, true);
      document.removeEventListener('input', onChange, true);
      document.removeEventListener('change', onChange, true);
    };
  }, []);

  // The field went away (Cancel closed its form) or was hidden: the message goes too
  // (tester observation, 31 Dec 2026: “Fill this in.” stayed on the Sales page).
  useEffect(() => {
    if (!hint) return;
    const timer = window.setInterval(() => {
      const el = target.current;
      if (!el || !el.isConnected || el.closest('[hidden]')) {
        target.current = null;
        setHint(null);
      }
    }, 200);
    return () => window.clearInterval(timer);
  }, [hint]);

  if (!hint) return null;
  return (
    <p
      role="alert"
      className="pointer-events-none absolute z-50 rounded-md bg-danger px-2.5 py-1.5 text-xs font-semibold text-white shadow-lg"
      style={{ top: hint.top, left: hint.left, maxWidth: hint.width }}
    >
      {hint.text}
    </p>
  );
}
