import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { json, mockApi, renderRoutes } from '../test/render';
import { money } from './client';
import { hqRoutes } from './routes';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 's1',
  name: 'Nomsa',
  email: 'nomsa@uwh.example',
  role: 'owner',
  abilities: [
    'customers.view',
    'customers.pause',
    'features.manage',
    'packages.manage',
    'subscriptions.manage',
    'registry.manage',
    'audit.view',
  ],
};
const support = {
  ...owner,
  role: 'support',
  abilities: ['customers.view', 'customers.pause', 'features.manage', 'audit.view'],
};

const customer = {
  id: 'g1',
  name: 'Gatsheni Holdings',
  slug: 'gatsheni',
  status: 'active',
  cell: 'za-1',
  region: 'fra1',
  host: 'gatsheni.uwh.test',
  companies: 3,
  paid_seats_used: 12,
  guests: 4,
  usage_reported_at: null,
  created_at: null,
  subscription: {
    package_id: 'p1',
    package: 'Work Hub',
    version: 1,
    seats: 10,
    status: 'active',
    trial_ends_on: null,
    monthly_minor: 199000,
    currency: 'ZAR',
    over_by: 2,
  },
  features: [
    { key: 'passkeys', description: 'Sign in with a passkey', enabled: true, source: 'package' },
  ],
};

