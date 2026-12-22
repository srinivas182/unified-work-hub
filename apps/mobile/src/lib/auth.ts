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
