import {
  createCompanyTheme,
  defaultTheme,
  type CompanyBranding,
  type Theme,
} from '@uwh/design-tokens';

/** Resolves the active theme: company branding when signed in, otherwise the default. */
export function resolveTheme(branding?: CompanyBranding): Theme {
  return branding ? createCompanyTheme(branding) : defaultTheme;
}
