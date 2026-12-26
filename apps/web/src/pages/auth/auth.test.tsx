import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SignInPage } from './SignInPage';
import { SignUpPage } from './SignUpPage';
import { AcceptInvitationPage } from './AccountPages';
import { PeoplePage } from '../settings/PeoplePage';

afterEach(() => vi.unstubAllGlobals());

const signedIn = {
  user: {
    id: 'u1',
    name: 'Muzi',
    email: 'muzi@example.co.za',
    phone: null,
    email_verified: true,
    two_factor_enabled: true,
  },
};

describe('sign-in', () => {
  it('asks for the two-step code after the password, then goes to My work', async () => {
    const seen = mockApi({
      'POST /auth/sign-in': () => json({ status: 'two_factor_required' }),
      'POST /auth/two-factor-challenge': () => json({ status: 'signed_in', ...signedIn }),
    });
    const { router } = renderRoutes(
      [at('/sign-in', <SignInPage />), at('/', <p>My work</p>)],
      '/sign-in',
    );

    await userEvent.type(screen.getByLabelText('Email or cell number'), 'muzi@example.co.za');
    await userEvent.type(screen.getByLabelText('Password'), 'a long passphrase');
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));

    await userEvent.type(await screen.findByLabelText('6-digit code'), '123456');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    await waitFor(() => expect(router.state.location.pathname).toBe('/'));
    const challenge = seen.find((r) => r.url.endsWith('/two-factor-challenge'));
    expect(challenge?.headers.get('X-XSRF-TOKEN')).toBe('test-token');
  });

  it('shows Cloudflare’s human check when asked, and sends its token with the next try (54A)', async () => {
    const render = vi.fn((_el: HTMLElement, opts: Record<string, unknown>) => {
      (opts.callback as (t: string) => void)('good-token');
      return 'w1';
    });
    window.turnstile = { render, remove: vi.fn() };
    let tries = 0;
    const seen = mockApi({
      'POST /auth/sign-in': () =>
        ++tries === 1
          ? json(
              {
                type: 'https://docs.unifiedworkhub.app/problems/human-check',
                title: 'Quick check first',
                status: 422,
                detail: 'Please tick the box so we know it’s you and not a bot.',
                site_key: '0x4AAAAAAAtest',
              },
              422,
            )
          : json({ status: 'signed_in', ...signedIn }),
    });
    renderRoutes([at('/sign-in', <SignInPage />), at('/', <p>My work</p>)], '/sign-in');
    await userEvent.type(screen.getByLabelText('Email or cell number'), 'muzi@example.co.za');
    await userEvent.type(screen.getByLabelText('Password'), 'a long passphrase');
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));
    expect(await screen.findByText(/quick check that you’re a person/i)).toBeInTheDocument();
    await waitFor(() => expect(render).toHaveBeenCalled());
    expect(render.mock.calls[0]![1]).toMatchObject({ sitekey: '0x4AAAAAAAtest' });
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));
    expect(await screen.findByText('My work')).toBeInTheDocument();
    const posts = seen.filter((r) => r.url.endsWith('/auth/sign-in'));
    expect(await posts[1]!.clone().json()).toMatchObject({ human_check: 'good-token' });
    delete window.turnstile;
  });

  it('shows the API’s message when sign-in fails', async () => {
    mockApi({
      'POST /auth/sign-in': () =>
        json(
          {
            type: 'https://docs.unifiedworkhub.app/problems/sign-in-failed',
            title: 'Sign-in didn’t work',
            status: 422,
            detail:
              'That email or cell number and password don’t match an account in this workspace.',
          },
          422,
        ),
    });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in');

    await userEvent.type(screen.getByLabelText('Email or cell number'), 'x@example.com');
    await userEvent.type(screen.getByLabelText('Password'), 'wrong');
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('don’t match an account');
  });

  it('switches to a recovery code', async () => {
    mockApi({ 'POST /auth/sign-in': () => json({ status: 'two_factor_required' }) });
    renderRoutes([at('/sign-in', <SignInPage />)], '/sign-in');
    await userEvent.type(screen.getByLabelText('Email or cell number'), 'a@b.co');
    await userEvent.type(screen.getByLabelText('Password'), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Continue' }));

    await userEvent.click(
      await screen.findByRole('button', { name: 'I can’t use my authenticator app' }),
    );
    expect(screen.getByLabelText('Recovery code')).toBeInTheDocument();
  });
});

