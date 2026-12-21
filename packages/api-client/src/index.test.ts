import { describe, expect, it } from 'vitest';
import { createApiClient } from './index';

describe('createApiClient', () => {
  it('sends auth and company headers and parses the typed response', async () => {
    let seen: Request | undefined;
    const client = createApiClient({
      baseUrl: 'https://example.test/api/v1',
      getToken: () => 'token-123',
      getCompanyId: () => 'company-1',
      fetch: async (input: RequestInfo | URL) => {
        seen = input as Request;
        return new Response(
          JSON.stringify({ status: 'ok', version: 'test', checks: { database: 'ok' } }),
          {
            headers: { 'Content-Type': 'application/json' },
          },
        );
      },
    });
    const { data } = await client.GET('/health');
    expect(data?.status).toBe('ok');
    expect(seen?.headers.get('Authorization')).toBe('Bearer token-123');
    expect(seen?.headers.get('X-Company-Id')).toBe('company-1');
  });

  it('fetches the CSRF cookie once and sends the token on changing requests', async () => {
    let cookie = '';
    const calls: string[] = [];
    let seen: Request | undefined;
    const client = createApiClient({
      baseUrl: 'https://example.test/api/v1',
      csrf: { cookieUrl: 'https://example.test/sanctum/csrf-cookie', readCookie: () => cookie },
      fetch: async (input: RequestInfo | URL) => {
        const url =
          typeof input === 'string' ? input : input instanceof URL ? input.href : input.url;
        calls.push(url);
        if (url.endsWith('/sanctum/csrf-cookie')) {
          cookie = 'token%3D';
          return new Response(null, { status: 204 });
        }
        seen = input as Request;
        return new Response(JSON.stringify({ status: 'signed_out' }), {
          headers: { 'Content-Type': 'application/json' },
        });
      },
    });

    await client.POST('/auth/sign-out');
    await client.POST('/auth/sign-out');

    expect(calls.filter((c) => c.endsWith('/sanctum/csrf-cookie'))).toHaveLength(1);
    expect(seen?.headers.get('X-XSRF-TOKEN')).toBe('token%3D');
  });
});