describe('HQ console', () => {
  it('formats money from minor units', () => {
    expect(money(199000, 'ZAR')).toContain('1');
    expect(money(199000, 'ZAR')).toMatch(/1[\s ,.]?990[.,]00/);
  });

  it('signs in with email, password and code', async () => {
    const seen = mockApi({
      'POST /hq/sign-in': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/customers': () => json({ data: [customer], meta: { total: 1 } }),
      'GET /hq/overview': () =>
        json({
          data: {
            customers: { total: 1, trial: 1 },
            new_per_week: [],
            monthly_revenue: [],
            seats: { sold: 0, used: 10, guests: 0 },
            attention: { over_seats: 0, trials_ending: 0, feedback_waiting: 0 },
            cells: [],
          },
        }),
    });
    renderRoutes(hqRoutes, '/sign-in');

    await userEvent.type(screen.getByLabelText(/^Email/), 'nomsa@uwh.example');
    await userEvent.type(screen.getByLabelText(/^Password/), 'a-very-long-hq-password');
    await userEvent.type(screen.getByLabelText(/^Authenticator code/), '123456');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    // Signing in lands on the Dashboard (Sprint 57A).
    expect(await screen.findByText('Dashboard.', {}, { timeout: 5000 })).toBeTruthy();
    const body = await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/hq/sign-in'))!
      .clone()
      .json();
    expect(body).toEqual({
      email: 'nomsa@uwh.example',
      password: 'a-very-long-hq-password',
      code: '123456',
    });
    await userEvent.click(screen.getAllByRole('link', { name: 'Customers' })[0]!);
    expect(await screen.findByText('Over by 2', {}, { timeout: 5000 })).toBeTruthy();
  });

  it('gives phones a menu button with the same pages, and skips the workspace call (53G)', async () => {
    const seen = mockApi({
      'GET /hq/me': () => json({ data: support, two_factor_setup_required: false }),
      'GET /hq/customers': () => json({ data: [], meta: {} }),
      'GET /hq/insights/customers': () =>
        json({ data: { kpis: [], series: null, breakdown: null } }),
    });
    renderRoutes(hqRoutes, '/customers');
    await userEvent.click(await screen.findByRole('button', { name: 'Menu' }));
    const menu = screen.getByRole('navigation', { name: 'HQ menu' });
    expect(menu.querySelectorAll('a').length).toBe(
      screen.getByRole('navigation', { name: 'HQ' }).querySelectorAll('a').length,
    );
    await userEvent.click(within(menu).getByRole('button', { name: /Security/ }));
    await userEvent.click(within(menu).getByRole('link', { name: 'Security' }));
    expect(screen.queryByRole('navigation', { name: 'HQ menu' })).toBeNull();
    expect(seen.some((r) => r.url.endsWith('/workspace'))).toBe(false);
  });

  it('sends staff without two-step to set-up first', async () => {
    mockApi({ 'GET /hq/me': () => json({ data: owner, two_factor_setup_required: true }) });
    renderRoutes(hqRoutes, '/customers');
    expect(await screen.findByRole('heading', { name: 'Set up two-step sign-in' })).toBeTruthy();
  });

  it('shows a customer and lets support override a feature, but not change the package', async () => {
    const seen = mockApi({
      'GET /hq/me': () => json({ data: support, two_factor_setup_required: false }),
      'GET /hq/customers/g1': () => json({ data: customer }),
      'PUT /hq/customers/g1/features/passkeys': () =>
        json({
          data: {
            ...customer,
            features: [{ ...customer.features[0], source: 'override', enabled: false }],
          },
        }),
    });
    renderRoutes(hqRoutes, '/customers/g1');

    expect(await screen.findByRole('heading', { name: 'Gatsheni Holdings' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Save' })).toBeNull(); // support can't bill
    await userEvent.selectOptions(screen.getByLabelText('Feature passkeys'), 'false');

    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json();
    expect(body).toEqual({ enabled: false });
    expect(await screen.findByText(/set for this customer/)).toBeTruthy();
  });

  it('shows the business at a glance with what needs attention', async () => {
    mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/overview': () =>
        json({
          data: {
            customers: { active: 8, trial: 3, suspended: 1, total: 12 },
            new_per_week: Array.from({ length: 12 }, (_, i) => ({
              week: `2026-10-${String(i + 1).padStart(2, '0')}`,
              count: i % 3,
            })),
            monthly_revenue: [{ currency: 'ZAR', minor: 2398000 }],
            seats: { sold: 120, used: 104, guests: 37 },
            attention: { over_seats: 2, trials_ending: 1, feedback_waiting: 0 },
            cells: [
              { key: 'za-1', region: 'fra1', status: 'active', customers: 11, not_reporting: 0 },
              { key: 'za-2', region: 'jnb1', status: 'active', customers: 1, not_reporting: 1 },
            ],
          },
        }),
    });
    renderRoutes(hqRoutes, '/');
    expect(
      await screen.findByRole('heading', { name: /^Good (morning|afternoon|evening), Nomsa/ }),
    ).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByText('104')).toBeTruthy();
    expect(screen.getByText(/using more seats than they pay for/)).toBeTruthy();
    expect(screen.getByText(/1 trial ending this week/)).toBeTruthy();
    expect(screen.queryByText(/ideas and issues to answer/)).toBeNull();
    expect(screen.getByText('Need a look')).toBeTruthy();
    expect(
      screen.getByRole('group', { name: /New customers per week: 12 new customers/ }),
    ).toBeTruthy();
  });

  it('switches sign-up trials on with the two packages and says the cells got it (Sprint 29B)', async () => {
    let body: Record<string, unknown> = {};
    const state = {
      trial: false,
      trial_package: null,
      after_trial_package: null,
      packages: [
        { key: 'starter', name: 'Starter', trial_days: 14 },
        { key: 'growth', name: 'Growth', trial_days: 14 },
      ],
      trials_running: 0,
    };
    mockApi({
      'GET /hq/me': () =>
        json({
          data: { ...owner, abilities: [...owner.abilities, 'platform.manage'] },
          two_factor_setup_required: false,
        }),
      'GET /hq/sign-ups': () => json({ data: state }),
      'PUT /hq/sign-ups': async (req) => {
        body = (await req.json()) as Record<string, unknown>;
        return json({ data: { ...state, ...body }, cells: { reached: 2, failed: [] } });
      },
    });
    renderRoutes(hqRoutes, '/sign-ups');
    await userEvent.click(
      await screen.findByLabelText('Free trial and quick sign-up for new businesses'),
    );
    await userEvent.selectOptions(screen.getByLabelText(/What they try/), 'growth');
    await userEvent.selectOptions(
      screen.getByLabelText(/Where they go when the trial ends/),
      'starter',
    );
    expect(screen.getByText(/14 days free,\s+everything included/)).toBeTruthy();
    await userEvent.click(screen.getByRole('button', { name: 'Save and send to cells' }));
    expect(await screen.findByText('Saved and sent to all 2 cells.')).toBeTruthy();
    expect(body).toEqual({ trial: true, trial_package: 'growth', after_trial_package: 'starter' });
  });
});

