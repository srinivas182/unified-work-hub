import { forgetOffline } from './offline';
import Constants from 'expo-constants';
import { asProblem, type ApiClient, type ApiProblem } from '@uwh/api-client';
import type { Session, Tokens } from './session';

export type SignInResult =
  | { status: 'signed_in' | 'two_factor_setup_required' }
  | { status: 'two_factor_required'; challengeToken: string };

function problem(error: unknown, status: number): ApiProblem {
  return (
    asProblem(error) ?? {
      type: 'about:blank',
      title: 'Something went wrong',
      status,
      detail: 'Check your connection and try again.',
    }
  );
}

async function device(session: Session) {
  return {
    device_name: Constants.deviceName ?? 'Phone',
    device_id: await session.deviceId(),
  };
}

/** Password step. Saves tokens unless a two-step code is needed. Throws problem details. */
export async function signIn(
  api: ApiClient,
  session: Session,
  identifier: string,
  password: string,
): Promise<SignInResult> {
  const { data, error, response } = await api.POST('/auth/mobile/sign-in', {
    body: { identifier, password, ...(await device(session)) },
  });
  if (error || !data) throw problem(error, response.status);
  const body = data as unknown as { status: string; challenge_token?: string; tokens?: Tokens };

  if (body.status === 'two_factor_required' && body.challenge_token) {
    return { status: 'two_factor_required', challengeToken: body.challenge_token };
  }
  if (body.tokens) await session.saveTokens(body.tokens);
  return {
    status: body.status === 'two_factor_setup_required' ? 'two_factor_setup_required' : 'signed_in',
  };
}

export type Provider = 'google' | 'microsoft';

/** Google or Microsoft sign-in switched on for this workspace (ADR-0039). */
export async function socialProviders(api: ApiClient): Promise<Provider[]> {
  const { data } = await api.GET('/auth/options');
  return (
    (data as unknown as { data?: { providers?: Provider[] } } | undefined)?.data?.providers ?? []
  ).filter((p) => p === 'google' || p === 'microsoft');
}

/**
 * Signs in with Google or Microsoft in the phone's browser. The workspace sends
 * the browser back to the app with a one-time code, swapped here for tokens.
 * Returns null when the person closed the browser.
 */
export async function signInWithProvider(
  api: ApiClient,
  session: Session,
  provider: Provider,
  openBrowser: (url: string, returnUrl: string) => Promise<string | null>,
): Promise<SignInResult | null> {
  const start = await api.POST('/auth/social/{provider}/start', {
    params: { path: { provider } },
    body: { client: 'phone' },
  });
  if (start.error || !start.data) throw problem(start.error, start.response.status);
  const url = (start.data as unknown as { data: { url: string } }).data.url;
  const back = await openBrowser(url, 'unifiedworkhub://sign-in');
  if (!back) return null;

  const params = new URL(back.replace('unifiedworkhub://', 'https://app.invalid/')).searchParams;
  const code = params.get('code');
  if (!code) {
    throw {
      type: 'about:blank',
      title: 'Sign-in didn’t work',
      status: 422,
      detail:
        params.get('social') === 'no-match'
          ? 'We couldn’t sign you in with that account here. Sign in with your email and password, then connect it on the web under Security.'
          : 'That didn’t work. Please try again.',
    } satisfies ApiProblem;
  }

  const { data, error, response } = await api.POST('/auth/mobile/handoff', {
    body: { code, ...(await device(session)) },
  });
  if (error || !data) throw problem(error, response.status);
  const body = data as unknown as { status: string; challenge_token?: string; tokens?: Tokens };
  if (body.status === 'two_factor_required' && body.challenge_token) {
    return { status: 'two_factor_required', challengeToken: body.challenge_token };
  }
  if (body.tokens) await session.saveTokens(body.tokens);
  return {
    status: body.status === 'two_factor_setup_required' ? 'two_factor_setup_required' : 'signed_in',
  };
}

/** Code step. Saves tokens. Throws problem details. */
export async function completeTwoFactor(
  api: ApiClient,
  session: Session,
  challengeToken: string,
  code: string,
): Promise<void> {
  const { data, error, response } = await api.POST('/auth/mobile/two-factor-challenge', {
    body: { challenge_token: challengeToken, code, ...(await device(session)) },
  });
  if (error || !data) throw problem(error, response.status);
  await session.saveTokens((data as unknown as { tokens: Tokens }).tokens);
}

export async function signOut(api: ApiClient, session: Session): Promise<void> {
  await api.POST('/auth/mobile/sign-out').catch(() => undefined);
  await session.clearTokens();
  await forgetOffline().catch(() => undefined);
}
