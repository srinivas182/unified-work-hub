import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { DashboardPage } from './DashboardPage';
import { SearchPage } from './SearchPage';

afterEach(() => vi.unstubAllGlobals());

const counts = { open: 4, overdue: 1, due_today: 2, unassigned: 1, created_7d: 6, done_7d: 3 };
const group = {
  view: 'group',
  views: ['me', 'team', 'company', 'group'],
  company_id: null,
  companies: [
    { id: 'c1', name: 'Ekasi iT Solutions' },
    { id: 'c2', name: 'Julocode' },
  ],
  jobs: counts,
  time_targets: { late: 1, at_risk: 0, met_30d: 9, missed_30d: 1, met_rate: 90 },
  approvals: { pending: 2, oldest_since: null, by_company: {} },
  approvals_for_me: {
    count: 1,
    items: [{ id: 'a1', title: 'Quote Q-1042', amount_text: 'R185 000,00', requested_by: 'Sipho' }],
  },
  companies_table: [
    {
      company_id: 'c1',
      name: 'Ekasi iT Solutions',
      open: 3,
      overdue: 1,
      due_today: 2,
      done_7d: 2,
      late: 1,
      at_risk: 0,
      met_rate: 88,
      approvals_pending: 2,
    },
    {
      company_id: 'c2',
      name: 'Julocode',
      open: 1,
      overdue: 0,
      due_today: 0,
      done_7d: 1,
      late: 0,
      at_risk: 0,
      met_rate: 100,
      approvals_pending: 0,
    },
  ],
  late: [
    {
      id: 'j1',
      reference: 'EKA-42',
      title: 'Campus Wi-Fi',
      status_name: 'In progress',
      status_category: 'active',
      company_id: 'c1',
      due_at: null,
      owner_id: 'u2',
      owner_name: 'Sipho',
    },
  ],
};

describe('DashboardPage', () => {
  it('shows the group side by side and filters to one company', async () => {
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            user: {
              id: 'u1',
              name: 'Muzi Dlamini',
              email: null,
              phone: null,
              email_verified: true,
              two_factor_enabled: true,
            },
            workspace: null,
            memberships: [],
            permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
          },
        }),
      'GET /dashboard': () => json(group),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <DashboardPage />)], '/');

    expect(await screen.findByRole('heading', { name: 'Hello, Muzi' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Group' })).toHaveAttribute('aria-selected', 'true');
    expect(screen.getByText('90%')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'EKA-42 · Campus Wi-Fi' })).toHaveAttribute(
      'href',
      '/jobs/j1',
    );
    await user.selectOptions(screen.getByLabelText('Company'), 'c2');
    await waitFor(() => expect(seen.some((r) => r.url.includes('company_id=c2'))).toBe(true));
  });
});

describe('SearchPage', () => {
  it('groups results by kind', async () => {
    mockApi({
      'GET /search': () =>
        json({
          jobs: [
            { id: 'j1', reference: 'EKA-42', title: 'Campus Wi-Fi', status_name: 'In progress' },
          ],
          conversations: [
            {
              id: 'm1',
              subject: 'Wi-Fi down',
              contact: 'Thandi',
              channel: 'whatsapp',
              status: 'open',
              last_message_at: null,
            },
          ],
          documents: [],
        }),
    });
    renderRoutes([at('/search', <SearchPage />)], '/search?q=wi-fi');
    expect(await screen.findByRole('link', { name: 'EKA-42 · Campus Wi-Fi' })).toBeInTheDocument();
    expect(screen.getByText(/WhatsApp · Thandi/)).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Documents' })).toBeNull();
  });
});
