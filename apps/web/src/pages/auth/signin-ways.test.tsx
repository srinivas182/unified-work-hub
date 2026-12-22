import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SignInContinuePage, SignInPage } from './SignInPage';
import { api } from '../../lib/api';
import { currentViewAs, startViewAs, stopViewAs } from '../../lib/viewAs';

afterEach(() => {
  vi.unstubAllGlobals();
  stopViewAs();
});

describe('other ways to sign in', () => {
  it('shows Google, Microsoft and passkey buttons when the workspace has them', async () => {
    vi.stubGlobal('PublicKeyCredential', function PublicKeyCredential() {});
    Object.defineProperty(navigator, 'credentials', { value: {}, configurable: true });
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, origin: 'http://localhost:3000' });
    const seen = mockApi({
      'GET /auth/options': () =>
        json({ data: { providers: ['google', 'microsoft'], passkeys: true } }),
      'POST /auth/social/google/start': () =>
        json({ data: { url: 'https://accounts.google.com/o/oauth2/v2/auth?x=1' } }),
    });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in');

    expect(await screen.findByRole('button', { name: /Continue with Microsoft/ })).toBeTruthy();
    expect(screen.getByRole('button', { name: /Sign in with a passkey/ })).toBeTruthy();
    await userEvent.click(screen.getByRole('button', { name: /Continue with Google/ }));
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith('https://accounts.google.com/o/oauth2/v2/auth?x=1'),
    );
    expect(seen.some((r) => r.url.endsWith('/auth/social/google/start'))).toBe(true);
  });

  it('explains a failed Google sign-in without saying whether an account exists', async () => {
    mockApi({
      'GET /auth/options': () => json({ data: { providers: ['google'], passkeys: false } }),
    });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in?social=no-match');
    expect(await screen.findByText(/couldn’t sign you in with that account here/)).toBeTruthy();
  });

  it('finishes signing in with the one-time code, or asks for the two-step code', async () => {
    mockApi({ 'POST /auth/handoff': () => json({ status: 'two_factor_required' }) });
    const { router } = renderRoutes(
      [at('/sign-in/continue', <SignInContinuePage />), at('/sign-in', <p>Code step</p>)],
      '/sign-in/continue?code=abc',
    );
    await waitFor(() => expect(router.state.location.pathname).toBe('/sign-in'));
    expect(router.state.location.state).toEqual({ step: 'code' });
  });
});

describe('seeing the app as someone else', () => {
  it('blocks every change while on, and lets reading through', async () => {
    mockApi({
      'GET /me': () => json({ data: { user: { id: 'u1' } } }),
      'POST /jobs': () => json({ data: { id: 'j1' } }, 201),
    });
    startViewAs({
      name: 'Thandi',
      kind: 'person',
      permissions: { owner: false, group: [], companies: {}, guest_company_ids: [] },
    });
    expect(currentViewAs()?.name).toBe('Thandi');

    const blocked = await api.POST('/jobs', { body: {} as never });
    expect(blocked.response.status).toBe(409);
    expect((blocked.error as unknown as { detail: string }).detail).toContain('Thandi');

    const read = await api.GET('/me');
    expect(read.response.status).toBe(200);
  });
});
