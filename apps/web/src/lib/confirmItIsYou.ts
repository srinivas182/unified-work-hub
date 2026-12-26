import { useSyncExternalStore } from 'react';
import { needsConfirmation } from '@uwh/api-client';

/**
 * "Confirm it's you" before risky actions (Sprint 54A-2, ADR-0151). The API
 * client calls `askToConfirm()` when the server asks; the dialog mounted at
 * the app root shows, and the request is sent again once the person confirms.
 * Several requests at once share one dialog.
 */
type Listener = () => void;

let pending: Promise<boolean> | null = null;
let settle: ((ok: boolean) => void) | null = null;
const listeners = new Set<Listener>();

function emit() {
  for (const l of listeners) l();
}

export function askToConfirm(): Promise<boolean> {
  if (pending) return pending;
  pending = new Promise<boolean>((resolve) => {
    settle = (ok) => {
      pending = null;
      settle = null;
      emit();
      resolve(ok);
    };
  });
  emit();
  return pending;
}

/** Called by the dialog: true once confirmed, false if cancelled. */
export function finishConfirming(ok: boolean) {
  settle?.(ok);
}

export function useConfirmRequested(): boolean {
  return useSyncExternalStore(
    (l) => {
      listeners.add(l);
      return () => listeners.delete(l);
    },
    () => pending !== null,
    () => false,
  );
}

/**
 * For requests sent without the API client (sendJson, sendForm): send, and if
 * the server asks, confirm and send once more.
 */
export async function sendConfirming(send: () => Promise<Response>): Promise<Response> {
  const response = await send();
  if (!(await needsConfirmation(response))) return response;
  return (await askToConfirm()) ? send() : response;
}
