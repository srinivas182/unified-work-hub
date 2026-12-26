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

  it('asks the person to confirm it’s them, then sends the request once more', async () => {
    const bodies: string[] = [];
    let confirmed = false;
    const problem = {
      type: 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you',
      title: 'Confirm it’s you',
      status: 403,
    };
    const client = createApiClient({
      baseUrl: 'https://example.test/api/v1',
      onConfirmItIsYou: async () => {
        confirmed = true;
        return true;
      },
      fetch: async (input: RequestInfo | URL) => {
        bodies.push(await (input as Request).text());
        return confirmed
          ? new Response(JSON.stringify({ status: 'ok' }), {
              headers: { 'Content-Type': 'application/json' },
            })
          : new Response(JSON.stringify(problem), {
              status: 403,
              headers: { 'Content-Type': 'application/problem+json' },
            });
      },
    });
    const { response } = await client.POST('/auth/sign-out' as never, { body: { a: 1 } } as never);
    expect(response.status).toBe(200);
    expect(bodies).toEqual(['{"a":1}', '{"a":1}']);
  });

  it('returns the original answer when the person cancels', async () => {
    let calls = 0;
    const client = createApiClient({
      baseUrl: 'https://example.test/api/v1',
      onConfirmItIsYou: async () => false,
      fetch: async () => {
        calls++;
        return new Response(
          JSON.stringify({ type: 'x/confirm-it-is-you', title: 'Confirm it’s you', status: 403 }),
          { status: 403, headers: { 'Content-Type': 'application/problem+json' } },
        );
      },
    });
    const { response } = await client.POST('/auth/sign-out' as never, {} as never);
    expect(response.status).toBe(403);
    expect(calls).toBe(1);
  });
});
