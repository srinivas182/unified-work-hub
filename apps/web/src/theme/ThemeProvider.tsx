import { createContext, useContext, useLayoutEffect, useMemo, type ReactNode } from 'react';
import {
  createCompanyTheme,
  darkTheme,
  defaultTheme,
  toCssVariables,
  type CompanyBranding,
  type Theme,
} from '@uwh/design-tokens';

const ThemeContext = createContext<Theme>(defaultTheme);
/** True inside a ThemeProvider: only the outermost one paints the page behind the app. */
const Nested = createContext(false);

interface ThemeProviderProps {
  /** Company branding; when absent the Unified Work Hub default theme is used. */
  branding?: CompanyBranding;
  /** Light or dark (the person's preference). */
  mode?: 'light' | 'dark';
  children: ReactNode;
}

/**
 * Applies a company's theme as CSS custom properties on a wrapping element, so
 * every Tailwind utility (e.g. `bg-brand`) follows the active company's colours.
 */
export function ThemeProvider({ branding, mode = 'light', children }: ThemeProviderProps) {
  const theme = useMemo(() => {
    const base = mode === 'dark' ? darkTheme : defaultTheme;
    return branding ? createCompanyTheme(branding, base) : base;
  }, [branding, mode]);
  const style = useMemo(() => toCssVariables(theme) as React.CSSProperties, [theme]);
  const nested = useContext(Nested);
  // The page itself (html and body) gets the same colours, so wherever the page runs past the
  // app, or the browser shows its edges, it's the theme's background, never plain white.
  useLayoutEffect(() => {
    if (nested) return;
    const root = document.documentElement;
    const vars = Object.entries(style as Record<string, string>).filter(([k]) =>
      k.startsWith('--'),
    );
    vars.forEach(([k, v]) => root.style.setProperty(k, String(v)));
    root.style.colorScheme = mode;
    return () => {
      vars.forEach(([k]) => root.style.removeProperty(k));
      root.style.colorScheme = '';
    };
  }, [nested, style, mode]);
  return (
    <ThemeContext.Provider value={theme}>
      <Nested.Provider value>
        <div style={style} data-theme={mode} className="min-h-full bg-background text-text">
          {children}
        </div>
      </Nested.Provider>
    </ThemeContext.Provider>
  );
}

// eslint-disable-next-line react-refresh/only-export-components
export function useTheme(): Theme {
  return useContext(ThemeContext);
}
