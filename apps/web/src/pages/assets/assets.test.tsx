import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { dueWords, type Asset, type AssetShow } from '../../lib/assets';
import { AssetsPage } from './AssetsPage';
import { AssetPage } from './AssetPage';

afterEach(() => vi.unstubAllGlobals());

const me = (perms: string[]) => ({
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
});
const hilux: Asset = {
  id: 'a1',
  company_id: 'c1',
  tag: 'A-0003',
  name: 'Toyota Hilux, CA 123-456',
  kind: 'vehicle',
  category: null,
  make: 'Toyota',
  model: 'Hilux 2.4 GD-6',
  serial: null,
  location: null,
  holder_id: 'u2',
  holder: 'Sipho Mokoena',
  status: 'in_use',
  bought_on: null,
  cost_minor: 54_990_000,
  warranty_until: null,
  meter_unit: 'km',
  meter_reading: 44120,
  meter_read_at: null,
  notes: null,
  maintenance: 'due',
  next: {
    plan_id: 'p1',
    name: 'Service',
    state: 'due',
    due_on: '2027-06-01',
    due_meter: 45000,
    left_days: 132,
    left_meter: 880,
  },
};

describe('asset words', () => {
  it('says when maintenance is due by date or reading', () => {
    expect(dueWords(hilux.next!, 'km')).toBe('Service in 132 days or at 45 000 km (880 to go)');
    expect(
      dueWords({ ...hilux.next!, left_days: -3, due_meter: null, left_meter: null }, null),
    ).toBe('Service 3 days late');
  });
});

describe('equipment and vehicles', () => {
  it('lists what is owned with the next maintenance, and shows maintenance due first', async () => {
    mockApi({
      'GET /me': () => json({ data: me(['assets.asset.view']) }),
      'GET /assets': () =>
        json({
          data: [hilux],
          summary: { assets: 1, value_minor: 54_990_000, due: 1, overdue: 0, in_repair: 0 },
        }),
      'GET /assets/maintenance': () =>
        json({
          data: [
            {
              ...hilux.next!,
              id: 'p1',
              asset_id: 'a1',
              every_months: 12,
              every_meter: 15000,
              every: 'every 12 months or 15 000 km, whichever comes first',
              last_done_on: null,
              last_done_meter: 30000,
              lead_days: 14,
              lead_meter: 1000,
              make_job: true,
              owner_id: null,
              checklist: null,
              job_id: 'j9',
              active: true,
              meter_unit: 'km',
              asset: { id: 'a1', tag: 'A-0003', name: 'Toyota Hilux, CA 123-456', kind: 'vehicle' },
            },
          ],
        }),
    });
    renderRoutes([at('/assets', <AssetsPage />)], '/assets');
    expect(
      await screen.findByText('Service in 132 days or at 45 000 km (880 to go)'),
    ).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Add/ })).toBeNull();
    await userEvent.click(screen.getByRole('tab', { name: 'Maintenance' }));
    expect(await screen.findByRole('link', { name: 'Job open' })).toHaveAttribute(
      'href',
      '/jobs/j9',
    );
  });

  it('makes the maintenance job now from the asset page', async () => {
    let made = false;
    const show: AssetShow = {
      ...hilux,
      plans: [
        {
          ...hilux.next!,
          id: 'p1',
          asset_id: 'a1',
          every_months: 12,
          every_meter: 15000,
          every: 'every 12 months or 15 000 km, whichever comes first',
          last_done_on: '2026-06-01',
          last_done_meter: 30000,
          lead_days: 14,
          lead_meter: 1000,
          make_job: true,
          owner_id: null,
          owner: null,
          checklist: null,
          job_id: null,
          active: true,
          meter_unit: 'km',
        },
      ],
      events: [
        {
          id: 'e1',
          kind: 'reading',
          on: '2027-01-20',
          meter: 44120,
          cost_minor: null,
          job_id: null,
          note: null,
          by: 'Sipho Mokoena',
        },
      ],
      can_manage: true,
      can_maintain: true,
      can_report: true,
    };
    mockApi({
      'GET /me': () => json({ data: me(['assets.asset.manage', 'assets.maintenance.manage']) }),
      'GET /assets/a1': () => json({ data: show }),
      'POST /asset-plans/p1/job': () => {
        made = true;
        return json({ data: {} }, 201);
      },
    });
    renderRoutes([at('/assets/:id', <AssetPage />)], '/assets/a1');
    const plan = (await screen.findByRole('heading', { name: 'Service' })).closest('article')!;
    expect(
      within(plan).getByText('Every 12 months or 15 000 km, whichever comes first'),
    ).toBeInTheDocument();
    expect(screen.getByText('44 120 km')).toBeInTheDocument();
    await userEvent.click(within(plan).getByRole('button', { name: 'Make the job now' }));
    expect(made).toBe(true);
  });
});
