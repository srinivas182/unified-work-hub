import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { json, mockApi, renderRoutes } from '../test/render';
import { BrandingProvider } from '../lib/branding';
import { AppShell } from './AppShell';
import { SettingsHome } from '../pages/settings/SettingsHome';

const me = (
  permissions: {
    owner: boolean;
    group: string[];
    companies: Record<string, string[]>;
  },
  role = 'supervisor',
) => ({
  data: {
    user: {
      id: 'u',
      name: 'Sipho Dube',
      email: 's@x.co',
      phone: null,
      email_verified: true,
      two_factor_enabled: true,
    },
    workspace: { name: 'Gatsheni Holdings', host: 'g', companies: [] },
    memberships: [{ company_id: 'c1', role }],
    permissions,
  },
});

function shell(
  permissions: Parameters<typeof me>[0],
  counts = { approvals: 2, requests: 3 },
  start = '/',
  role = 'supervisor',
) {
  mockApi({
    'GET /workspace': () => json({ data: { name: 'Gatsheni Holdings', slug: 'g', company: null } }),
    'GET /me': () => json(me(permissions, role)),
    'GET /companies': () => json({ data: [], wording_terms: {} }),
    'GET /health': () => json({ status: 'ok', version: 't', checks: {} }),
    'GET /approvals': () => json({ data: [], waiting_count: counts.approvals }),
    'GET /routing/requests': () => json({ data: [], waiting: counts.requests }),
    'GET /me/preferences': () =>
      json({
        data: {
          theme: 'light',
          language: 'en',
          tours_done: ['owner', 'staff', 'supervisor', 'admin'],
        },
      }),
  });
  return renderRoutes(
    [
      {
        path: '/',
        element: (
          <BrandingProvider>
            <AppShell />
          </BrandingProvider>
        ),
        children: [
          { index: true, element: <p>Home page</p> },
          { path: 'approvals', element: <p>Approvals page</p> },
          { path: 'workflows', element: <p>Workflows page</p> },
          { path: 'settings/roles', element: <p>Roles page</p> },
          { path: 'settings', element: <SettingsHome /> },
          { path: 'invoices', element: <p>Invoices page</p> },
        ],
      },
    ],
    start,
  );
}

beforeEach(() => window.localStorage.clear());
afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe('the menu', () => {
  it('groups items with icons, shows what waits, and hides what you can’t use', async () => {
    shell({ owner: false, group: [], companies: { c1: ['inbox.conversation.view'] } });
    const menu = (await screen.findAllByRole('navigation', { name: 'Main' }))[0]!;
    expect(within(menu).getByRole('button', { name: 'Work' })).toHaveAttribute(
      'aria-expanded',
      'true',
    );
    expect(await within(menu).findByRole('link', { name: /Inbox/ })).toBeInTheDocument();
    expect(within(menu).queryByRole('link', { name: /Workflows/ })).not.toBeInTheDocument();
    expect(within(menu).queryByRole('link', { name: /Requests to sort/ })).not.toBeInTheDocument();
    expect(await within(menu).findByLabelText('2 waiting')).toBeInTheDocument();
    // Set-up pages are one Settings link now (Sprint 57B).
    expect(within(menu).getByRole('link', { name: 'Settings' })).toHaveAttribute(
      'href',
      '/settings',
    );
  });

  it('pins an item to the top and remembers it', async () => {
    const user = userEvent.setup();
    shell({ owner: true, group: [], companies: {} });
    const menu = (await screen.findAllByRole('navigation', { name: 'Main' }))[0]!;
    await user.click(await within(menu).findByRole('button', { name: 'Pin Approvals to the top' }));
    expect(within(menu).getByText('Pinned')).toBeInTheDocument();
    expect(JSON.parse(window.localStorage.getItem('uwh.nav.pins') ?? '[]')).toEqual(['/approvals']);
  });

  it('switches to icons only', async () => {
    const user = userEvent.setup();
    shell({ owner: true, group: [], companies: {} });
    await user.click(await screen.findByRole('button', { name: 'Show icons only' }));
    const menu = screen.getAllByRole('navigation', { name: 'Main' })[0]!;
    expect(within(menu).getByRole('link', { name: 'Approvals' })).toBeInTheDocument();
    expect(within(menu).queryByRole('button', { name: 'Work' })).not.toBeInTheDocument();
  });
});

