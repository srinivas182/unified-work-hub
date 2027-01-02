import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { timeLeft, type RoutedRequest } from '../../lib/routing';
import { TriagePage } from './TriagePage';
import { RoutingPage } from './RoutingPage';

afterEach(() => vi.unstubAllGlobals());

const companies = {
  data: [
    {
      id: 'c1',
      name: 'Ekasi iT Solutions',
      brand_color: '#0F766E',
      logo_url: null,
      wording: {},
      addresses: [],
    },
    {
      id: 'c2',
      name: 'Julocode',
      brand_color: '#4338CA',
      logo_url: null,
      wording: {},
      addresses: [],
    },
  ],
  wording_terms: {},
};

const waiting: RoutedRequest = {
  id: 'r1',
  status: 'triage',
  reason: 'Not sure: no rule or known client matched.',
  conversation: {
    id: 'v1',
    channel: 'email',
    subject: 'Quote please',
    snippet: 'Can you send us a quote?',
    contact: 'Thandi',
  },
  suggested: [],
  companies: [],
  jobs: [],
  due_at: new Date(Date.now() + 25 * 60000).toISOString(),
  late: false,
  escalated: false,
  decided_by: null,
  created_at: null,
};

describe('time limits', () => {
  it('reads in plain words', () => {
    const now = Date.parse('2027-03-01T08:00:00Z');
    expect(timeLeft('2027-03-01T08:25:00Z', now)).toBe('25 min left');
    expect(timeLeft('2027-03-01T07:48:00Z', now)).toBe('12 min late');
    expect(timeLeft('2027-03-01T10:00:00Z', now)).toBe('2 h left');
  });
});

