import { useEffect, useState } from 'react';
import { asProblem, problemCode, type ApiProblem } from '@uwh/api-client';

export interface FormState {
  busy: boolean;
  /** Message for the whole form (problem detail). */
  message?: string;
  /** First message per field, from validation problems. */
  fieldErrors: Record<string, string>;
  problem?: ApiProblem;
}

/**
 * Runs a form submission and turns API problem details into messages the
 * form can show next to each field.
 */
export function useSubmit() {
  const [state, setState] = useState<FormState>({ busy: false, fieldErrors: {} });
  // Once the messages have rendered: outline every named field, move to the first, and say in
  // words anything not already shown under a field.
  const [unseenMessage, setUnseenMessage] = useState<string | undefined>();
  useEffect(() => {
    const keys = Object.keys(state.fieldErrors);
    if (keys.length === 0) return;
    // After the messages under the fields have painted.
    const t = window.setTimeout(() => {
      const unseen = markProblems(state.fieldErrors);
      setUnseenMessage(summary(unseen.map((k) => state.fieldErrors[k] ?? '')));
      focusFirstProblem();
    }, 0);
    // A message goes as soon as the person changes that field, rather than waiting for Save.
    const fixed = (e: Event) => {
      const name = (e.target as HTMLInputElement | null)?.getAttribute?.('name');
      if (!name) return;
      const gone = keys.filter((k) => k === name || k.split('.')[0] === name);
      if (gone.length === 0) return;
      (e.target as HTMLElement).removeAttribute('data-problem');
      setUnseenMessage(undefined);
      setState((s) => ({
        ...s,
        fieldErrors: Object.fromEntries(
          Object.entries(s.fieldErrors).filter(([k]) => !gone.includes(k)),
        ),
      }));
    };
    document.addEventListener('input', fixed, true);
    document.addEventListener('change', fixed, true);
    return () => {
      window.clearTimeout(t);
      document.removeEventListener('input', fixed, true);
      document.removeEventListener('change', fixed, true);
    };
  }, [state.fieldErrors]);

  /**
   * Shows messages under the fields before anything is sent, the same way as the server's,
   * and moves to the first one (forms use noValidate, so the browser's own bubbles never show).
   * Returns true when there is nothing to fix.
   */
  function check(errors: Record<string, string | false | null | undefined>): boolean {
    const fieldErrors = Object.fromEntries(
      Object.entries(errors).filter(
        (e): e is [string, string] => typeof e[1] === 'string' && e[1] !== '',
      ),
    );
    const keys = Object.keys(fieldErrors);
    clearProblems();
    if (keys.length === 0) return true;
    setState({ busy: false, fieldErrors });
    return false;
  }

  async function run<T>(action: () => Promise<T>): Promise<T | undefined> {
    clearProblems();
    setState({ busy: true, fieldErrors: {} });
    try {
      const result = await action();
      setState({ busy: false, fieldErrors: {} });
      return result;
    } catch (error) {
      const problem = asProblem(error);
      const fieldErrors: Record<string, string> = {};
      for (const [key, messages] of Object.entries(problem?.errors ?? {})) {
        // "phones.0" is one entry of the "phones" field: show it on that field.
        const field = /^[^.]+\.\d+$/.test(key) ? key.replace(/\.\d+$/, '') : key;
        fieldErrors[field] ??= messages[0] ?? '';
      }
      const keys = Object.keys(fieldErrors);
      setState({
        busy: false,
        fieldErrors,
        ...(problem ? { problem } : {}),
        // Forms that don't show messages under each field still say what to fix.
        message:
          keys.length > 0
            ? undefined
            : (problem?.detail ?? 'Something went wrong. Please try again.'),
      } as FormState);
      return undefined;
    }
  }

  return {
    ...state,
    message: state.message ?? unseenMessage,
    code: problemCode(state.problem),
    run,
    check,
  };
}

/** Reads a form field as a trimmed string. */
export function field(form: FormData, name: string): string {
  const value = form.get(name);
  return typeof value === 'string' ? value.trim() : '';
}

/** After the messages render, scroll to and focus the first field that needs fixing. */
export function focusFirstProblem(): void {
  if (typeof window === 'undefined') return;
  window.setTimeout(() => {
    const el = document.querySelector<HTMLElement>('[aria-invalid="true"], [data-problem="true"]');
    if (!el) return;
    el.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
    el.focus?.({ preventScroll: true });
  }, 0);
}

/** What to say near the button: the messages for fields the person can't see outlined, or a pointer to them. */
function summary(unseen: string[]): string | undefined {
  const first = unseen.find((m) => m.trim() !== '');
  if (!first) return undefined; // every field is outlined and has its own message
  return unseen.length > 1 ? `${first} (and ${unseen.length - 1} more to fix)` : first;
}

/**
 * Outlines the fields the server or a check named, even on forms without per-field messages.
 * Returns the names whose message isn't shown with the field (no field, or only a red outline),
 * so the form says those in words near its button.
 */
function markProblems(errors: Record<string, string>): string[] {
  if (typeof document === 'undefined') return Object.keys(errors);
  const unseen: string[] = [];
  for (const [name, message] of Object.entries(errors)) {
    const base = name.split('.')[0] ?? name;
    const els = document.querySelectorAll<HTMLElement>(
      `[name="${CSS.escape(name)}"], [name="${CSS.escape(base)}"]`,
    );
    els.forEach((el) => el.setAttribute('data-problem', 'true'));
    // Its own message: the words are shown with the field (in its label, its description or
    // right after it), not just a red outline.
    const hasOwnMessage = Array.from(els).some(
      (el) => message !== '' && nearText(el).includes(message),
    );
    if (!hasOwnMessage) unseen.push(name);
  }
  return unseen;
}

/** The text shown with a field: its label, what aria-describedby points at, and the next element. */
function nearText(el: HTMLElement): string {
  const parts = [el.closest('label')?.textContent ?? ''];
  for (const id of (el.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean))
    parts.push(document.getElementById(id)?.textContent ?? '');
  parts.push(el.nextElementSibling?.textContent ?? '');
  return parts.join(' ');
}

function clearProblems(): void {
  if (typeof document === 'undefined') return;
  document
    .querySelectorAll('[data-problem="true"]')
    .forEach((el) => el.removeAttribute('data-problem'));
}
