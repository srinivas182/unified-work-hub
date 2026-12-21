import type { ApiClient } from '@uwh/api-client';

/** Public branding of a company (GET /workspace, GET /companies). */
export interface CompanyBranding {
  id: string;
  name: string;
  brand_color: string | null;
  logo_url: string | null;
  wording: Record<string, string>;
}

/** The company this workspace address shows before sign-in. */
export async function workspaceBranding(
  api: ApiClient,
): Promise<{ name: string; company: CompanyBranding | null } | null> {
  const { data } = await api.GET('/workspace').catch(() => ({ data: undefined }));
  if (!data) return null;
  return (data as unknown as { data: { name: string; company: CompanyBranding | null } }).data;
}

/** Companies the signed-in person can see (archived ones left out). */
export async function companies(api: ApiClient): Promise<CompanyBranding[]> {
  const { data } = await api.GET('/companies').catch(() => ({ data: undefined }));
  if (!data) return [];
  return (data as unknown as { data: (CompanyBranding & { archived: boolean })[] }).data.filter(
    (c) => !c.archived,
  );
}
