import { isHqHost } from '../hq/client';
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ThemeProvider } from '../theme/ThemeProvider';
import { api, apiOrigin, isSharedHost, unwrap } from './api';
import { useThemeMode } from './theme-mode';
import {
  BrandingContext,
  type BrandingValue,
  type CompanyBranding,
  type Workspace,
} from './branding-context';
import { BrandMark } from '../components/brand/BrandMark';

const storageKey = () => `uwh.active-company.${window.location.host}`;

function readStored(): CompanyBranding | null {
  try {
    const raw = window.sessionStorage.getItem(storageKey());
    return raw ? (JSON.parse(raw) as CompanyBranding) : null;
  } catch {
    return null;
  }
}

/**
 * Loads this address's public branding (shown on the sign-in page, before
 * anyone signs in) and applies the active company's colours everywhere.
 */
export function BrandingProvider({ children }: { children: ReactNode }) {
  const [chosen, setChosen] = useState<CompanyBranding | null>(readStored);
  const workspace = useQuery({
    queryKey: ['workspace'],
    queryFn: async () =>
      (unwrap(await api.GET('/workspace')) as unknown as { data: Workspace }).data,
    // HQ runs on the control plane, which has no workspace (Sprint 53G).
    enabled: !isSharedHost() && !isHqHost(),
    retry: false,
    staleTime: 5 * 60_000,
  });

  const setActiveCompany = useCallback((company: CompanyBranding) => {
    setChosen(company);
    try {
      window.sessionStorage.setItem(storageKey(), JSON.stringify(company));
    } catch {
      // Private browsing: the choice lasts until the page reloads.
    }
  }, []);

  const company = chosen ?? workspace.data?.company ?? null;
  const value = useMemo<BrandingValue>(
    () => ({
      workspaceName: workspace.data?.name,
      company,
      setActiveCompany,
      wording: company?.wording ?? {},
    }),
    [workspace.data?.name, company, setActiveCompany],
  );

  const mode = useThemeMode();
  useCompanyIcons(company);

  return (
    <BrandingContext.Provider value={value}>
      <ThemeProvider
        mode={mode}
        {...(company?.brand_color ? { branding: { primaryColor: company.brand_color } } : {})}
      >
        {children}
      </ThemeProvider>
    </BrandingContext.Provider>
  );
}

/** The browser tab icon, phone home-screen app and bar colour follow the company (ADR-0032). */
function useCompanyIcons(company: CompanyBranding | null) {
  useEffect(() => {
    if (!company) return;
    const link = (rel: string) => {
      let el = document.head.querySelector<HTMLLinkElement>(`link[rel="${rel}"]`);
      if (!el) {
        el = document.createElement('link');
        el.rel = rel;
        document.head.appendChild(el);
      }
      return el;
    };
    link('icon').href =
      company.logo_url ??
      `${apiOrigin}/api/v1/workspace/icon.svg?company=${encodeURIComponent(company.id)}`;
    link('apple-touch-icon').href =
      company.logo_url ??
      `${apiOrigin}/api/v1/workspace/icon.svg?company=${encodeURIComponent(company.id)}`;
    link('manifest').href = `${apiOrigin}/api/v1/workspace/manifest.webmanifest`;
    const meta = document.head.querySelector<HTMLMetaElement>('meta[name="theme-color"]');
    if (meta && company.brand_color) meta.content = company.brand_color;
    document.title = company.name;
  }, [company]);
}

/** Company logo, or its initial on the brand colour. */
export function CompanyMark({
  company,
  size = 32,
}: {
  company: CompanyBranding | null;
  size?: number;
}) {
  // No company: this is Unified Work Hub's own page, so it shows our mark (Sprint 55E).
  if (!company) {
    return (
      <span style={{ width: size, height: size }} className="inline-grid">
        <BrandMark className="h-full w-full" />
      </span>
    );
  }
  if (company.logo_url) {
    return (
      <img
        src={company.logo_url}
        alt=""
        style={{ height: size, maxWidth: size * 4 }}
        className="rounded object-contain"
      />
    );
  }
  return (
    <span
      aria-hidden
      style={{
        width: size,
        height: size,
        ...(company.brand_color ? { backgroundColor: company.brand_color, color: '#fff' } : {}),
      }}
      className="grid place-items-center rounded-md bg-brand font-bold text-brand-contrast"
    >
      {company.name.charAt(0).toUpperCase()}
    </span>
  );
}
