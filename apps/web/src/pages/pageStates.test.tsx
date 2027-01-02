import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderApp } from '../test/render';
import { confirmStore } from '../lib/confirm';
import { TriagePage } from './routing/TriagePage';
import { ClaimPage } from './expenses/ClaimPage';
import { StockPage } from './stock/StockPage';

/* UX batch B on real pages: no endless "Loading…", Try again, and dialogs that keep typing. */

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  confirmStore.answer(false);
});

const down = () =>
  json(
    { type: 'about:blank', title: 'Server Error', status: 503, detail: 'Upstream timeout' },
    503,
  );

describe('a page whose list fails to load', () => {
  it('says so in plain words and Try again loads it', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    let calls = 0;
    mockApi({
      'GET /routing/requests': () => {
        calls += 1;
        return calls === 1 ? down() : json({ data: [], waiting: 0 });
      },
    });
    renderApp([at('/routing/triage', <TriagePage />)], '/routing/triage');
    expect(await screen.findByText('This page didn’t load')).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('Something went wrong on our side');
    expect(screen.queryByText(/Upstream timeout/)).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('Nothing to sort')).toBeInTheDocument();
  });
});

describe('a detail page', () => {
  it('offers Try again when the server stumbles, and its own words when it isn’t there', async () => {
    let calls = 0;
    mockApi({
      'GET /expenses/x1': () => {
        calls += 1;
        return calls === 1
          ? down()
          : json({ type: 'about:blank', title: 'Not found', status: 404, detail: 'No.' }, 404);
      },
    });
    renderApp([at('/expenses/:id', <ClaimPage />)], '/expenses/x1');
    expect(await screen.findByText('This didn’t load')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(
      await screen.findByText('That claim isn’t there, or you can’t see it.'),
    ).toBeInTheDocument();
  });
});

describe('a form dialog on a page', () => {
  it('keeps what was typed when the backdrop is tapped', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Sipho' },
            workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi' }] },
            memberships: [],
            permissions: {
              owner: false,
              group: [],
              companies: { c1: ['stock.item.manage'] },
              guest_company_ids: [],
            },
          },
        }),
      'GET /stock/items': () =>
        json({ data: [], summary: { items: 0, value_minor: 0, low: 0, below_zero: 0 } }),
      'GET /stock/locations': () => json({ data: [] }),
    });
    renderApp([at('/stock', <StockPage />)], '/stock');
    await userEvent.click(await screen.findByRole('button', { name: 'Add a place' }));
    const dialog = await screen.findByRole('dialog', { name: 'Add a place for stock' });
    const name = within(dialog).getAllByRole('textbox')[0]!;
    await userEvent.type(name, 'Back room');
    await userEvent.click(dialog.parentElement as HTMLElement);
    expect(await screen.findByRole('alertdialog')).toHaveTextContent('Discard what you typed?');
    await userEvent.click(screen.getByRole('button', { name: 'Keep typing' }));
    expect(screen.getByRole('dialog', { name: 'Add a place for stock' })).toBeInTheDocument();
    expect(name).toHaveValue('Back room');
  });
});
