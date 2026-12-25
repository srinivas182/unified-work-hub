import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, fireEvent } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SignInPage } from './SignInPage';
import { CompanySignInCard } from '../settings/CompanySignInCard';

afterEach(() => vi.unstubAllGlobals());

describe('company sign-in (single sign-on)', () => {
  it('shows the company button, and offers it when a work email is typed', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, origin: 'http://localhost:3000' });
    let started: Record<string, unknown> | null = null;
    mockApi({
      'GET /auth/options': () =>
        json({ data: { providers: [], passkeys: false, sso: 'Ekasi staff sign-in' } }),
      'POST /auth/sso/check': () =>
        json({ data: { sso: true, required: true, label: 'Ekasi staff sign-in' } }),
      'POST /auth/sso/start': async (r) => {
        started = (await r.json()) as Record<string, unknown>;
        return json({
          data: { url: 'https://login.microsoftonline.com/t/oauth2/v2.0/authorize?x=1' },
        });
      },
    });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in');
    expect(
      await screen.findByRole('button', { name: /Sign in with Ekasi staff sign-in/ }),
    ).toBeTruthy();
    const email = screen.getByLabelText(/Email or cell number/);
    await userEvent.type(email, 'thandi@ekasi.co.za');
    fireEvent.blur(email);
    await userEvent.click(
      await screen.findByRole('button', { name: /Continue with Ekasi staff sign-in/ }),
    );
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith(
        'https://login.microsoftonline.com/t/oauth2/v2.0/authorize?x=1',
      ),
    );
    expect(started).toEqual({ email: 'thandi@ekasi.co.za' });
  });

  it('explains a failed company sign-in in plain words', async () => {
    mockApi({
      'GET /auth/options': () => json({ data: { providers: [], passkeys: false, sso: null } }),
    });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in?sso=not-your-domain');
    expect(await screen.findByText(/isn’t one of your company’s addresses/)).toBeTruthy();
  });

  it('lets the owner set up Microsoft Entra ID and test it', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, origin: 'http://localhost:3000' });
    let saved: Record<string, unknown> | null = null;
    const me = {
      user: { id: 'u1', name: 'Muzi', two_factor_enabled: true },
      workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
      memberships: [],
      permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /me/devices': () => json({ data: { current: null, others: [] } }),
      'GET /group/security': () =>
        json({ data: { require_two_factor: false, two_factor_grace_days: 7 } }),
      'GET /me/passkeys': () => json({ data: [] }),
      'GET /me/social-accounts': () => json({ data: { accounts: [], providers: [] } }),
      'GET /group/sso': () =>
        json({
          data: {
            setting: saved
              ? {
                  kind: 'microsoft',
                  label: 'Microsoft (company account)',
                  issuer: 'https://login.microsoftonline.com/72f9/v2.0',
                  client_id: 'app',
                  has_secret: true,
                  domains: ['ekasi.co.za'],
                  enabled: false,
                  required: false,
                  trust_two_step: true,
                  join_role: null,
                  join_company_id: null,
                  tested_at: null,
                }
              : null,
            redirect_uri: 'https://g/api/v1/auth/sso/callback',
            join_roles: [{ key: 'staff', label: 'Staff' }],
          },
        }),
      'PUT /group/sso': async (r) => {
        saved = (await r.json()) as Record<string, unknown>;
        return json({ data: {} });
      },
      'POST /group/sso/test': () =>
        json({ data: { url: 'https://login.microsoftonline.com/test' } }),
    });
    renderRoutes([at('/settings/security', <CompanySignInCard />)], '/settings/security');
    expect(await screen.findByText('https://g/api/v1/auth/sso/callback')).toBeTruthy();
    await userEvent.type(screen.getByLabelText(/Directory \(tenant\) ID/), '72f9');
    await userEvent.type(screen.getByLabelText(/Client ID/), 'app');
    await userEvent.type(screen.getByLabelText(/Client secret/), 'secret');
    await userEvent.type(screen.getByLabelText(/Email domains/), 'ekasi.co.za');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() =>
      expect(saved).toMatchObject({
        kind: 'microsoft',
        tenant: '72f9',
        client_id: 'app',
        domains: ['ekasi.co.za'],
        enabled: false,
        trust_two_step: true,
        join_role: null,
      }),
    );
    await userEvent.click(await screen.findByRole('button', { name: 'Test company sign-in' }));
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith('https://login.microsoftonline.com/test'),
    );
  });
});
