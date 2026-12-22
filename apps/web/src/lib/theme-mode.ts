import { useSyncExternalStore } from 'react';

/** Light, dark or the device's choice (personal preference, ADR-0032). Kept in the browser for an instant first paint; saved to the account too. */
export type ThemeChoice = 'system' | 'light' | 'dark';

const key = 'uwh.theme';
const event = 'uwh-theme';

export function readThemeChoice(): ThemeChoice {
  try {
    const v = window.localStorage.getItem(key);
    return v === 'light' || v === 'dark' ? v : 'system';
  } catch {
    return 'system';
  }
}

export function setThemeChoice(choice: ThemeChoice): void {
  try {
    window.localStorage.setItem(key, choice);
  } catch {
    // Private browsing: the choice still applies until the page reloads.
  }
  window.dispatchEvent(new Event(event));
}

function subscribe(onChange: () => void): () => void {
  const media = window.matchMedia?.('(prefers-color-scheme: dark)');
  window.addEventListener(event, onChange);
  window.addEventListener('storage', onChange);
  media?.addEventListener?.('change', onChange);
  return () => {
    window.removeEventListener(event, onChange);
    window.removeEventListener('storage', onChange);
    media?.removeEventListener?.('change', onChange);
  };
}

function snapshot(): 'light' | 'dark' {
  const choice = readThemeChoice();
  if (choice !== 'system') return choice;
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

/** The theme to show now. */
export function useThemeMode(): 'light' | 'dark' {
  return useSyncExternalStore(subscribe, snapshot, () => 'light');
}
