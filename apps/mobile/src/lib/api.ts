import Constants from 'expo-constants';
import { createApiClient, type ApiClient } from '@uwh/api-client';
import { Session, type Tokens } from './session';

interface Extra {
  platformDomain?: string;
  apiScheme?: string;
  apiPort?: number;
}

const extra = (Constants.expoConfig?.extra ?? {}) as Extra;

export const platformDomain = extra.platformDomain ?? 'unifiedworkhub.app';

export function baseUrlFor(host: string): string {
  const scheme = extra.apiScheme ?? 'https';
  const port = extra.apiPort ? `:${extra.apiPort}` : '';
  return `${scheme}://${host}${port}/api/v1`;
}

export const session = new Session();

/**
 * API client for one workspace. Sends the access token, and when it has
 * expired, swaps the refresh token for a new pair once and retries.
 */
export function clientFor(
  host: string,
  store: Session = session,
  baseFetch: typeof fetch = (...args) => globalThis.fetch(...args),
): ApiClient {
  const baseUrl = baseUrlFor(host);
  let refreshing: Promise<boolean> | undefined;

  async function refresh(): Promise<boolean> {
    const refreshToken = await store.refreshToken();
    if (!refreshToken) return false;
    const response = await baseFetch(`${baseUrl}/auth/mobile/refresh`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ refresh_token: refreshToken }),
    });
    if (!response.ok) {
      await store.clearTokens();
      return false;
    }
    const body = (await response.json()) as { tokens: Tokens };
    await store.saveTokens(body.tokens);
    return true;
  }

  const authorisedFetch = async (request: Request): Promise<Response> => {
    const retry = request.clone();
    const token = await store.accessToken();
    if (token) request.headers.set('Authorization', `Bearer ${token}`);
    const response = await baseFetch(request);
    if (response.status !== 401 || !token) return response;

    refreshing ??= refresh().finally(() => {
      refreshing = undefined;
    });
    if (!(await refreshing)) return response;

    const fresh = await store.accessToken();
    if (fresh) retry.headers.set('Authorization', `Bearer ${fresh}`);
    return baseFetch(retry);
  };

  return createApiClient({ baseUrl, fetch: authorisedFetch as typeof fetch });
}
