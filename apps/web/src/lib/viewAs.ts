import { useSyncExternalStore } from 'react';
import type { Me } from './api';

/**
 * "See the app as this person": while on, the menus, pages and buttons follow
 * someone else's permissions. Lists still show what you yourself can see, and
 * nothing can be changed until you stop (every change is blocked in lib/api).
 * Kept for this browser tab only.
 */
export interface ViewAs {
  name: string;
  /** A person (from People) or a role being tried out (from Roles). */
  kind: 'person' | 'role';
  permissions: NonNullable<Me['permissions']>;
}

const KEY = 'uwh.viewAs';
const listeners = new Set<() => void>();
let cached: ViewAs | null | undefined;

function read(): ViewAs | null {
  if (cached !== undefined) return cached;
  try {
    const raw = sessionStorage.getItem(KEY);
    cached = raw ? (JSON.parse(raw) as ViewAs) : null;
  } catch {
    cached = null;
  }
  return cached;
}

export function startViewAs(value: ViewAs) {
  cached = value;
  try {
    sessionStorage.setItem(KEY, JSON.stringify(value));
  } catch {
    // Storage off: works until the page reloads.
  }
  listeners.forEach((l) => l());
}

export function stopViewAs() {
  cached = null;
  try {
    sessionStorage.removeItem(KEY);
  } catch {
    // nothing stored
  }
  listeners.forEach((l) => l());
}

export function currentViewAs(): ViewAs | null {
  return read();
}

function subscribe(listener: () => void) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

export function useViewAs(): ViewAs | null {
  return useSyncExternalStore(subscribe, read, () => null);
}

/** Me with someone else's permissions while seeing the app as them. */
export function withViewAs(me: Me | undefined, viewAs: ViewAs | null): Me | undefined {
  if (!me || !viewAs) return me;
  return { ...me, permissions: viewAs.permissions };
}
