import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ThemeProvider } from '../theme/ThemeProvider';
import { api, isSharedHost, unwrap } from './api';
import {
  BrandingContext,
  type BrandingValue,
  type CompanyBranding,
  type Workspace,
} from './branding-context';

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
    enabled: !isSharedHost(),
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

  return (
    <BrandingContext.Provider value={value}>
      <ThemeProvider
        {...(company?.brand_color ? { branding: { primaryColor: company.brand_color } } : {})}
      >
        {children}
      </ThemeProvider>
    </BrandingContext.Provider>
  );
}

/** Company logo, or its initial on the brand colour. */
export function CompanyMark({
  company,
  size = 32,
}: {
  company: CompanyBranding | null;
  size?: number;
}) {
  if (company?.logo_url) {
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
      style={{ width: size, height: size }}
      className="grid place-items-center rounded-md bg-brand font-bold text-brand-contrast"
    >
      {(company?.name ?? 'U').charAt(0).toUpperCase()}
    </span>
  );
}
