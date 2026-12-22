import { useEffect, useState } from 'react';
import { useColorScheme } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { themeChoice } from '@/lib/preferences';
import { modeFor, type ThemeChoice } from '@/lib/theme';

let saved: ThemeChoice | null = null;
const listeners = new Set<(c: ThemeChoice) => void>();

/** Remembers a new choice for every open screen (after it was saved to the account). */
export function rememberThemeChoice(choice: ThemeChoice): void {
  saved = choice;
  listeners.forEach((l) => l(choice));
}

/**
 * Light or dark for this screen: the choice saved with the account (loaded
 * once per app start), or the phone's setting when it's left to the phone.
 */
export function useMode(): { mode: 'light' | 'dark'; choice: ThemeChoice } {
  const phone = useColorScheme();
  const [choice, setChoice] = useState<ThemeChoice>(saved ?? 'system');

  useEffect(() => {
    listeners.add(setChoice);
    if (saved === null) {
      void (async () => {
        const host = await session.workspaceHost();
        if (!host || !(await session.accessToken())) return;
        rememberThemeChoice(await themeChoice(clientFor(host)));
      })();
    }
    return () => {
      listeners.delete(setChoice);
    };
  }, []);

  return { mode: modeFor(choice, phone), choice };
}
