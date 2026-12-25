import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { qty, toMilli, toMinor, type StockItem, type StockPlace } from '../../lib/stock';
import { StockPage } from './StockPage';
import { JobParts } from './JobParts';

afterEach(() => vi.unstubAllGlobals());

const me = (perms: string[]) => ({
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
});
const item = (over: Partial<StockItem> = {}): StockItem => ({
  id: 'i1',
  company_id: 'c1',
  sku: 'CAT6-305',
  name: 'Cat6 cable, 305 m box',
  unit: 'box',
  barcode: '6001234567890',
  category: 'Cabling',
  cost_minor: 180000,
  sell_price_minor: null,
  supplier_id: null,
  supplier_name: null,
  reorder_level_milli: 4000,
  reorder_to_milli: 10000,
  notes: null,
  archived: false,
  on_hand_milli: 3000,
  here_milli: null,
  value_minor: 540000,
  low: true,
  low_places: 0,
  below_zero: false,
  ...over,
});
const places: StockPlace[] = [
  {
    id: 'p1',
    name: 'Main store',
    kind: 'store',
    holder_id: null,
    holder: null,
    archived: false,
    receives_deliveries: true,
    lines: 1,
    value_minor: 360000,
    low: 0,
  },
  {
    id: 'p2',
    name: 'Van 1 (Sipho)',
    kind: 'van',
    holder_id: 'u1',
    holder: 'Sipho',
    archived: false,
    receives_deliveries: false,
    lines: 1,
    value_minor: 180000,
    low: 1,
  },
];

describe('stock words', () => {
  it('reads and writes quantities and money the way people type them', () => {
    expect(toMilli('2,5')).toBe(2500);
    expect(toMilli('12')).toBe(12000);
    expect(toMilli('abc')).toBeNull();
    expect(qty(2500)).toBe('2.5');
    expect(qty(1250000)).toBe('1 250');
    expect(toMinor('R 1 800.50')).toBe(180050);
  });
});

describe('stock page', () => {
  it('shows what is low first, and counts a place with live differences', async () => {
    let counted: Record<string, unknown> = {};
    mockApi({
      'GET /me': () => json({ data: me(['stock.item.view', 'stock.movement.record']) }),
      'GET /stock/items': (r) => {
        const loc = new URL(r.url).searchParams.get('location_id');
        return json({
          data: [
            item(loc ? { here_milli: 2000 } : {}),
            item({
              id: 'i2',
              sku: 'RJ45-100',
              name: 'RJ45 plugs, bag of 100',
              unit: 'bag',
              low: false,
              on_hand_milli: 20000,
              value_minor: 190000,
              here_milli: loc ? 20000 : null,
            }),
          ],
          summary: { items: 2, value_minor: 730000, low: 1, below_zero: 0 },
        });
      },
      'GET /stock/locations': () => json({ data: places }),
      'POST /stock/counts': async (r) => {
        counted = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: {
              counted: 1,
              value_minor: -180000,
              differences: [
                {
                  item_id: 'i1',
                  name: 'Cat6 cable, 305 m box',
                  was_milli: 2000,
                  counted_milli: 1000,
                  difference_milli: -1000,
                  value_minor: -180000,
                },
              ],
            },
          },
          201,
        );
      },
    });
    renderRoutes([at('/stock', <StockPage />)], '/stock');
    expect(await screen.findByText('R 7 300.00')).toBeInTheDocument();
    const table = screen.getByRole('table');
    expect(within(table).getByText('Low')).toBeInTheDocument();
    // No "Add item" for someone who can't manage stock.
    expect(screen.queryByRole('button', { name: /Add item/ })).toBeNull();

    await userEvent.click(screen.getByRole('button', { name: /Count/ }));
    const dialog = await screen.findByRole('dialog', { name: 'Count stock' });
    await userEvent.type(
      await within(dialog).findByLabelText('Counted Cat6 cable, 305 m box'),
      '1',
    );
    expect(within(dialog).getByText('-1')).toBeInTheDocument();
    expect(within(dialog).getByText('1 of 2 counted')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save the count' }));
    expect(await within(dialog).findByText(/1 difference, worth/)).toBeInTheDocument();
    expect(counted).toMatchObject({
      location_id: 'p1',
      lines: [{ item_id: 'i1', counted_milli: 1000 }],
    });
  });

  it('walks a new company through setting up', async () => {
    mockApi({
      'GET /me': () => json({ data: me(['stock.item.manage']) }),
      'GET /stock/items': () =>
        json({ data: [], summary: { items: 0, value_minor: 0, low: 0, below_zero: 0 } }),
      'GET /stock/locations': () => json({ data: [] }),
    });
    renderRoutes([at('/stock', <StockPage />)], '/stock');
    expect(await screen.findByText('Set up stock in two steps')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Add a place' }));
    const dialog = await screen.findByRole('dialog', { name: 'Add a place for stock' });
    await userEvent.click(within(dialog).getByText('Van'));
    await waitFor(() =>
      expect(within(dialog).getByPlaceholderText('Van 1 (Sipho)')).toBeInTheDocument(),
    );
  });
});

