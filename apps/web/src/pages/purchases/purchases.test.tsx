import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { requestSteps, parseRand, draftTotals } from '../../lib/purchasing';
import { sourceLink } from '../../lib/approvals';
import { AskToBuy } from './AskToBuy';
import { PurchasesPage } from './PurchasesPage';
import { ReceivePanel } from './ReceivePanel';

// jsdom's File can't travel through Node's fetch, so the upload itself is stubbed.
vi.mock('../../lib/purchasing', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../lib/purchasing')>()),
  uploadPhoto: vi.fn(async () => ({
    id: 'p1',
    name: 'shelf.jpg',
    mime: 'image/jpeg',
    size: 10,
    url: 'blob:x',
    shows_inline: true,
  })),
}));

afterEach(() => vi.unstubAllGlobals());

const me = (perms: string[]) => ({
  user: { id: 'u1', name: 'Thabo' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
});

describe('purchasing words and sums', () => {
  it('shows how far a request got', () => {
    expect(requestSteps('awaiting_approval', null).map((s) => s.state)).toEqual([
      'done',
      'now',
      'later',
      'later',
    ]);
    expect(requestSteps('ordered', 'part_received').map((s) => s.label)).toEqual([
      'Asked',
      'Approved',
      'Ordered',
      'Part arrived',
    ]);
    expect(requestSteps('declined', null)[1]).toEqual({ label: 'Not approved', state: 'stopped' });
  });

  it('reads typed rand and adds up VAT like the server', () => {
    expect(parseRand('R 1 899,50')).toBe(189950);
    expect(parseRand('abc')).toBeNull();
    const lines = [
      {
        key: 'a',
        description: 'Cable',
        quantity_milli: 2000,
        unit_price_minor: 189900,
        vat_code: 'standard' as const,
      },
    ];
    expect(draftTotals(lines, true, true)).toEqual({
      subtotal_minor: 330261,
      vat_minor: 49539,
      total_minor: 379800,
    });
  });

  it('links an approval back to the purchase request', () => {
    expect(sourceLink({ module: 'purchasing', id: 'r1' })).toEqual({
      to: '/purchases/requests/r1',
      label: 'Open the request and its photos',
    });
    expect(sourceLink(null)).toBeNull();
  });
});

describe('asking to buy from the phone', () => {
  it('takes a photo, fills in from it, and asks for approval in one tap', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'GET /me': () => json({ data: me(['purchasing.request.create']) }),
      'GET /jobs': () => json({ data: [] }),
      'POST /purchasing/photos/p1/read': () =>
        json({
          data: {
            title: 'Cable for block B',
            supplier_name: 'Builders Warehouse',
            prices_include_vat: true,
            lines: [
              { description: 'Cat6 cable', quantity_milli: 2000, unit_price_minor: 189900 },
              { description: 'RJ45 connectors', quantity_milli: 1000, unit_price_minor: null },
            ],
          },
        }),
      'POST /purchasing/requests': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: { id: 'r1' } }, 201);
      },
      'GET /purchasing/requests/r1': () => json({ data: null }),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/purchases/new', <AskToBuy />), at('/purchases/requests/:id', <p>Request page</p>)],
      '/purchases/new',
    );
    await screen.findByRole('heading', { name: 'Ask to buy something' });
    await waitFor(() =>
      expect(screen.getByRole('button', { name: /Take a photo/ })).toHaveProperty(
        'disabled',
        false,
      ),
    );
    await user.upload(
      screen.getByTestId('photo-input'),
      new File(['x'], 'shelf.jpg', { type: 'image/jpeg' }),
    );
    await user.click(await screen.findByRole('button', { name: /Fill in from the photo/ }));
    expect(await screen.findByText(/One line has no price in the photo/)).toBeTruthy();
    expect(screen.getByRole('textbox', { name: 'What do you need?' })).toHaveProperty(
      'value',
      'Cable for block B',
    );
    await user.type(screen.getByRole('textbox', { name: 'Price each, line 2' }), '345');
    await user.click(screen.getByRole('button', { name: /Ask for approval/ }));
    await screen.findByText('Request page');
    expect(sent).toMatchObject({
      company_id: 'c1',
      ask: true,
      title: 'Cable for block B',
      supplier_name: 'Builders Warehouse',
      prices_include_vat: true,
      photo_ids: ['p1'],
      lines: [
        { description: 'Cat6 cable', quantity_milli: 2000, unit_price_minor: 189900 },
        { description: 'RJ45 connectors', quantity_milli: 1000, unit_price_minor: 34500 },
      ],
    });
  });
});

describe('the purchases page', () => {
  it('opens on what’s ready to order for a buyer, with a count', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: me([
            'purchasing.request.create',
            'purchasing.order.manage',
            'purchasing.purchase.view',
            'purchasing.goods.receive',
          ]),
        }),
      'GET /purchasing/requests': () =>
        json({
          data: {
            requests: [
              {
                id: 'r1',
                number: 'PR-0001',
                status: 'approved',
                title: 'Cable',
                total_minor: 414300,
                supplier_name: 'Builders',
                needed_by: null,
                requested_by_name: 'Thabo',
                requested_at: '2026-12-23T08:00:00Z',
                photo_count: 2,
                order_id: null,
                order_number: null,
              },
            ],
            to_order_count: 1,
            can_see_all: true,
            can_order: true,
          },
        }),
    });
    renderRoutes([at('/purchases', <PurchasesPage />)], '/purchases');
    expect(await screen.findByRole('tab', { name: /Ready to order\s*1/ })).toHaveProperty(
      'ariaSelected',
      'true',
    );
    expect(screen.getByText('R 4 143.00')).toBeTruthy();
    expect(screen.getByLabelText('2 photos')).toBeTruthy();
  });
});

describe('recording a delivery', () => {
  it('starts at what’s still to come and asks what’s wrong when less arrives', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'POST /purchasing/orders/o1/receive': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: { id: 'o1' } }, 201);
      },
    });
    const done = vi.fn();
    const order = {
      id: 'o1',
      company_id: 'c1',
      lines: [
        { id: 'l1', description: 'Cat6 cable', quantity_milli: 2000, received_milli: 0 },
        { id: 'l2', description: 'Connectors', quantity_milli: 10000, received_milli: 4000 },
      ],
    } as never;
    const user = userEvent.setup();
    renderRoutes([at('/x', <ReceivePanel order={order} onDone={done} />)], '/x');
    expect(screen.getByRole('button', { name: /Everything arrived/ })).toBeTruthy();
    expect(screen.getByText('6 still to come (4 already here)')).toBeTruthy();
    const plugs = screen.getByRole('textbox', { name: 'How many arrived: Connectors' });
    await user.clear(plugs);
    await user.type(plugs, '5');
    await user.type(
      screen.getByRole('textbox', { name: 'Anything wrong with Connectors' }),
      '1 box short',
    );
    await user.click(screen.getByRole('button', { name: /Save what arrived/ }));
    await waitFor(() => expect(done).toHaveBeenCalled());
    expect(sent).toMatchObject({
      lines: [
        { line_id: 'l1', quantity_milli: 2000, problem: null },
        { line_id: 'l2', quantity_milli: 5000, problem: '1 box short' },
      ],
    });
  });
});
