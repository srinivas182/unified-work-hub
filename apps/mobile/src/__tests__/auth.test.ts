import { clientFor } from '@/lib/api';
import { completeTwoFactor, signIn, signInWithProvider } from '@/lib/auth';
import { Session, type KeyValueStore } from '@/lib/session';
import { normaliseWorkspace } from '@/lib/workspace';

jest.mock('expo-secure-store', () => ({}));
jest.mock('expo-crypto', () => ({ randomUUID: () => '11111111-2222-3333-4444-555555555555' }));

function memoryStore(): KeyValueStore & { data: Map<string, string> } {
  const data = new Map<string, string>();
  return {
    data,
    get: async (k) => data.get(k) ?? null,
    set: async (k, v) => void data.set(k, v),
    remove: async (k) => void data.delete(k),
  };
}

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

const tokens = (n: number) => ({
  access_token: `access-${n}`,
  refresh_token: `refresh-${n}`,
  expires_in: 900,
});

describe('workspace address', () => {
  it.each([
    ['Ekasi-IT-Solutions', 'ekasi-it-solutions.uwh.localhost'],
    ['https://work.ekasi.co.za/sign-in', 'work.ekasi.co.za'],
    ['ekasi.uwh.localhost', 'ekasi.uwh.localhost'],
    ['not a workspace!', null],
    ['', null],
  ])('%s -> %s', (input, expected) => {
    expect(normaliseWorkspace(input, 'uwh.localhost')).toBe(expected);
  });
});

describe('mobile sign-in', () => {
  it('keeps tokens in secure storage after the two-step code', async () => {
    const store = memoryStore();
    const session = new Session(store);
    const calls: string[] = [];
    const api = clientFor('ekasi.uwh.localhost', session, async (input) => {
      const request = input as Request;
      calls.push(new URL(request.url).pathname);
      if (request.url.endsWith('/auth/mobile/sign-in')) {
        const body = (await request.json()) as { device_id: string };
        expect(body.device_id.length).toBeGreaterThanOrEqual(32);
        return json({ status: 'two_factor_required', challenge_token: 'challenge' });
      }
      return json({ status: 'signed_in', tokens: tokens(1) });
    });

    const result = await signIn(api, session, 'muzi@example.co.za', 'a long passphrase');
    expect(result).toEqual({ status: 'two_factor_required', challengeToken: 'challenge' });
    expect(await session.accessToken()).toBeNull();

    await completeTwoFactor(api, session, 'challenge', '123456');
    expect(await session.accessToken()).toBe('access-1');
    expect(await session.refreshToken()).toBe('refresh-1');
  });

  it('throws the API’s problem details', async () => {
    const session = new Session(memoryStore());
    const api = clientFor('ekasi.uwh.localhost', session, async () =>
      json(
        {
          type: 'x/sign-in-failed',
          title: 'Sign-in didn’t work',
          status: 422,
          detail: 'No match.',
        },
        422,
      ),
    );

    await expect(signIn(api, session, 'a@b.co', 'x')).rejects.toMatchObject({
      status: 422,
      detail: 'No match.',
    });
  });

  it('renews an expired access token once and retries', async () => {
    const store = memoryStore();
    const session = new Session(store);
    await session.saveTokens(tokens(1));
    const seen: string[] = [];
    const api = clientFor('ekasi.uwh.localhost', session, async (input, init) => {
      const url = typeof input === 'string' ? input : (input as Request).url;
      if (url.endsWith('/auth/mobile/refresh')) {
        expect(JSON.parse(String(init?.body))).toEqual({ refresh_token: 'refresh-1' });
        return json({ tokens: tokens(2) });
      }
      const auth = (input as Request).headers.get('Authorization');
      seen.push(auth ?? '');
      return auth === 'Bearer access-2'
        ? json({ data: { user: { name: 'Muzi' } } })
        : json({ title: 'Please sign in', status: 401 }, 401);
    });

    const { data } = await api.GET('/me');

    expect(data).toBeDefined();
    expect(seen).toEqual(['Bearer access-1', 'Bearer access-2']);
    expect(await session.refreshToken()).toBe('refresh-2');
  });

  it('forgets the tokens when renewal fails', async () => {
    const store = memoryStore();
    const session = new Session(store);
    await session.saveTokens(tokens(1));
    const api = clientFor('ekasi.uwh.localhost', session, async (input) => {
      const url = typeof input === 'string' ? input : (input as Request).url;
      return url.endsWith('/auth/mobile/refresh')
        ? json({ status: 401 }, 401)
        : json({ status: 401 }, 401);
    });

    const { response } = await api.GET('/me');

    expect(response.status).toBe(401);
    expect(await session.accessToken()).toBeNull();
  });
});

describe('sign in with Google or Microsoft', () => {
  it('opens the browser, swaps the code that comes back for tokens', async () => {
    const store = memoryStore();
    const session = new Session(store);
    const api = clientFor('ekasi.uwh.localhost', session, async (input) => {
      const request = input as Request;
      if (request.url.endsWith('/auth/social/google/start')) {
        expect(await request.json()).toEqual({ client: 'phone' });
        return json({ data: { url: 'https://accounts.google.com/o/oauth2/v2/auth?state=x' } });
      }
      if (request.url.endsWith('/auth/mobile/handoff')) {
        expect(((await request.json()) as { code: string }).code).toBe('one-time');
        return json({ status: 'signed_in', tokens: tokens(2) });
      }
      return json({}, 404);
    });

    const opened: string[] = [];
    const result = await signInWithProvider(api, session, 'google', async (url, back) => {
      opened.push(url, back);
      return 'unifiedworkhub://sign-in?code=one-time&host=ekasi.uwh.localhost';
    });

    expect(result).toEqual({ status: 'signed_in' });
    expect(opened).toEqual([
      'https://accounts.google.com/o/oauth2/v2/auth?state=x',
      'unifiedworkhub://sign-in',
    ]);
    expect(await session.accessToken()).toBe('access-2');
  });

  it('returns nothing when the browser is closed, and explains a no-match plainly', async () => {
    const session = new Session(memoryStore());
    const api = clientFor('ekasi.uwh.localhost', session, async () =>
      json({ data: { url: 'https://login.microsoftonline.com/x' } }),
    );
    expect(await signInWithProvider(api, session, 'microsoft', async () => null)).toBeNull();
    await expect(
      signInWithProvider(
        api,
        session,
        'microsoft',
        async () => 'unifiedworkhub://sign-in?social=no-match',
      ),
    ).rejects.toMatchObject({ detail: expect.stringContaining('connect it on the web') });
  });
});