describe('sign-up', () => {
  it('asks about the business first, then says to check email and shows field messages from the API', async () => {
    let attempt = 0;
    let sent: Record<string, unknown> = {};
    mockApi({
      'GET /sign-up/options': () =>
        json({ data: { trial: { on: true, days: 14 }, ways: ['email', 'google'] } }),
      'POST /sign-up': async (req: Request) => {
        sent = (await req.json()) as Record<string, unknown>;
        return ++attempt === 1
          ? json(
              {
                type: 'x/validation',
                title: 'Some details need fixing',
                status: 422,
                errors: { password: ['The given password has appeared in a data leak.'] },
              },
              422,
            )
          : json({ status: 'check_email' }, 202);
      },
    });
    renderRoutes([at('/sign-up', <SignUpPage />)], '/sign-up');

    expect(
      await screen.findByText('14 days free, everything included. No card needed.'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByText('Enter your business name.')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Business name'), 'Ekasi iT Solutions');
    await userEvent.click(screen.getByRole('button', { name: 'IT support' }));
    await userEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(screen.getByRole('button', { name: /Continue with Google/ })).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Your name'), 'Muzi');
    await userEvent.type(screen.getByLabelText('Work email'), 'muzi@example.co.za');
    await userEvent.type(screen.getByLabelText('Password'), 'password1234');
    await userEvent.click(screen.getByRole('button', { name: 'Create my hub' }));
    expect(
      await screen.findByText('The given password has appeared in a data leak.'),
    ).toBeInTheDocument();
    expect(sent).toMatchObject({
      company_name: 'Ekasi iT Solutions',
      description: 'We fix laptops and networks for small offices.',
      phone: null,
    });

    await userEvent.click(screen.getByRole('button', { name: 'Create my hub' }));
    expect(await screen.findByRole('heading', { name: 'Check your email' })).toBeInTheDocument();
    expect(screen.getByText('muzi@example.co.za')).toBeInTheDocument();
  });

  it('says what happened after Google or Microsoft without saying whether an account exists', async () => {
    mockApi({
      'GET /sign-up/options': () =>
        json({ data: { trial: { on: false, days: 0 }, ways: ['email'] } }),
    });
    renderRoutes([at('/sign-up', <SignUpPage />)], '/sign-up?social=check-email');
    expect(
      await screen.findByText(
        'Check your email: we sent a link to finish creating your workspace.',
      ),
    ).toBeInTheDocument();
    expect(screen.queryByText(/No card needed/)).not.toBeInTheDocument();
  });
});

describe('invitations', () => {
  it('shows who invited you and creates the account', async () => {
    mockApi({
      'GET /invitations/open/abc': () =>
        json({
          data: {
            company: 'Julocode',
            workspace: 'Gatsheni Holdings',
            invited_by: 'Muzi',
            email: null,
            phone: '+2782••••234',
          },
        }),
      'POST /invitations/open/abc/accept': () => json({ status: 'joined', data: {} }, 201),
    });
    renderRoutes(
      [at('/invitations/accept', <AcceptInvitationPage />)],
      '/invitations/accept?token=abc',
    );

    expect(await screen.findByRole('heading', { name: 'Join Julocode' })).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Your name'), 'Sipho');
    await userEvent.type(screen.getByLabelText('Choose a password'), 'another long passphrase');
    await userEvent.click(screen.getByRole('button', { name: 'Create my account' }));

    expect(await screen.findByRole('heading', { name: 'You’re in' })).toBeInTheDocument();
  });

  it('offers a WhatsApp share link for cell-number invitations', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: {
            ...signedIn,
            workspace: { name: 'Gatsheni', host: 'g', companies: [{ id: 'c1', name: 'Julocode' }] },
            memberships: [],
            permissions: {
              owner: false,
              group: [],
              companies: { c1: ['identity.person.view', 'identity.invitation.create'] },
              guest_company_ids: [],
            },
          },
        }),
      'GET /invitations': () => json({ data: [] }),
      'GET /invite-links': () => json({ data: [] }),
      'GET /people': () => json({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
      'GET /roles': () =>
        json({
          data: {
            system: [
              { key: 'staff', name: 'Staff', description: '', level: 'company', permissions: [] },
            ],
            custom: [],
          },
          permissions: [],
          ceilings: { group: [], company: [], guest: [] },
        }),
      'POST /invitations': () =>
        json(
          {
            data: {},
            link: 'https://g/invitations/accept?token=t',
            whatsapp_url: 'https://wa.me/27825551234?text=hi',
          },
          201,
        ),
    });
    renderRoutes([at('/', <PeoplePage />)], '/');

    await userEvent.click(await screen.findByLabelText('Cell number (WhatsApp)'));
    await userEvent.type(screen.getByLabelText('Cell number'), '082 555 1234');
    await userEvent.click(screen.getByRole('button', { name: 'Send invitation' }));

    expect((await screen.findAllByRole('link', { name: 'Share on WhatsApp' }))[0]).toHaveAttribute(
      'href',
      'https://wa.me/27825551234?text=hi',
    );
  });
});