describe('the quick bar', () => {
  it('opens with Ctrl K, finds a page by what it does, and goes there', async () => {
    const user = userEvent.setup();
    const { router } = shell({ owner: true, group: [], companies: {} });
    await screen.findAllByRole('navigation', { name: 'Main' });
    await user.keyboard('{Control>}k{/Control}');
    const box = screen.getByRole('combobox', { name: 'Go to, create or search' });
    await user.type(box, 'permissions');
    expect(screen.getByRole('option', { name: /Roles/ })).toHaveAttribute('aria-selected', 'true');
    await user.keyboard('{Enter}');
    expect(router.state.location.pathname).toBe('/settings/roles');
    expect(await screen.findByText('Roles page')).toBeInTheDocument();
  });

  it('offers a search and a question for the guide', async () => {
    const user = userEvent.setup();
    shell({ owner: true, group: [], companies: {} });
    await screen.findAllByRole('navigation', { name: 'Main' });
    await user.click(screen.getByRole('button', { name: 'Search or go to (Ctrl K)' }));
    await user.type(screen.getByRole('combobox'), 'soweto wifi');
    expect(screen.getByRole('option', { name: /Search for “soweto wifi”/ })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: /Ask the guide/ })).toBeInTheDocument();
  });

  it('shows the company the person works in, not the founding company (53G)', async () => {
    const ekasi = {
      id: 'c0',
      name: 'Ekasi iT Solutions',
      brand_color: '#0F766E',
      logo_url: null,
      wording: { 'job.plural': 'tickets' },
    };
    const sizwe = {
      id: 'c1',
      name: 'Sizwe Properties',
      brand_color: '#1D4ED8',
      logo_url: null,
      wording: {},
    };
    mockApi({
      'GET /workspace': () =>
        json({ data: { name: 'Gatsheni Holdings', slug: 'g', company: ekasi } }),
      'GET /me': () => json(me({ owner: false, group: [], companies: { c1: ['work.job.view'] } })),
      'GET /companies': () => json({ data: [sizwe], wording_terms: {} }),
      'GET /health': () => json({ status: 'ok', version: 't', checks: {} }),
      'GET /me/preferences': () =>
        json({ data: { theme: 'light', language: 'en', tours_done: ['staff'] } }),
    });
    renderRoutes(
      [
        {
          path: '/',
          element: (
            <BrandingProvider>
              <AppShell />
            </BrandingProvider>
          ),
          children: [{ index: true, element: <p>Home page</p> }],
        },
      ],
      '/',
    );
    expect((await screen.findAllByText('Sizwe Properties')).length).toBeGreaterThan(0);
    expect(screen.queryByText('Ekasi iT Solutions')).toBeNull();
  });

  it('keeps group-wide set-up pages to the owner and group roles (53G)', async () => {
    shell(
      { owner: false, group: [], companies: { c1: ['setup.company.run', 'work.job.view'] } },
      undefined,
      '/settings',
    );
    expect(await screen.findByRole('link', { name: /Pilot results/ })).toBeTruthy();
    expect(screen.queryByRole('link', { name: /Go live/ })).toBeNull();
    expect(screen.queryByRole('link', { name: /Copy set-up/ })).toBeNull();
  });
});

describe('Sprint 57B: shorter menus and one Settings page', () => {
  it('gives staff only their day, and owners folded groups that open on their own pages', async () => {
    shell(
      {
        owner: false,
        group: [],
        companies: {
          c1: [
            'inbox.conversation.view',
            'clients.client.view',
            'billing.quote.view',
            'time.entry.log',
            'calendar.event.view',
          ],
        },
      },
      undefined,
      '/',
      'staff',
    );
    const menu = (await screen.findAllByRole('navigation', { name: 'Main' }))[0]!;
    expect(await within(menu).findByRole('link', { name: 'Timesheet' })).toBeInTheDocument();
    expect(within(menu).getByRole('link', { name: 'Calendar' })).toBeInTheDocument();
    expect(within(menu).queryByRole('link', { name: /Inbox/ })).toBeNull();
    expect(within(menu).queryByRole('link', { name: 'Clients' })).toBeNull();
    expect(within(menu).queryByRole('button', { name: 'Day to day' })).toBeNull();
  });

  it('opens the group of the page you are on', async () => {
    shell({ owner: true, group: [], companies: {} }, undefined, '/invoices');
    const menu = (await screen.findAllByRole('navigation', { name: 'Main' }))[0]!;
    expect(await within(menu).findByRole('button', { name: 'Clients and sales' })).toHaveAttribute(
      'aria-expanded',
      'true',
    );
    expect(within(menu).getByRole('button', { name: 'Money and stock' })).toHaveAttribute(
      'aria-expanded',
      'false',
    );
  });

  it('shows every set-up page as a card, with a search', async () => {
    const user = userEvent.setup();
    shell({ owner: true, group: [], companies: {} }, undefined, '/settings');
    expect(await screen.findByRole('heading', { name: 'Settings' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'How work flows' })).toBeInTheDocument();
    expect(await screen.findByRole('link', { name: /Who approves what/ })).toHaveAttribute(
      'href',
      '/settings/approvals',
    );
    await user.type(screen.getByRole('searchbox', { name: 'Search settings' }), 'vat');
    expect(screen.getByRole('link', { name: /Quote and invoice details/ })).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /Workflows/ })).toBeNull();
  });
});
