import {
  createCompanyTheme,
  darkTheme,
  defaultTheme,
  type CompanyBranding,
  type Theme,
} from '@uwh/design-tokens';

/** Light, dark or the phone's own setting (personal preference, ADR-0032). */
export type ThemeChoice = 'system' | 'light' | 'dark';

/** Light or dark right now: the person's choice, or the phone's when they left it to the phone. */
export function modeFor(
  choice: ThemeChoice,
  phone: 'light' | 'dark' | null | undefined,
): 'light' | 'dark' {
  return choice === 'system' ? (phone === 'dark' ? 'dark' : 'light') : choice;
}

/** Resolves the active theme: company branding when signed in, otherwise the default. */
export function resolveTheme(branding?: CompanyBranding, mode: 'light' | 'dark' = 'light'): Theme {
  const base = mode === 'dark' ? darkTheme : defaultTheme;
  return branding ? createCompanyTheme(branding, base) : base;
}
