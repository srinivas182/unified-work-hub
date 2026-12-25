import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { qty, toMilli, toMinor, type StockItem, type StockPlace } from '../../lib/stock';
import { StockPage } from './StockPage';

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
