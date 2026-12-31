import { afterEach, describe, expect, it, vi } from 'vitest';
import { hostCandidates, receiveEmail, slugFor, type IncomingEmail } from './email';
import { computeSignature } from './request-signature';
import type { Env } from './router';

const group = '0190f5a8-0000-7000-8000-000000000001';

function env(): Env {
  return {
    PLATFORM_DOMAIN: 'uwh.example',
    EDGE_KEY: 'uwh-test-vector-key-0123456789abcdef',
    ROUTES: {
      get: async (key: string) =>
        key === 'gatsheni.uwh.example' ? ({ cell: 'za-1', group } as never) : null,
    } as unknown as KVNamespace,
    CELLS: JSON.stringify({ 'za-1': 'https://za-1.cells.example' }),
    DEFAULT_CELL: 'za-1',
    CONTROL_PLANE_ORIGIN: 'https://control.example',
    WEB_ORIGIN: 'https://web.example',
  };
}

function email(to: string, raw = 'From: a@b.c\r\n\r\nHi', size?: number) {
  const rejected: string[] = [];
  const message: IncomingEmail = {
    to,
    raw: new Response(raw).body as ReadableStream<Uint8Array>,
    rawSize: size ?? raw.length,
    setReject: (reason: string) => rejected.push(reason),
  };
  return { message, rejected };
}

afterEach(() => vi.unstubAllGlobals());

describe('request signature', () => {
  it('matches the PHP implementation (shared test vector)', async () => {
    await expect(
      computeSignature(
        'POST',
        '/internal/v1/inbox/inbound',
        new TextEncoder().encode('From: a@b.c\r\n\r\nHi'),
        1893456000,
        '0123456789abcdef0123456789abcdef',
        'uwh-test-vector-key-0123456789abcdef',
      ),
    ).resolves.toBe('a8bda9f01758aa5155e062e02b940b88df3d55bb23254708d435830db81a3e40');
  });
});

describe('forwarding addresses', () => {
  it('reads the workspace from the address', () => {
    expect(slugFor('Gatsheni.k7p2x9q4m1ab@in.uwh.example', 'uwh.example')).toBe('gatsheni');
    expect(slugFor('gatsheni.short@in.uwh.example', 'uwh.example')).toBeNull();
    expect(slugFor('gatsheni.k7p2x9q4m1ab@uwh.example', 'uwh.example')).toBeNull();
  });

  it('finds the workspace from a readable address too (57D)', async () => {
    expect(hostCandidates('ekasi-it-solutions-support@in.uwh.example', 'uwh.example')).toEqual([
      'ekasi-it-solutions-support',
      'ekasi-it-solutions',
      'ekasi-it',
      'ekasi',
    ]);
    expect(hostCandidates('Gatsheni.k7p2x9q4m1ab@in.uwh.example', 'uwh.example')).toEqual([
      'gatsheni',
    ]);
    expect(hostCandidates('-bad@in.uwh.example', 'uwh.example')).toEqual([]);
    expect(hostCandidates('gatsheni@uwh.example', 'uwh.example')).toEqual([]);
    const seen: string[] = [];
    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: URL) => {
        seen.push(String(url));
        return new Response(null, { status: 202 });
      }),
    );
    for (const to of [
      'gatsheni@in.uwh.example',
      'gatsheni-2@in.uwh.example',
      'gatsheni-support@in.uwh.example',
    ]) {
      const { message, rejected } = email(to);
      await receiveEmail(message, env());
      expect(rejected).toEqual([]);
    }
    expect(seen).toHaveLength(3);
    const { message, rejected } = email('nobody-here@in.uwh.example');
    await receiveEmail(message, env());
    expect(rejected).toEqual(['Unknown address.']);
  });

  it('posts the raw email, signed, to the workspace cell', async () => {
    const seen: Request[] = [];
    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: URL, init: RequestInit) => {
        seen.push(new Request(url, init));
        return new Response(null, { status: 202 });
      }),
    );
    const { message, rejected } = email('gatsheni.k7p2x9q4m1ab@in.uwh.example');
    await receiveEmail(message, env(), () => 1893456000000);

    expect(rejected).toEqual([]);
    const request = seen[0]!;
    expect(request.url).toBe('https://za-1.cells.example/internal/v1/inbox/inbound');
    expect(request.headers.get('X-UWH-Key-Id')).toBe('edge');
    expect(request.headers.get('X-UWH-Mail-To')).toBe('gatsheni.k7p2x9q4m1ab@in.uwh.example');
    const expected = await computeSignature(
      'POST',
      '/internal/v1/inbox/inbound',
      new TextEncoder().encode('From: a@b.c\r\n\r\nHi'),
      1893456000,
      request.headers.get('X-UWH-Nonce')!,
      'uwh-test-vector-key-0123456789abcdef',
    );
    expect(request.headers.get('X-UWH-Signature')).toBe(expected);
  });

  it('bounces unknown, paused and oversized email; throws when the cell is down', async () => {
    let status = 404;
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(null, { status })),
    );
    const unknown = email('nobody.k7p2x9q4m1ab@in.uwh.example');
    await receiveEmail(unknown.message, env());
    expect(unknown.rejected).toEqual(['Unknown address.']);

    const paused = email('gatsheni.k7p2x9q4m1ab@in.uwh.example');
    status = 410;
    await receiveEmail(paused.message, env());
    expect(paused.rejected).toEqual(['This address is not receiving email.']);

    const big = email('gatsheni.k7p2x9q4m1ab@in.uwh.example', 'x', 26 * 1024 * 1024);
    await receiveEmail(big.message, env());
    expect(big.rejected[0]).toContain('too large');

    status = 503;
    await expect(
      receiveEmail(email('gatsheni.k7p2x9q4m1ab@in.uwh.example').message, env()),
    ).rejects.toThrow('retry');
  });
});
