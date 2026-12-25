import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { api } from '../../lib/api';
import { contactsFromCsv } from '../settings/people/shared';
import { IdeasPage } from './IdeasPage';
import { ClientsPage } from '../clients/ClientsPage';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const idea = {
  id: 'f1',
  kind: 'idea',
  title: 'Voice notes on jobs',
  details: null,
  page: '/jobs',
  by: 'Thabo',
  status: 'planned',
  reply: 'Next quarter',
  votes: 3,
  voted: false,
  created_at: '2027-03-01T08:00:00Z',
};

describe('IdeasPage', () => {
  it('shows ideas like yours as you type, votes instead, or sends it when it is different', async () => {
    const alike = {
      id: 'f1',
      title: 'Voice notes on jobs',
      status: 'planned',
      votes: 3,
      source: 'here',
      score: 0.8,
    };
    let posts = 0;
    const seen = mockApi({
      'GET /feedback': () => json({ data: [idea], can_manage: false }),
      'GET /feedback/similar': () => json({ data: [alike] }),
      'POST /feedback/f1/vote': () => json({ data: { ...idea, votes: 4, voted: true } }),
      'POST /feedback': () => {
        posts += 1;
        return json({ data: { ...idea, id: 'f9', title: 'Voice note on a job' } }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/ideas', <IdeasPage />)], '/ideas?new=idea');
    await user.type(await screen.findByLabelText('Your idea'), 'Voice note on a job');
    const region = await screen.findByRole('region', { name: 'Already asked' });
    expect(within(region).getByText(/Planned · 3 votes/)).toBeInTheDocument();
    await user.click(within(region).getByRole('button', { name: /That’s mine/ }));
    expect(await screen.findByText(/Your vote is on “Voice notes on jobs”/)).toBeInTheDocument();
    expect(posts).toBe(0);

    await user.type(screen.getByLabelText('Your idea'), 'Voice note on a job');
    await user.click(await screen.findByRole('button', { name: 'Mine is different, send it' }));
    await waitFor(() => expect(posts).toBe(1));
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/feedback'))!
      .clone()
      .json()) as { different: boolean };
    expect(body.different).toBe(true);
  });

  it('votes for an idea and suggests a new one from the page it was on', async () => {
    const seen = mockApi({
      'GET /feedback': () => json({ data: [idea], can_manage: false }),
      'POST /feedback/f1/vote': () => json({ data: { ...idea, votes: 4, voted: true } }),
      'POST /feedback': () => json({ data: { ...idea, id: 'f2', title: 'Offline photos' } }, 201),
      'GET /feedback/similar': () => json({ data: [] }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/ideas', <IdeasPage />)], '/ideas');
    expect(await screen.findByText('Voice notes on jobs')).toBeInTheDocument();
    expect(screen.getByText('Reply: Next quarter')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Vote for Voice notes on jobs' }));
    expect(seen.some((r) => r.url.endsWith('/feedback/f1/vote'))).toBe(true);
    await user.click(screen.getByRole('button', { name: /Suggest an idea/ }));
    await user.type(screen.getByLabelText('Your idea'), 'Offline photos');
    await user.click(screen.getByRole('button', { name: 'Suggest it' }));
    expect(await screen.findByText(/Your idea is on the board/)).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/feedback'))!
      .clone()
      .json()) as { kind: string; page: string };
    expect(body).toMatchObject({ kind: 'idea', page: '/ideas' });
  });

  it('shows ideas in columns by status, most votes first, and lets admins move them', async () => {
    const seen = mockApi({
      'GET /feedback': () =>
        json({
          data: [
            { ...idea, id: 'a', title: 'Fewer clicks', status: 'new', votes: 2 },
            { ...idea, id: 'b', title: 'Dark mode', status: 'new', votes: 9 },
            { ...idea, id: 'c', title: 'Payroll export', status: 'planned', votes: 5 },
          ],
          can_manage: true,
        }),
      'PUT /feedback/a': () => json({ data: { ...idea, id: 'a', status: 'working' } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/ideas', <IdeasPage />)], '/ideas');
    const fresh = await screen.findByRole('region', { name: 'New' });
    const titles = (await within(fresh).findAllByText(/Fewer clicks|Dark mode/)).map(
      (n) => n.textContent,
    );
    expect(titles).toEqual(['Dark mode', 'Fewer clicks']);
    expect(
      within(screen.getByRole('region', { name: 'Planned' })).getByText('Payroll export'),
    ).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('Status of Fewer clicks'), 'working');
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'PUT' && r.url.endsWith('/feedback/a'))).toBe(true),
    );
  });
});

describe('IdeasPage rewards (Sprint 46B)', () => {
  it('shows your contributions and badges, and asks before thanking you by name', async () => {
    const seen = mockApi({
      'GET /feedback': () => json({ data: [idea], can_manage: false }),
      'GET /feedback/mine': () =>
        json({
          data: {
            counts: { shared: 3, taken_on: 2, shipped: 1 },
            rewards_minor: 10000,
            credited: 1,
            badges: [
              {
                key: 'first_step',
                name: 'First step',
                why: 'Shared your first idea',
                earned: true,
              },
              { key: 'bug_hunter', name: 'Bug hunter', why: 'Five issues taken on', earned: false },
            ],
          },
        }),
      'GET /feedback/similar': () => json({ data: [] }),
      'POST /feedback': () => json({ data: { ...idea, id: 'f2' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/ideas', <IdeasPage />)], '/ideas');
    const panel = await screen.findByRole('region', { name: 'Your contributions' });
    expect(panel).toHaveTextContent('R 100.00');
    expect(panel).toHaveTextContent('1 of 2');
    expect(within(panel).getByText('First step').parentElement ?? panel).toHaveTextContent(
      'earned',
    );
    expect(panel).toHaveTextContent('not yet: Five issues taken on');

    await user.click(screen.getByRole('button', { name: /Suggest an idea/ }));
    const credit = screen.getByRole('checkbox', { name: /Thank me by name/ });
    expect(credit).not.toBeChecked();
    await user.click(credit);
    await user.type(screen.getByLabelText('Your idea'), 'Offline photos');
    await user.click(screen.getByRole('button', { name: 'Suggest it' }));
    await screen.findByText(/Your idea is on the board/);
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/feedback'))!
      .clone()
      .json()) as { credit_me: boolean };
    expect(body.credit_me).toBe(true);
  });
});

describe('staff from a spreadsheet', () => {
  it('finds email addresses and cell numbers in any column, once', () => {
    const csv =
      'Name,Email,Cell\nThabo,thabo@ekasi.co.za,082 123 4567\nNomsa,"nomsa@ekasi.co.za",\nThabo again,thabo@ekasi.co.za,\nHeader,Not an email,123';
    expect(contactsFromCsv(csv)).toEqual([
      'thabo@ekasi.co.za',
      '082 123 4567',
      'nomsa@ekasi.co.za',
    ]);
  });
});

describe('client import', () => {
  it('checks the file first, then adds the good rows', async () => {
    const saves: boolean[] = [];
    mockApi({
      'GET /companies': () =>
        json({
          data: [
            {
              id: 'c1',
              name: 'Ekasi iT Solutions',
              brand_color: null,
              logo_url: null,
              wording: {},
              addresses: [],
            },
          ],
          wording_terms: {},
        }),
      'GET /clients': () => json({ data: [], can_manage: true }),
    });
    // jsdom can't send multipart bodies through fetch, so the upload call itself is stubbed.
    vi.spyOn(api, 'POST').mockImplementation((async (path: string, init: { body: FormData }) => {
      expect(path).toBe('/clients/import');
      const save = init.body.get('save') === '1';
      saves.push(save);
      return {
        response: new Response(),
        data: {
          data: {
            rows: [
              {
                row: 2,
                name: 'Orlando Clinic',
                contact: 'admin@orlando.co.za',
                company: null,
                status: 'new',
                message: 'Will be added.',
              },
              {
                row: 3,
                name: '',
                contact: 'x@y.co.za',
                company: null,
                status: 'error',
                message: 'No name.',
              },
            ],
            new: 1,
            added_to_company: 0,
            errors: 1,
            saved: save,
          },
        },
      };
    }) as never);
    const user = userEvent.setup();
    renderRoutes([at('/clients', <ClientsPage />)], '/clients');
    await user.click(await screen.findByRole('button', { name: 'Import from a spreadsheet' }));
    await user.upload(
      screen.getByLabelText('Spreadsheet (CSV)'),
      new File(['Name,Email\nOrlando Clinic,admin@orlando.co.za\n'], 'clients.csv', {
        type: 'text/csv',
      }),
    );
    await user.click(screen.getByRole('button', { name: 'Check it' }));
    expect(await screen.findByText('No name.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Add 1 client' }));
    expect(await screen.findByText(/Done:/)).toBeInTheDocument();
    expect(saves).toEqual([false, true]);
  });
});
