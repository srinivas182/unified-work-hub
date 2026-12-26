import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { SafeguardsPanel } from './SafeguardsPanel';
import { CustomerStageCard } from './CustomerStageCard';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 'h1',
  name: 'Thabo',
  email: 't@uwh.example',
  role: 'owner',
  abilities: ['customers.view', 'cells.manage'],
};
const item = (key: string, label: string, done: boolean) => ({
  key,
  label,
  why: 'POPIA.',
  done,
  note: done ? 'Signed copy in Drive' : null,
  confirmed_by: done ? 'Thabo' : null,
  confirmed_at: done ? '2026-12-26T08:00:00Z' : null,
});

describe('Hosting safeguards (Sprint 48A)', () => {
  it('confirms a safeguard with a note of the evidence', async () => {
    const calls = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/cells/c1/safeguards': () =>
        json({
          data: {
            cell: 'za-1',
            in_country: false,
            complete: false,
            done: 1,
            total: 2,
            items: [
              item('encryption', 'Database, files and backups encrypted at rest', true),
              item('breach_plan', 'Breach notice plan ready', false),
            ],
          },
        }),
      'PUT /hq/cells/c1/safeguards/breach_plan': () => json({ data: {} }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <SafeguardsPanel cellId="c1" complete={false} canManage />)], '/');

    await user.click(screen.getByRole('button', { name: /Sample information only/ }));
    expect(
      await screen.findByText(/outside South Africa, so POPIA section 72/),
    ).toBeInTheDocument();
    expect(
      screen.getByRole('progressbar', { name: '1 of 2 safeguards confirmed' }),
    ).toBeInTheDocument();
    expect(
      screen.getByText('Database, files and backups encrypted at rest').closest('li'),
    ).toHaveTextContent('Signed copy in Drive · Thabo');

    await user.click(screen.getByRole('button', { name: 'Confirm' }));
    const save = screen.getAllByRole('button', { name: 'Confirm' }).at(-1)!;
    expect(save).toBeDisabled();
    await user.type(screen.getByLabelText("Where's the evidence?"), 'Plan in Drive → Security');
    await user.click(save);
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put?.clone().json()).toEqual({ note: 'Plan in Drive → Security' });
  });

  it('shows the way to real use and says what is missing when safeguards are not done', async () => {
    mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'PUT /hq/customers/g1/stage': () =>
        json(
          {
            type: 'https://docs.unifiedworkhub.app/problems/safeguards-missing',
            title: 'Hosting safeguards not confirmed',
            status: 409,
            detail:
              'Real information can’t go into cell za-1 yet. Still to confirm: Breach notice plan ready.',
          },
          409,
        ),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <CustomerStageCard groupId="g1" stage="setup" />)], '/');

    expect(screen.getByRole('listitem', { current: 'step' })).toHaveTextContent('Setting up');
    await user.click(await screen.findByRole('button', { name: 'Move to ready' }));
    expect(
      await screen.findByText(/Still to confirm: Breach notice plan ready/),
    ).toBeInTheDocument();
  });
});
