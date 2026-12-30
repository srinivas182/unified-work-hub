/**
 * Asking "are you sure?" in the app's own dialog instead of the browser's grey box
 * (window.confirm), which ignores the theme, shows the site's address as its title and
 * can't say "Remove" on its button. ConfirmHost (mounted once in main.tsx) shows the dialog;
 * without it (unit tests, or before the app mounts) this falls back to window.confirm.
 */

export interface ConfirmOptions {
  /** The question, e.g. "Remove quote Q-0002?" */
  title: string;
  /** What happens, e.g. "This can’t be undone." */
  body?: string;
  /** The button that goes ahead, e.g. "Remove". */
  confirmLabel: string;
  /** The button that backs out, e.g. "Keep it". */
  cancelLabel: string;
  /** Red button and warning icon: removing, deleting, cancelling or stopping something. */
  danger: boolean;
}

export interface PendingConfirm extends ConfirmOptions {
  id: number;
  resolve: (ok: boolean) => void;
}

type Listener = () => void;

let pending: PendingConfirm | null = null;
let hosts = 0;
let nextId = 1;
const listeners = new Set<Listener>();

function emit() {
  listeners.forEach((l) => l());
}

export const confirmStore = {
  subscribe(l: Listener) {
    listeners.add(l);
    return () => listeners.delete(l);
  },
  get: () => pending,
  /** Called by ConfirmHost while it is mounted. */
  attach() {
    hosts += 1;
    return () => {
      hosts -= 1;
    };
  },
  answer(ok: boolean) {
    const p = pending;
    pending = null;
    emit();
    p?.resolve(ok);
  },
};

const DANGER = /^(remove|delete|cancel|stop|archive|disconnect|revoke|end)\b/i;

/** Plain-language defaults from the question itself: "Remove X? This can’t be undone." */
export function confirmOptions(
  question: string,
  overrides: Partial<ConfirmOptions> = {},
): ConfirmOptions {
  const text = question.trim();
  const split = text.search(/\?\s/);
  const title = split > -1 ? text.slice(0, split + 1) : text;
  const body = split > -1 ? text.slice(split + 1).trim() : undefined;
  const verb = text.match(DANGER)?.[1]?.toLowerCase();
  const danger = verb !== undefined;
  const confirmLabel =
    verb === 'cancel'
      ? 'Yes, cancel it'
      : verb
        ? verb.charAt(0).toUpperCase() + verb.slice(1)
        : 'Yes';
  return {
    title,
    ...(body ? { body } : {}),
    confirmLabel,
    cancelLabel: danger ? 'Keep it' : 'No',
    danger,
    ...overrides,
  };
}

/**
 * Asks the question in the app's dialog and resolves true when the person goes ahead.
 * `await confirmAction('Remove this entry?')` reads the same as the old window.confirm.
 */
export function confirmAction(
  question: string,
  overrides: Partial<ConfirmOptions> = {},
): Promise<boolean> {
  const options = confirmOptions(question, overrides);
  if (hosts === 0 || typeof window === 'undefined') {
    return Promise.resolve(typeof window !== 'undefined' && window.confirm(question));
  }
  pending?.resolve(false); // only one question at a time; a new one replaces an old one
  return new Promise<boolean>((resolve) => {
    pending = { ...options, id: nextId++, resolve };
    emit();
  });
}
