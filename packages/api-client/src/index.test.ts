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
});