describe('quarantines (Sprint 31C)', () => {
  const asked = {
    id: 'q1',
    group_id: 'g1',
    workspace: 'Gatsheni Holdings',
    status: 'requested',
    reason: 'Many failed sign-ins overnight.',
    evidence: 'Audit log 02:10–02:40; ticket SUP-118.',
    message: 'We saw unusual sign-ins and are checking them.',
    release_note: null,
    requested_by: 'Nomsa',
    requested_by_id: 's1',
    approved_by: null,
    released_by: null,
    requested_at: '2027-03-01T08:00:00Z',
    approved_at: null,
    released_at: null,
  };

  it('lets someone else approve, but not the person who asked', async () => {
    let approved = false;
    mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/quarantines': () => json({ data: [asked] }),
      'GET /hq/customers': () =>
        json({ data: [customer], meta: { current_page: 1, last_page: 1, total: 1 } }),
      'POST /hq/quarantines/q1/approve': () => {
        approved = true;
        return json({ data: [{ ...asked, status: 'active', approved_by: 'Thabo' }] });
      },
    });
    renderRoutes(hqRoutes, '/quarantines');
    expect(await screen.findByText('Someone else has to approve.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Approve/ })).toBeNull();
    expect(approved).toBe(false);
  });

  it('shows an approve button to a second person and makes it read-only', async () => {
    mockApi({
      'GET /hq/me': () =>
        json({ data: { ...support, id: 's2', name: 'Thabo' }, two_factor_setup_required: false }),
      'GET /hq/quarantines': () => json({ data: [asked] }),
      'GET /hq/customers': () =>
        json({ data: [customer], meta: { current_page: 1, last_page: 1, total: 1 } }),
      'POST /hq/quarantines/q1/approve': () =>
        json({ data: [{ ...asked, status: 'active', approved_by: 'Thabo' }] }),
    });
    const user = userEvent.setup();
    renderRoutes(hqRoutes, '/quarantines');
    await user.click(await screen.findByRole('button', { name: 'Approve: make it read-only' }));
    expect(await screen.findByText('In place')).toBeInTheDocument();
    expect(screen.getByText(/approved by Thabo/)).toBeInTheDocument();
  });
});

describe('security alerts (Sprint 54D)', () => {
  const alert = {
    id: 'a1',
    cell: 'za-1',
    group_id: 'g1',
    workspace: 'Gatsheni Holdings',
    kind: 'malware.upload',
    severity: 'high',
    summary: 'Someone tried to upload a file with malware',
    context: { threat: 'Eicar-Test-Signature' },
    created_at: '2027-03-30T08:00:00Z',
    acknowledged: null,
  };

  it('lists alerts with what to do, and records that someone looked', async () => {
    let acknowledged = false;
    mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/security-alerts': () =>
        json({
          data: [
            acknowledged
              ? { ...alert, acknowledged: { by: 'Nomsa', at: '2027-03-30T09:00:00Z' } }
              : alert,
          ],
        }),
      'POST /hq/security-alerts/a1/acknowledge': () => {
        acknowledged = true;
        return json({ status: 'acknowledged' });
      },
    });
    renderRoutes(hqRoutes, '/security-alerts');
    expect(
      await screen.findByText('Someone tried to upload a file with malware'),
    ).toBeInTheDocument();
    expect(screen.getByText(/computers may be infected/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'I’ve looked at this' }));
    expect(await screen.findByText(/looked at by Nomsa/)).toBeInTheDocument();
    expect(acknowledged).toBe(true);
  });
});

