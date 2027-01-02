import { useCallback, useLayoutEffect, useMemo, useRef, type FormEvent } from 'react';
import { confirmAction } from './confirm';

/**
 * "Don't lose what I typed" for any dialog or side panel (UX batch B): spread `watch` on the
 * panel, and call `closeUnlessTyped` from a tap outside or Escape. Once something was typed in it,
 * the app asks "Discard what you typed?" first. Explicit Cancel or Close buttons call onClose.
 * Both functions keep their identity between renders.
 */
/** Typing counts; ticking a box, picking from a list or searching doesn't. */
const TYPING =
  'textarea, [contenteditable="true"], input:not([type="checkbox"]):not([type="radio"]):not([type="search"]):not([type="file"]):not([type="range"]):not([type="hidden"]):not([role="combobox"]):not([data-not-typing])';

export function useKeepTyping(onClose: () => void, dirty?: boolean) {
  const typed = useRef(false);
  const asking = useRef(false);
  const latest = useRef({ onClose, dirty });
  useLayoutEffect(() => {
    latest.current = { onClose, dirty };
  });

  const closeUnlessTyped = useCallback(() => {
    if (asking.current) return;
    const { onClose: close, dirty: told } = latest.current;
    if (!(told ?? typed.current)) return close();
    asking.current = true;
    void confirmAction('Discard what you typed?', {
      body: 'You’ll lose what you’ve entered in this form.',
      confirmLabel: 'Discard',
      cancelLabel: 'Keep typing',
      danger: true,
    })
      .then((discard) => {
        if (discard) latest.current.onClose();
      })
      .finally(() => {
        asking.current = false;
      });
  }, []);

  const watch = useMemo(() => {
    const notice = (e: FormEvent) => {
      const el = e.target as HTMLElement;
      if (el.matches(TYPING)) typed.current = true;
    };
    return { onInputCapture: notice, onChangeCapture: notice };
  }, []);

  return { closeUnlessTyped, watch };
}
