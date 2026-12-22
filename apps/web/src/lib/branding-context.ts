import { createContext, useContext } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

/** Public branding of a company, as the API returns it. */
export interface CompanyBranding {
  id: string;
  name: string;
  brand_color: string | null;
  logo_url: string | null;
  wording: Record<string, string>;
}

export interface CompanyAddress {
  id: string;
  host: string;
  kind: 'platform' | 'custom';
  is_primary: boolean;
  status: 'pending' | 'active' | 'failed';
  dns_records: { type: string; name: string; value: string; purpose: string }[];
  failure_reason: string | null;
  last_checked_at: string | null;
}

export interface Company extends CompanyBranding {
  legal_name: string | null;
  archived: boolean;
  addresses: CompanyAddress[];
}

export interface Workspace {
  name: string;
  slug: string;
  company: CompanyBranding | null;
}

export interface BrandingValue {
  workspaceName: string | undefined;
  /** The company whose branding is shown: chosen in the switcher, else this address's company. */
  company: CompanyBranding | null;
  setActiveCompany: (company: CompanyBranding) => void;
  wording: Record<string, string>;
}

export const BrandingContext = createContext<BrandingValue>({
  workspaceName: undefined,
  company: null,
  setActiveCompany: () => undefined,
  wording: {},
});

export function useBranding(): BrandingValue {
  return useContext(BrandingContext);
}

/** Companies the signed-in person can see, with branding and addresses. */
export function useCompanies() {
  return useQuery({
    queryKey: ['companies'],
    queryFn: async () =>
      unwrap(await api.GET('/companies')) as unknown as {
        data: Company[];
        wording_terms: Record<string, string>;
        wording_presets?: Record<string, { name: string; terms: Record<string, string> }>;
      },
  });
}
