import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { CustomerCellCard } from './CustomerCellCard';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 'h1',
  name: 'Thabo',
  email: 't@uwh.example',
  role: 'owner',
  abilities: ['customers.view', 'cells.manage'],
};
const failed = {
  id: 'm1',
  from: 'za-1',
  to: 'za-e1',
  status: 'failed',
  steps: ['export', 'carry', 'import', 'switch', 'clear'].map((step, i) => ({
    step,
    status: i < 2 ? 'done' : i === 2 ? 'stopped' : 'waiting',
  })),
  rows: 0,
  error: 'Some sign-in details already belong to other accounts in the new cell.',
  requested_by: 'Thabo',
  created_at: '2026-12-26T08:00:00Z',
  finished_at: '2026-12-26T08:03:00Z',
};

describe('CustomerCellCard (Sprint 47A-2)', () => {
  it('shows why the last move was called off, and moves only after a clear confirmation', async () => {
    const calls = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/customers/g1/moves': () =>
        json({
          data: [failed],
          destinations: [{ id: 'c2', key: 'za-e1', kind: 'enterprise', dedicated_group_id: 'g1' }],
        }),
      'POST /hq/customers/g1/move': () =>
        json({ data: { ...failed, status: 'waiting', error: null } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <CustomerCellCard groupId="g1" cell="za-1" />)], '/');

    const latest = await screen.findByRole('region', { name: 'Latest move' });
    expect(latest).toHaveTextContent('called off, nothing moved');
    expect(latest).toHaveTextContent('already belong to other accounts');
    expect(latest).toHaveTextContent('Unpack and check every table: stopped');
    expect(latest).toHaveTextContent('Clear the old copy: waiting');

    await user.selectOptions(await screen.findByLabelText('Move to'), 'c2');
    expect(screen.getByRole('option', { name: 'za-e1 · their own cell' })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Move to za-e1' }));
    expect(screen.getByRole('alertdialog')).toHaveTextContent('can’t change anything');
    await user.click(screen.getByRole('button', { name: 'Move now' }));

    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({ to_cell_id: 'c2' });
  });
});
