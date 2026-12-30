import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { sinceWords, warmth } from '../../lib/clients';
import { ClientPage } from './ClientPage';
import { ClientsPage } from './ClientsPage';

afterEach(() => vi.unstubAllGlobals());

const now = Date.parse('2026-12-22T12:00:00Z');
const day = (n: number) => new Date(now - n * 86_400_000).toISOString();

const data = {
  client: {
    id: 'cl1',
    name: 'Orlando Clinic',
    emails: ['thandi@client.co.za'],
    phones: ['+27825550101'],
    home_company_id: 'c1',
    company_ids: ['c1'],
    shared: true,
  },
  contacts: [
    {
      id: 'p1',
      name: 'Thandi Mokoena',
      role: 'Practice manager',
      email: 'thandi@client.co.za',
      phone: '+27825550101',
      is_primary: true,
    },
  ],
  timeline: [
    {
      kind: 'call',
      id: 'a1',
      title: 'Sipho called',
      detail: 'Coming Thursday.',
      at: day(1),
      status: null,
      company_id: 'c1',
      link: '',
      mine: true,
    },
    {
      kind: 'email',
      id: 'e1',
      title: 'Printer offline',
      detail: null,
      at: day(2),
      status: 'open',
      company_id: 'c1',
      link: '/inbox?conversation=e1',
      mine: false,
    },
    {
      kind: 'job',
      id: 'j1',
      title: 'EKA-1 Printer offline',
      detail: null,
      at: day(2),
      status: 'In progress',
      company_id: 'c1',
      link: '/jobs/j1',
      mine: false,
    },
  ],
  stats: { open_jobs: 1, jobs: 1, open_conversations: 1, last_contact_at: day(1) },
  can_manage: true,
};

describe('client page', () => {
  it('says how long since the last contact, in words and warmth', () => {
    expect(sinceWords(null)).toBe('Never');
    expect(sinceWords(day(0), now)).toBe('Today');
    expect(sinceWords(day(3), now)).toBe('3 days ago');
    expect(sinceWords(day(21), now)).toBe('3 weeks ago');
    expect(warmth(day(3), now)).toBe('warm');
    expect(warmth(day(30), now)).toBe('cooling');
    expect(warmth(day(90), now)).toBe('cold');
  });

  it('shows one timeline, filters it, and logs a call in one line', async () => {
    const seen = mockApi({
      'GET /clients/cl1': () => json({ data }),
      'GET /companies': () => json({ data: [{ id: 'c1', name: 'Ekasi iT Solutions' }] }),
      'POST /clients/cl1/activities': () => json({ data: { id: 'a2' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/clients/:clientId', <ClientPage />)], '/clients/cl1');

    expect(await screen.findByRole('heading', { name: 'Orlando Clinic' })).toBeTruthy();
    expect(screen.getByText(/Main contact: Thandi Mokoena \(Practice manager\)/)).toBeTruthy();
    const timeline = screen.getByRole('region', { name: 'Timeline' });
    expect(within(timeline).getByText('Printer offline')).toBeTruthy();
    expect(within(timeline).getByText('EKA-1 Printer offline')).toBeTruthy();

    await user.click(screen.getByRole('tab', { name: 'Jobs, deals and quotes' }));
    expect(within(timeline).queryByText('Printer offline')).toBeNull();
    expect(within(timeline).getByText('EKA-1 Printer offline')).toBeTruthy();

    await user.click(screen.getByRole('radio', { name: /Visit/ }));
    await user.type(screen.getByLabelText('Details'), 'Checked the new router.');
    await user.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    expect(
      await seen
        .find((r) => r.method === 'POST')!
        .clone()
        .json(),
    ).toEqual({ kind: 'visit', body: 'Checked the new router.' });
  });
});

describe('new client form (Part 2, points 6 and 7)', () => {
  function open() {
    const seen = mockApi({
      'GET /clients': () => json({ data: [], can_manage: true }),
      'GET /companies': () => json({ data: [{ id: 'c1', name: 'Ekasi iT Solutions' }] }),
      'GET /insights/clients': () => json({ message: 'none' }, 404),
      'POST /clients': () =>
        json(
          {
            type: 'https://docs.unifiedworkhub.app/problems/validation',
            title: 'Some details need fixing',
            status: 422,
            detail: 'Check the highlighted fields and try again.',
            errors: { 'phones.0': ['“0845 6712” isn’t a cell number. Use one like 082 123 4567.'] },
          },
          422,
        ),
    });
    renderRoutes([at('/clients', <ClientsPage />)], '/clients');
    return seen;
  }

  it('says what to fix under each field before sending, and clears it once fixed', async () => {
    const seen = open();
    await userEvent.click(await screen.findByRole('button', { name: 'Add a client' }));
    await userEvent.type(screen.getByLabelText('Name'), 'Maza Williams');
    await userEvent.type(screen.getByLabelText(/Email addresses/), 'maza.williams@test');
    await userEvent.type(screen.getByLabelText(/Cell numbers/), '08456712');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(
      await screen.findByText(
        '“maza.williams@test” isn’t an email address. Use one like name@company.co.za.',
      ),
    ).toBeTruthy();
    expect(
      screen.getByText('“08456712” isn’t a cell number. Use one like 082 123 4567.'),
    ).toBeTruthy();
    expect(screen.getByLabelText(/Cell numbers/).getAttribute('aria-invalid')).toBe('true');
    expect(seen.some((r) => r.method === 'POST')).toBe(false);
    await userEvent.type(screen.getByLabelText(/Cell numbers/), '9');
    expect(screen.queryByText(/isn’t a cell number/)).toBeNull();
    expect(screen.getByText(/isn’t an email address/)).toBeTruthy();
  });

  it('shows the server’s message for one of several numbers under the cell numbers field', async () => {
    open();
    await userEvent.click(await screen.findByRole('button', { name: 'Add a client' }));
    await userEvent.type(screen.getByLabelText('Name'), 'Maza Williams');
    await userEvent.type(screen.getByLabelText(/Cell numbers/), '0845 6712 3');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(
      await screen.findByText('“0845 6712” isn’t a cell number. Use one like 082 123 4567.'),
    ).toBeTruthy();
    expect(screen.getByLabelText(/Cell numbers/).getAttribute('aria-invalid')).toBe('true');
  });
});
