import { useCallback, useEffect, useRef, useState, type RefObject } from 'react';

/**
 * Drafts of long forms (UX batch B): what someone typed survives a reload or an accidental close.
 * Kept in this tab's sessionStorage only (gone when the tab closes, cleared on sign-out), keyed by
 * form and company, so one company's draft never shows in another's form. Storage can be full or
 * switched off (private browsing); then drafts are simply not kept.
 */

const PREFIX = 'uwh:draft:';

function keyFor(form: string, companyId: string | null | undefined): string {
  return `${PREFIX}${form}:${companyId ?? 'none'}`;
}

type DraftValues = Record<string, unknown>;

export function readDraft(form: string, companyId?: string | null): DraftValues | null {
  try {
    const raw = sessionStorage.getItem(keyFor(form, companyId));
    const parsed: unknown = raw ? JSON.parse(raw) : null;
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed)
      ? (parsed as DraftValues)
      : null;
  } catch {
    return null;
  }
}

export function writeDraft(
  form: string,
  companyId: string | null | undefined,
  values: DraftValues,
) {
  try {
    const kept = Object.fromEntries(
      Object.entries(values).filter(([, v]) => v !== '' && v !== null && v !== undefined),
    );
    if (Object.keys(kept).length === 0) sessionStorage.removeItem(keyFor(form, companyId));
    else sessionStorage.setItem(keyFor(form, companyId), JSON.stringify(kept));
  } catch {
    // Full or switched off: carry on without a draft.
  }
}

export function clearDraft(form: string, companyId?: string | null) {
  try {
    sessionStorage.removeItem(keyFor(form, companyId));
  } catch {
    // Nothing kept, nothing to clear.
  }
}

/** On sign-out: no drafts are left behind on a shared computer. */
export function clearAllDrafts() {
  try {
    for (let i = sessionStorage.length - 1; i >= 0; i--) {
      const key = sessionStorage.key(i);
      if (key?.startsWith(PREFIX)) sessionStorage.removeItem(key);
    }
  } catch {
    // Nothing kept, nothing to clear.
  }
}

/**
 * A useState that is kept in the form's draft: `const [from, setFrom] = useDraftState('leave',
 * companyId, 'from', '')`. Call `clearDraft(form, companyId)` once the form is sent.
 */
export function useDraftState<T>(
  form: string,
  companyId: string | null | undefined,
  field: string,
  initial: T,
): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(() => {
    const kept = readDraft(form, companyId)?.[field];
    return kept !== undefined && typeof kept === typeof initial ? (kept as T) : initial;
  });
  const set = useCallback(
    (next: T) => {
      setValue(next);
      writeDraft(form, companyId, { ...readDraft(form, companyId), [field]: next });
    },
    [form, companyId, field],
  );
  return [value, set];
}

const TYPED =
  'input:not([type]), input[type="text"], input[type="email"], input[type="tel"], input[type="number"], input[type="url"], input[type="search"], input[type="date"], input[type="datetime-local"], input[type="time"], textarea';

/**
 * Drafts for a plain (uncontrolled) form: typed fields with a `name` are saved as you type and put
 * back when the form opens again. Returns whether something was put back, and `clear` to call once
 * the form is sent.
 */
export function useFormDraft(
  formRef: RefObject<HTMLFormElement | null>,
  form: string,
  companyId: string | null | undefined,
): { restored: boolean; clear: () => void } {
  // A kept draft is put back into the form as soon as it is drawn.
  const [restored, setRestored] = useState(() => readDraft(form, companyId) !== null);
  const key = useRef({ form, companyId });
  const sent = useRef(false);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => {
    const el = formRef.current;
    if (!el) return;
    const { form: name, companyId: company } = key.current;
    const fields = () =>
      Array.from(el.querySelectorAll<HTMLInputElement>(TYPED)).filter((f) => f.name);
    const kept = readDraft(name, company);
    if (kept)
      for (const f of fields()) {
        const v = kept[f.name];
        if (typeof v === 'string' && f.value === '') f.value = v;
      }
    const write = () => {
      timer.current = undefined;
      writeDraft(name, company, Object.fromEntries(fields().map((f) => [f.name, f.value])));
    };
    const save = () => {
      sent.current = false;
      clearTimeout(timer.current);
      timer.current = setTimeout(write, 300);
    };
    el.addEventListener('input', save);
    return () => {
      el.removeEventListener('input', save);
      // Closed within a moment of typing: keep that too, unless the form was just sent.
      if (timer.current !== undefined) {
        clearTimeout(timer.current);
        if (!sent.current) write();
      }
    };
  }, [formRef]);

  const clear = useCallback(() => {
    sent.current = true;
    clearTimeout(timer.current);
    timer.current = undefined;
    clearDraft(key.current.form, key.current.companyId);
    setRestored(false);
  }, []);
  return { restored, clear };
}