describe('TriagePage', () => {
  it('sends a request to a company and remembers the client', async () => {
    const seen = mockApi({
      'GET /companies': () => json(companies),
      'GET /routing/requests': () => json({ data: [waiting], waiting: 1 }),
      'POST /routing/requests/r1/sort': () => json({ data: { ...waiting, status: 'sorted' } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/triage', <TriagePage />)], '/triage');
    expect(await screen.findByText('Quote please')).toBeInTheDocument();
    expect(screen.getByText(/min left/)).toBeInTheDocument();
    const send = screen.getByRole('button', { name: 'Send' });
    expect(send).toBeDisabled();
    await user.click(await screen.findByLabelText('Ekasi iT Solutions'));
    await user.click(screen.getByLabelText(/Remember Thandi/));
    await user.click(send);
    const body = (await seen
      .find((r) => r.url.endsWith('/sort'))!
      .clone()
      .json()) as { company_ids: string[]; remember_client: boolean };
    expect(body).toEqual({ company_ids: ['c1'], remember_client: true });
  });

  it('offers linked jobs when two companies are chosen', async () => {
    mockApi({
      'GET /companies': () => json(companies),
      'GET /routing/requests': () =>
        json({
          data: [
            {
              ...waiting,
              suggested: [
                { id: 'c1', name: 'Ekasi iT Solutions' },
                { id: 'c2', name: 'Julocode' },
              ],
            },
          ],
          waiting: 1,
        }),
    });
    renderRoutes([at('/triage', <TriagePage />)], '/triage');
    expect(await screen.findByRole('button', { name: 'Send to 2 companies' })).toBeInTheDocument();
    expect(screen.queryByLabelText(/Remember/)).not.toBeInTheDocument();
  });
});

describe('RoutingPage', () => {
  it('shows rules in plain words and tries a message', async () => {
    mockApi({
      'GET /companies': () => json(companies),
      'GET /routing/rules': () =>
        json({
          data: [
            {
              id: 'w1',
              name: 'Apps and websites',
              position: 1,
              active: true,
              channels: [],
              mailbox_ids: [],
              words: ['app', 'website'],
              targets: [{ company_id: 'c2', assign: { strategy: 'workload', role: 'staff' } }],
              pick: 'all',
            },
          ],
          settings: { auto_route: true, known_clients_first: true, triage_minutes: 60 },
          roles: ['staff'],
        }),
      'GET /companies/c1/skills': () => json({ data: [] }),
      'POST /routing/test': () =>
        json({
          data: {
            outcome: 'split',
            reason: 'Mentions “app” → Julocode; mentions “wi-fi” → Ekasi iT Solutions.',
            companies: ['c2', 'c1'],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/routing', <RoutingPage />)], '/settings/routing');
    // Rules show as chips: the words → the company (Sprint 20C).
    const flow = await screen.findByRole('list', {
      name: /Mentions app or website goes to Julocode/,
    });
    expect(within(flow).getByText('“app” or “website”')).toBeInTheDocument();
    expect(within(flow).getByText('the least busy person')).toBeInTheDocument();
    await user.type(screen.getByLabelText('Message to try'), 'New app and Wi-Fi');
    await user.click(screen.getByRole('button', { name: 'Where would it go?' }));
    expect(
      await screen.findByText('Split: a linked job at Julocode and Ekasi iT Solutions'),
    ).toBeInTheDocument();
  });

  it('writes a rule as a sentence: words as chips, then where it goes', async () => {
    const seen = mockApi({
      'GET /companies': () => json(companies),
      'GET /routing/rules': () =>
        json({
          data: [],
          settings: { auto_route: true, known_clients_first: true, triage_minutes: 60 },
          roles: ['staff'],
        }),
      'GET /companies/c1/skills': () => json({ data: [] }),
      'POST /routing/rules': () => json({ data: { id: 'r9' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/routing', <RoutingPage />)], '/settings/routing');
    await user.click(await screen.findByRole('button', { name: 'Add a rule' }));
    await user.type(screen.getByLabelText('Name'), 'Apps');
    await user.type(screen.getByLabelText('Add a word'), 'app{Enter}website,');
    expect(screen.getByRole('button', { name: 'Remove the word app' })).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('Which messages'), 'whatsapp');
    await user.click(screen.getByRole('button', { name: 'Save rule' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json()) as { words: string[]; channels: string[] };
    expect(body.words).toEqual(['app', 'website']);
    expect(body.channels).toEqual(['whatsapp']);
  });
});

describe('removing a routing rule', () => {
  function open() {
    return mockApi({
      'GET /companies': () => json(companies),
      'GET /routing/rules': () =>
        json({
          data: [
            {
              id: 'w1',
              name: 'Apps and websites',
              position: 1,
              active: true,
              channels: [],
              mailbox_ids: [],
              words: ['app'],
              targets: [{ company_id: 'c2', assign: { strategy: 'workload', role: 'staff' } }],
              pick: 'all',
            },
          ],
          settings: { auto_route: true, known_clients_first: true, triage_minutes: 60 },
          roles: ['staff'],
        }),
      'GET /companies/c1/skills': () => json({ data: [] }),
      'GET /companies/c2/skills': () => json({ data: [] }),
      'DELETE /routing/rules/w1': () => new Response(null, { status: 204 }),
    });
  }

  it('asks first, naming the rule, and deletes only after a yes', async () => {
    const confirm = vi.fn(() => false);
    vi.stubGlobal('confirm', confirm);
    const seen = open();
    renderRoutes([at('/settings/routing', <RoutingPage />)], '/settings/routing');
    await userEvent.click(await screen.findByRole('button', { name: 'Change' }));
    await userEvent.click(screen.getByRole('button', { name: 'Remove rule' }));
    expect(confirm).toHaveBeenCalledWith(expect.stringContaining('“Apps and websites”'));
    expect(seen.some((r) => r.method === 'DELETE')).toBe(false);
    confirm.mockReturnValue(true);
    await userEvent.click(screen.getByRole('button', { name: 'Remove rule' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'DELETE')).toBe(true));
  });
});
