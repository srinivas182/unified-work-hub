import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { FirstSteps } from './FirstSteps';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Lindiwe' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Mokoena Inc' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['setup.company.run'] },
    guest_company_ids: [],
  },
};

describe('first steps', () => {
  it('ticks off what happened, links what is left, and asks what was hard', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /setup/first-steps': () =>
        json({
          data: {
            pack: 'legal',
            pack_name: 'Professional services',
            started_at: '2027-01-13T07:00:00Z',
            done: 2,
            total: 3,
            minutes_to_finish: null,
            steps: [
              {
                key: 'setup.company.applied',
                label: 'Set up from the pack',
                link: '/setup',
                done_at: '2027-01-13T07:00:00Z',
                minutes: 0,
              },
              {
                key: 'work.job.created',
                label: 'Open your first matter',
                link: '/jobs',
                done_at: '2027-01-13T07:04:00Z',
                minutes: 4,
              },
              {
                key: 'billing.invoice.created',
                label: 'Bill a matter',
                link: '/invoices',
                done_at: null,
                minutes: null,
              },
            ],
          },
        }),
    });
    renderRoutes([at('/', <FirstSteps />)], '/');
    expect(await screen.findByText('2 of 3')).toBeInTheDocument();
    expect(screen.getByText('4 min')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Bill a matter' })).toHaveAttribute(
      'href',
      '/invoices',
    );
    expect(screen.getByRole('link', { name: /Something hard or missing/ })).toBeInTheDocument();
  });

  it('follows the company picked on Home and names it when there are several (53G)', async () => {
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            ...me,
            workspace: {
              ...me.workspace,
              companies: [
                { id: 'c1', name: 'Ekasi iT Solutions' },
                { id: 'c2', name: 'Bright Start ECD Centre' },
              ],
            },
            permissions: { ...me.permissions, owner: true },
          },
        }),
      'GET /companies': () =>
        json({
          data: [
            { id: 'c1', name: 'Ekasi iT Solutions' },
            { id: 'c2', name: 'Bright Start ECD Centre' },
          ],
          wording_terms: {},
        }),
      'GET /setup/first-steps': () =>
        json({
          data: {
            pack: 'it-services',
            pack_name: 'IT support and networks',
            started_at: null,
            done: 0,
            total: 1,
            minutes_to_finish: null,
            steps: [
              { key: 'a', label: 'Add a client', link: '/clients', done_at: null, minutes: null },
            ],
          },
        }),
    });
    renderRoutes([at('/', <FirstSteps companyId="c1" />)], '/');
    expect(await screen.findByText(/for Ekasi iT Solutions/)).toBeInTheDocument();
    expect(seen.some((r) => r.url.includes('first-steps?company_id=c1'))).toBe(true);
  });
});