describe('website builder (Sprint 55C)', () => {
  const page = {
    id: 'p1',
    kind: 'page',
    slug: 'job-card-app',
    path: '/solutions/job-card-app',
    url: 'https://app.uwh.test/solutions/job-card-app',
    title: 'Job card app for South African technicians',
    description: 'Send jobs to technicians on their phones.',
    keyword: 'job card app',
    status: 'review',
    source: 'ai',
    review_note: null,
    words: 640,
    seo: {
      score: 88,
      checks: [{ key: 'faq', label: 'Has questions and answers', ok: true, hint: '' }],
    },
    published_at: null,
    updated_at: '2027-04-01T08:00:00Z',
    blocks: [
      {
        type: 'hero',
        title: 'The job card app your technicians will use',
        eyebrow: '',
        accent: '',
        body: '',
        cta_label: 'Start free',
        cta_url: '/sign-up',
      },
    ],
  };

  it('lists pages with AI drafts waiting, and approves one from the editor', async () => {
    let published = false;
    mockApi({
      'GET /hq/me': () =>
        json({
          data: { ...owner, abilities: [...owner.abilities, 'site.manage'] },
          two_factor_setup_required: false,
        }),
      'GET /hq/site-pages': () =>
        json({ data: [page], counts: { review: 1, draft: 0, published: 0 } }),
      'GET /hq/site-pages/p1': () => json({ data: page }),
      'POST /hq/site-pages/preview': () =>
        json({ data: { html: '<h1>Preview</h1>', seo: page.seo } }),
      'PUT /hq/site-pages/p1': () => json({ data: page }),
      'POST /hq/site-pages/p1/publish': () => {
        published = true;
        return json({ data: { ...page, status: 'published' } });
      },
    });
    renderRoutes(hqRoutes, '/website');
    expect(
      await screen.findByText('Job card app for South African technicians'),
    ).toBeInTheDocument();
    expect(screen.getByText('AI draft')).toBeInTheDocument();
    expect(screen.getAllByText('Waiting for review').length).toBeGreaterThan(0);

    renderRoutes(hqRoutes, '/website/p1');
    await userEvent.click(await screen.findByRole('button', { name: 'Approve and publish' }));
    await waitFor(() => expect(published).toBe(true));
  });

  it('shows the content engine, its topic queue, and switches it off', async () => {
    let saved: unknown = null;
    const engine = {
      settings: { enabled: true, pages_per_day: 2, blogs_per_day: 2, guidance: '' },
      available: true,
      topics: [
        { id: 't1', kind: 'blog', topic: 'BCEA leave explained', keyword: null, source: 'human' },
      ],
    };
    mockApi({
      'GET /hq/me': () =>
        json({
          data: { ...owner, abilities: [...owner.abilities, 'site.manage'] },
          two_factor_setup_required: false,
        }),
      'GET /hq/site-pages': () => json({ data: [], counts: { review: 0, draft: 0, published: 0 } }),
      'GET /hq/site-engine': () => json({ data: engine }),
      'PUT /hq/site-engine': async (request) => {
        saved = await request.json();
        return json({ data: { ...engine, settings: { ...engine.settings, enabled: false } } });
      },
    });
    renderRoutes(hqRoutes, '/website');
    expect(await screen.findByText('Content engine')).toBeInTheDocument();
    expect(screen.getByText(/drafts 2 pages and 2 blog posts/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Settings and topics' }));
    expect(screen.getByText('BCEA leave explained')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('switch'));
    await waitFor(() => expect(saved).toMatchObject({ enabled: false }));
    expect(await screen.findByText(/Switched off/)).toBeInTheDocument();
  });

  it('adds a draft page for each industry', async () => {
    mockApi({
      'GET /hq/me': () =>
        json({
          data: { ...owner, abilities: [...owner.abilities, 'site.manage'] },
          two_factor_setup_required: false,
        }),
      'GET /hq/site-pages': () => json({ data: [], counts: { review: 0, draft: 0, published: 0 } }),
      'GET /hq/site-engine': () =>
        json({
          data: {
            settings: { enabled: false, pages_per_day: 2, blogs_per_day: 2, guidance: '' },
            available: false,
            topics: [],
          },
        }),
      'POST /hq/site-pages/industries': () => json({ data: { created: 16, skipped: 0 } }, 201),
    });
    renderRoutes(hqRoutes, '/website');
    await userEvent.click(await screen.findByRole('button', { name: 'Industry pages' }));
    expect(await screen.findByText('16 industry pages added as drafts')).toBeInTheDocument();
  });

  it('groups the menu and shows integrations by section with status (56A)', async () => {
    const group = (key: string, category: string, status: string, name: string) => ({
      key,
      category,
      status,
      name,
      used_for: `${name} things`,
      console_url: 'https://example.com',
      steps: ['Open the page', 'Copy the key'],
      redirects: [],
      ready: status !== 'not_set',
      last_test: status === 'failing' ? { ok: false, message: 'Key refused', at: '' } : null,
      fields: [
        { key: 'k', label: 'Key', kind: 'secret', source: null, value: null, updated_at: null },
      ],
    });
    mockApi({
      'GET /hq/me': () =>
        json({
          data: { ...owner, abilities: [...owner.abilities, 'platform.manage'] },
          two_factor_setup_required: false,
        }),
      'GET /hq/platform': () =>
        json({
          data: [
            group('ai', 'ai', 'connected', 'AI drafting'),
            group('email', 'messaging', 'not_set', 'Email sending'),
            group('paystack', 'payments', 'failing', 'Paystack'),
          ],
        }),
    });
    renderRoutes(hqRoutes, '/integrations');
    expect(await screen.findByRole('heading', { name: 'Integrations' })).toBeInTheDocument();
    expect(await screen.findByText('Last test: Key refused')).toBeInTheDocument();
    expect(screen.getByText(/Needed before testing:/).closest('p')).toHaveTextContent(
      'Email sending',
    );
    const list = () => screen.getAllByRole('listitem').map((li) => li.textContent ?? '');
    // The number tiles filter.
    await userEvent.click(screen.getByRole('button', { name: /^0?1\s*Connected/ }));
    expect(list().some((t) => t.includes('AI drafting'))).toBe(true);
    expect(list().some((t) => t.includes('Paystack'))).toBe(false);
    await userEvent.click(screen.getByRole('button', { name: /^1\s*Connected/ }));
    // The category chips filter.
    await userEvent.click(screen.getByRole('button', { name: /^Payments/ }));
    expect(list().some((t) => t.includes('Paystack'))).toBe(true);
    expect(list().some((t) => t.includes('AI drafting'))).toBe(false);
    await userEvent.click(screen.getByRole('button', { name: /^All/ }));
    // The menu: Dashboard first, only the group of this page open, and a search box.
    const menu = screen.getByRole('navigation', { name: 'HQ' });
    expect(within(menu).getAllByRole('link')[0]).toHaveTextContent('Dashboard');
    expect(within(menu).getByRole('link', { name: 'Integrations' })).toBeInTheDocument();
    expect(within(menu).queryByRole('link', { name: 'Packages and prices' })).toBeNull();
    await userEvent.type(within(menu).getByRole('searchbox', { name: 'Search the menu' }), 'pack');
    expect(within(menu).getByRole('link', { name: 'Packages and prices' })).toBeInTheDocument();
    expect(within(menu).queryByRole('link', { name: 'Integrations' })).toBeNull();
    // Set up opens the side panel.
    await userEvent.click(screen.getByRole('button', { name: 'Set up Email sending' }));
    const panel = screen.getByRole('dialog', { name: 'Email sending' });
    expect(within(panel).getByText('How to set it up')).toBeInTheDocument();
    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('drafts an add-on and puts it on sale from the Packages page (57H)', async () => {
    let list: Record<string, unknown>[] = [];
    const seen = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/packages': () => json({ data: [] }),
      'GET /hq/insights/packages': () =>
        json({ data: { kpis: [], series: null, breakdown: null } }),
      'GET /hq/modules': () =>
        json({
          data: [{ key: 'payroll', name: 'Payroll', core: false, roles: ['cell'] }],
          features: [],
        }),
      'GET /hq/addons': () => json({ data: list }),
      'POST /hq/addons': () => {
        list = [
          {
            id: 'a1',
            key: 'payroll',
            name: 'Payroll',
            description: null,
            pricing: 'per_person',
            price_minor: 3900,
            currency: 'ZAR',
            module: 'payroll',
            status: 'draft',
            customers: 0,
          },
        ];
        return json({ data: list[0] }, 201);
      },
      'POST /hq/addons/a1/status': () => {
        list = [{ ...list[0], status: 'published' }];
        return json({ data: list[0] });
      },
    });
    renderRoutes(hqRoutes, '/packages');
    await userEvent.click(await screen.findByRole('button', { name: 'New add-on' }));
    await userEvent.type(screen.getByLabelText(/^Key/), 'payroll');
    await userEvent.type(screen.getByLabelText(/^Name/), 'Payroll');
    await userEvent.type(screen.getByLabelText(/Price a month/), '39');
    await userEvent.selectOptions(screen.getByLabelText('Switches on'), 'payroll');
    await userEvent.click(screen.getByRole('button', { name: 'Save as a draft' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Put on sale' }));
    expect(await screen.findByText(/On sale/)).toBeInTheDocument();
    const post = seen.find((r) => r.method === 'POST' && r.url.endsWith('/hq/addons'));
    expect(await post?.clone().json()).toEqual({
      key: 'payroll',
      name: 'Payroll',
      description: null,
      pricing: 'per_person',
      price_minor: 3900,
      module: 'payroll',
    });
  });
});
