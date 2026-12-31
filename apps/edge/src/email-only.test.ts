import { afterEach, describe, expect, it, vi } from 'vitest';
import worker, { singleCellEnv } from './email-only';
import type { IncomingEmail } from './email';

const env = {
  PLATFORM_DOMAIN: 'unifiedworkhub.co.za',
  EDGE_KEY: 'uwh-test-vector-key-0123456789abcdef',
  CELL_ORIGIN: 'https://app.unifiedworkhub.co.za',
};

function email(to: string) {
  const rejected: string[] = [];
  const message: IncomingEmail = {
    to,
    raw: new Response('From: a@b.c\r\n\r\nHi').body as ReadableStream<Uint8Array>,
    rawSize: 21,
    setReject: (r) => rejected.push(r),
  };
  return { message, rejected };
}

afterEach(() => vi.unstubAllGlobals());

describe('email-only worker (test server)', () => {
  it('signs the email and posts it to the one server, naming the address it was sent to', async () => {
    const fetchMock = vi.fn(async () => new Response('{}', { status: 202 }));
    vi.stubGlobal('fetch', fetchMock);
    const { message, rejected } = email('gatsheni-holdings.2w5txghvbwn4@in.unifiedworkhub.co.za');
    await worker.email(message, env);
    expect(rejected).toEqual([]);
    const [url, init] = fetchMock.mock.calls[0] as unknown as [URL, RequestInit];
    expect(String(url)).toBe('https://app.unifiedworkhub.co.za/internal/v1/inbox/inbound');
    const headers = init.headers as Record<string, string>;
    expect(headers['X-UWH-Mail-To']).toBe('gatsheni-holdings.2w5txghvbwn4@in.unifiedworkhub.co.za');
    expect(Object.keys(headers).some((h) => h.toLowerCase().includes('signature'))).toBe(true);
  });

  // A plain word like gatsheni-holdings@ is a readable address now (57D): the server decides.
  it('bounces addresses that aren’t ours or have the wrong shape, without calling the server', async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    for (const to of [
      'someone@gmail.com',
      'not_valid!@in.unifiedworkhub.co.za',
      'gatsheni.SHORT@in.unifiedworkhub.co.za',
    ]) {
      const { message, rejected } = email(to);
      await worker.email(message, env);
      expect(rejected).toEqual(['Unknown address.']);
    }
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('bounces when the server doesn’t know the mailbox', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response('{}', { status: 404 })),
    );
    const { message, rejected } = email('gatsheni-holdings.aaaaaaaaaaaa@in.unifiedworkhub.co.za');
    await worker.email(message, env);
    expect(rejected).toEqual(['Unknown address.']);
  });

  it('refuses a server address that isn’t https', () => {
    expect(() =>
      singleCellEnv({ ...env, CELL_ORIGIN: 'http://app.unifiedworkhub.co.za' }),
    ).toThrow();
  });
});
