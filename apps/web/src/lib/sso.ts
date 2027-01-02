import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Company sign-in (single sign-on) with the company's own identity provider (Sprint 45C, ADR-0129). */

export type SsoKind = 'microsoft' | 'google' | 'oidc';

export interface SsoSetting {
  kind: SsoKind;
  label: string;
  issuer: string;
  client_id: string;
  has_secret: boolean;
  domains: string[];
  enabled: boolean;
  required: boolean;
  trust_two_step: boolean;
  join_role: string | null;
  join_company_id: string | null;
  tested_at: string | null;
}

export interface SsoPage {
  setting: SsoSetting | null;
  redirect_uri: string;
  join_roles: { key: string; label: string }[];
}

export function useSso(enabled: boolean) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['group-sso'],
    enabled,
    queryFn: async () => (await getJson<{ data: SsoPage }>('group/sso')).data,
  });
}

/** Where each provider's details come from, in plain steps. */
export const SSO_KINDS: { kind: SsoKind; label: string; steps: string[] }[] = [
  {
    kind: 'microsoft',
    label: 'Microsoft Entra ID',
    steps: [
      'In the Entra admin centre, open App registrations → New registration.',
      'Add the redirect address below as a Web redirect URI.',
      'Copy the Application (client) ID and Directory (tenant) ID, then make a client secret under Certificates & secrets.',
    ],
  },
  {
    kind: 'google',
    label: 'Google Workspace',
    steps: [
      'In Google Cloud console, open APIs & Services → Credentials → Create OAuth client ID (Web application).',
      'Add the redirect address below as an authorised redirect URI.',
      'Copy the client ID and client secret. Only addresses in your Workspace domain can sign in.',
    ],
  },
  {
    kind: 'oidc',
    label: 'Okta, Auth0 or another',
    steps: [
      'Make an OpenID Connect web app in your provider.',
      'Add the redirect address below as a sign-in redirect URI.',
      'Copy the issuer address, client ID and client secret.',
    ],
  },
];
