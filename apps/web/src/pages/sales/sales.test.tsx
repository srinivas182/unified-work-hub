import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { moveLocally, rands, type Board } from '../../lib/sales';
import { SalesPage } from './SalesPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['sales.deal.view', 'sales.deal.manage', 'sales.pipeline.manage'] },
    guest_company_ids: [],
  },
};

const deal = (id: string, stage: string, title: string, value: number, stuck = false) => ({
  id,
  company_id: 'c1',
  stage_id: stage,
  title,
  value_minor: value,
  currency: 'ZAR',
  status: 'open',
  lost_reason: null,
  client: { id: 'cl1', name: 'Orlando Clinic' },
  owner: { id: 'u1', name: 'Sipho Dube' },
  expected_close_on: null,
  days_in_stage: stuck ? 9 : 1,
  days_quiet: stuck ? 9 : 1,
  stuck,
  source: null,
});
const column = (
  id: string,
  name: string,
  kind: string,
  probability: number,
  deals: ReturnType<typeof deal>[],
) => {
  const total = deals.reduce((s, d) => s + d.value_minor, 0);
  return {
    id,
    name,
    position: 0,
    kind,
    probability,
    stuck_after_days: 7,
    remind_after_days: 3,
    deals,
    count: deals.length,
    total_minor: total,
    weighted_minor: Math.floor((total * probability) / 100),
  };
};
const board: Board = {
  company_id: 'c1',
  stages: [
    column('s1', 'New enquiry', 'open', 10, [deal('d1', 's1', 'Printers', 1200000)]),
    column('s2', 'Quote sent', 'open', 50, [
      deal('d2', 's2', 'Wi-Fi for the clinic', 4500000, true),
    ]),
    column('s3', 'Won', 'won', 100, []),
    column('s4', 'Lost', 'lost', 0, []),
  ] as Board['stages'],
  summary: {
    open_count: 2,
    open_minor: 5700000,
    forecast_minor: 2370000,
    stuck_count: 1,
    won_minor_30d: 0,
  },
  can_manage: true,
  can_change_stages: true,
};

describe('sales board', () => {
  it('writes money the way people read it, and moves deals before the server answers', () => {
    expect(rands(4500000)).toBe('R 45 000');
    const moved = moveLocally(board, 'd1', 's2');
    expect(moved.stages[1]!.count).toBe(2);
    expect(moved.stages[1]!.weighted_minor).toBe(2850000);
    expect(moved.stages[0]!.count).toBe(0);
  });

  it('shows value per stage, makes quiet deals glow, and moves a deal from the keyboard', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /sales/board': () => json({ data: board }),
      'PATCH /sales/deals/d1': () => json({ data: {} }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/sales', <SalesPage />)], '/sales');

    const quote = await screen.findByRole('listitem', { name: 'Quote sent: 1 deals, R 45 000' });
    expect(within(quote).getByText('Quiet 9 days')).toBeTruthy();
    expect(screen.getByText('R 23 700')).toBeTruthy();
    expect(screen.getByText('Glowing on the board')).toBeTruthy();

    await user.selectOptions(screen.getByLabelText('Move Printers to'), 's2');
    await waitFor(() => expect(seen.some((r) => r.method === 'PATCH')).toBe(true));
    expect(
      await seen
        .find((r) => r.method === 'PATCH')!
        .clone()
        .json(),
    ).toEqual({ stage_id: 's2' });
  });

  it('edits stages as sentences', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /sales/board': () => json({ data: board }),
      'PUT /sales/stages': () => json({ data: [] }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/sales', <SalesPage />)], '/sales');
    await user.click(await screen.findByRole('button', { name: /Stages and follow-ups/ }));
    const dialog = screen.getByRole('dialog', { name: 'Stages and follow-ups' });
    const remind = within(dialog).getByLabelText('Remind after for Quote sent');
    await user.clear(remind);
    await user.type(remind, '2');
    await user.click(within(dialog).getByRole('button', { name: 'Save stages' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as { stages: { name: string; remind_after_days: number }[] };
    expect(body.stages.map((s) => s.name)).toEqual(['New enquiry', 'Quote sent']);
    expect(body.stages[1]!.remind_after_days).toBe(2);
  });
});
