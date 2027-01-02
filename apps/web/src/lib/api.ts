import { asProblem, createApiClient, type ApiProblem } from '@uwh/api-client';
import { useQuery } from '@tanstack/react-query';
import { currentViewAs, useViewAs, withViewAs } from './viewAs';
import { endTiming, startTiming } from './speed';
import { askToConfirm } from './confirmItIsYou';

// Absolute URL: the browser's own origin unless the API lives elsewhere (VITE_API_URL).
export const apiOrigin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';

/**
 * Single API client for the web app. The web app is served from each
 * workspace's own address and uses same-origin cookie sessions with CSRF
 * protection (ADR-0014), so no bearer token is attached.
 */
export const api = createApiClient({
  baseUrl: `${apiOrigin}/api/v1`,
  csrf: { cookieUrl: `${apiOrigin}/sanctum/csrf-cookie` },
  // Risky actions ask "confirm it's you", then go through (Sprint 54A-2).
  onConfirmItIsYou: askToConfirm,
});

// How fast the server answers, for the speed panel (lib/speed). Stays in this tab.
api.use({
  onRequest({ request }) {
    startTiming(request);
    return undefined;
  },
  onResponse({ request }) {
    endTiming(request);
    return undefined;
  },
});

// While seeing the app as someone else, nothing can be changed (lib/viewAs).
api.use({
  onRequest({ request }) {
    const viewAs = currentViewAs();
    if (!viewAs || request.method === 'GET' || request.url.includes('/auth/sign-out'))
      return undefined;
    return new Response(
      JSON.stringify({
        type: 'https://docs.unifiedworkhub.app/problems/viewing-as',
        title: 'Changes are off',
        status: 409,
        detail: `You’re seeing the app as ${viewAs.name}. Stop to make changes.`,
      }),
      { status: 409, headers: { 'Content-Type': 'application/problem+json' } },
    );
  },
});

/** True on the shared address (`app.<platform domain>`): sign-up and "find my workspace". */
export function isSharedHost(hostname: string = window.location.hostname): boolean {
  return hostname.startsWith('app.');
}

/** Throws the API's problem details so forms can show them. */
export function unwrap<T>(result: { data?: T; error?: unknown; response: Response }): T {
  if (result.error !== undefined || result.data === undefined) {
    throw (
      asProblem(result.error) ??
      ({
        type: 'about:blank',
        title: 'Something went wrong',
        status: result.response.status,
        detail: 'Please try again.',
      } satisfies ApiProblem)
    );
  }
  return result.data;
}

/** API health, used by the status indicator. Never throws into the UI. */
export function useApiHealth() {
  return useQuery({
    queryKey: ['health'],
    queryFn: async () => unwrap(await api.GET('/health')),
    retry: false,
    refetchInterval: 60_000,
  });
}

export interface Me {
  user: {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
    email_verified: boolean;
    two_factor_enabled: boolean;
  };
  workspace: {
    name: string;
    host: string;
    companies: { id: string; name: string }[];
    /** Sprint 48: setup (sample information only), ready or live. */
    stage?: 'setup' | 'ready' | 'live';
  } | null;
  memberships: {
    company_id: string | null;
    role: string;
    role_id?: string | null;
    role_name?: string;
  }[];
  /** What the person may do (ADR-0020). Screens hide what they can't; the API still checks. */
  permissions?: {
    owner: boolean;
    group: string[];
    companies: Record<string, string[]>;
    guest_company_ids: string[];
  };
  /** Optional modules each company has switched off (ADR-0065). */
  modules_off?: Record<string, string[]>;
  modules_locked?: Record<string, { package: string | null; trial_days: number; can_try: boolean }>;
  /** The free trial while it lasts (Sprint 29B). */
  trial?: { package: string; ends_on: string; days_left: number } | null;
  /** Our support on WhatsApp, for the help menu (Sprint 30B). */
  help?: { whatsapp: { number: string; hours: string } | null };
  /** A demo hub from the website, not kept yet (Sprint 30A). */
  demo?: boolean;
  /** past_due when this month's payment didn't go through (Sprint 29C). */
  package_status?: 'trial' | 'active' | 'past_due' | 'cancelled' | null;
  /** When two-step sign-in must be set up by, if the group requires it. */
  two_factor_due_at?: string | null;
  /** A test server (fixed two-step code 123456, Settings → Test emails). */
  test_server?: boolean;
  /** Sprint 54B: today's email cap was reached. */
  sending_paused?: boolean;
}

declare global {
  interface Window {
    /** Started by index.html while the code downloads (Sprint 26D). */
    __uwhMe?: Promise<{ data?: Me } | null>;
  }
}

/** The early answer to "who's signed in", used once, only if it succeeded. */
async function earlyMe(): Promise<Me | null> {
  const early = typeof window !== 'undefined' ? window.__uwhMe : undefined;
  if (!early) return null;
  window.__uwhMe = undefined;
  return (await early)?.data ?? null;
}

/** The signed-in person. A 401 means "not signed in" and is not retried. */
export function useMe() {
  const query = useQuery({
    queryKey: ['me'],
    queryFn: async () => (await earlyMe()) ?? (unwrap(await api.GET('/me')).data as unknown as Me),
    retry: false,
    staleTime: 60_000,
  });
  const viewAs = useViewAs();
  return viewAs ? { ...query, data: withViewAs(query.data, viewAs) } : query;
}