describe('reorder', () => {
  it('asks to buy what is running low from its usual supplier, at the chosen quantity', async () => {
    let asked: Record<string, unknown> = {};
    const low = {
      id: 'r1',
      kind: 'buy',
      state: 'open',
      item_id: 'i1',
      sku: 'CAT6-305',
      name: 'Cat6 cable, 305 m box',
      unit: 'box',
      place: null,
      location_id: null,
      on_hand_milli: 3000,
      suggested_milli: 7000,
      cost_minor: 180000,
      supplier_id: 's1',
      supplier: 'Rectron',
      in_store_milli: 3000,
      request_id: null,
      request_number: null,
      raised_at: '2026-12-22T10:00:00+02:00',
    };
    mockApi({
      'GET /me': () => json({ data: me(['stock.item.view', 'stock.movement.record']) }),
      'GET /stock/items': () =>
        json({ data: [item()], summary: { items: 1, value_minor: 540000, low: 1, below_zero: 0 } }),
      'GET /stock/locations': () => json({ data: places }),
      'GET /stock/reorders': () =>
        json({
          data: {
            buy: [low],
            fill: [],
            requested: [],
            from_place: { id: 'p1', name: 'Main store' },
          },
        }),
      'POST /stock/reorders/request': async (r) => {
        asked = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: [
              {
                id: 'pr1',
                number: 'PR-0012',
                status: 'approved',
                total_minor: 1440000,
                supplier: 'Rectron',
                lines: 1,
              },
            ],
          },
          201,
        );
      },
    });
    renderRoutes([at('/stock', <StockPage />)], '/stock?view=reorder');
    expect(await screen.findByRole('heading', { name: 'Rectron' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /^Reorder/ })).toHaveAttribute('aria-selected', 'true');
    const box = screen.getByLabelText('How many Cat6 cable, 305 m box to order');
    await userEvent.clear(box);
    await userEvent.type(box, '8');
    expect(screen.getByText('About R 14 400.00 excl. VAT')).toBeInTheDocument();
    // Someone who can't dismiss doesn't see "Not now".
    expect(screen.queryByRole('button', { name: 'Not now' })).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Ask to buy it from Rectron' }));
    expect(await screen.findByText(/approved and ready to order/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'PR-0012' })).toHaveAttribute(
      'href',
      '/purchases/requests/pr1',
    );
    expect(asked).toMatchObject({
      send: true,
      lines: [{ reorder_id: 'r1', quantity_milli: 8000 }],
    });
  });
});

describe('parts on a job', () => {
  it('uses parts from my van and shows what the job has used', async () => {
    let used: Record<string, unknown> = {};
    const parts = {
      job_id: 'j1',
      company_id: 'c1',
      lines: [] as unknown[],
      total_minor: 0,
      my_place: { id: 'p2', name: 'Van 1 (Sipho)', kind: 'van' },
      places: [
        { id: 'p1', name: 'Main store', kind: 'store' },
        { id: 'p2', name: 'Van 1 (Sipho)', kind: 'van' },
      ],
      can_use: true,
    };
    mockApi({
      'GET /me': () => json({ data: me(['stock.item.view', 'stock.part.use']) }),
      'GET /stock/jobs/j1/parts': () => json({ data: parts }),
      'GET /stock/items': () =>
        json({
          data: [item({ here_milli: 2000 })],
          summary: { items: 1, value_minor: 0, low: 0, below_zero: 0 },
        }),
      'POST /stock/jobs/j1/parts': async (r) => {
        used = (await r.json()) as Record<string, unknown>;
        parts.lines = [
          {
            item_id: 'i1',
            name: 'Cat6 cable, 305 m box',
            sku: 'CAT6-305',
            unit: 'box',
            used_milli: 2000,
            value_minor: 360000,
            last_at: null,
          },
        ];
        parts.total_minor = 360000;
        return json({ data: parts }, 201);
      },
    });
    renderRoutes([at('/jobs/j1', <JobParts job={{ id: 'j1', company_id: 'c1' }} />)], '/jobs/j1');
    expect(await screen.findByText(/They come off Van 1 \(Sipho\)/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Use parts/ }));
    const dialog = await screen.findByRole('dialog', { name: 'Use parts on this job' });
    await userEvent.type(within(dialog).getByLabelText('Add a part'), '6001234567890{Enter}');
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'More Cat6 cable, 305 m box' }),
    );
    expect(within(dialog).getByText('2 box in Van 1 (Sipho)')).toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Use it' }));
    expect(await screen.findAllByText('R 3 600.00')).toHaveLength(2); // the line and the total
    expect(used).toMatchObject({
      location_id: 'p2',
      lines: [{ item_id: 'i1', quantity_milli: 2000 }],
    });
  });
});
