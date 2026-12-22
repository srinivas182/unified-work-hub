import { createContext, useContext, useMemo, type ReactNode } from 'react';
import {
  createCompanyTheme,
  darkTheme,
  defaultTheme,
  toCssVariables,
  type CompanyBranding,
  type Theme,
} from '@uwh/design-tokens';

const ThemeContext = createContext<Theme>(defaultTheme);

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
  return (
    <ThemeContext.Provider value={theme}>
      <div style={style} data-theme={mode} className="min-h-full bg-background text-text">
        {children}
      </div>
    </ThemeContext.Provider>
  );
}

// eslint-disable-next-line react-refresh/only-export-components
export function useTheme(): Theme {
  return useContext(ThemeContext);
}
