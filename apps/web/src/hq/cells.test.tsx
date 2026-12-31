import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { CellsPage } from './CellsPage';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 'h1',
  name: 'Thabo',
  email: 'thabo@uwh.example',
  role: 'owner',
  abilities: ['customers.view', 'cells.manage'],
};
const steps = (done: number) =>
  ['infrastructure', 'secrets', 'deploy', 'migrate', 'health'].map((step, i) => ({
    step,
    status: i < done ? 'done' : i === done ? 'running' : 'waiting',
    detail: null,
    at: null,
  }));
const shared = {
  id: 'c1',
  key: 'za-1',
  region: 'fra1',
  kind: 'shared',
  size: null,
  status: 'active',
  accepts_new_groups: true,
  dedicated_group_id: null,
  customers: 41,
  steps: steps(5),
  progress: 100,
  full_percent: 2,
  requested_by: null,
  created_at: null,
  ready_at: null,
};
const sizes = [
  {
    key: 'small',
    name: 'Small',
    for: 'Up to 500 people',
    nodes: '2 to 4 servers',
    database: '2 CPU',
  },
  {
    key: 'medium',
    name: 'Medium',
    for: 'Up to 3,000 people',
    nodes: '3 to 8 servers',
    database: '4 CPU',
  },
];

describe('CellsPage (Sprint 47A)', () => {
  it('builds an enterprise cell for a customer in one step and shows each step', async () => {
    const building = {
      ...shared,
      id: 'c2',
      key: 'za-e1',
      kind: 'enterprise',
      size: 'medium',
      status: 'provisioning',
      customers: 0,
      steps: steps(2),
      progress: 40,
      dedicated_group_id: 'g1',
    };
    let built = false;
    const calls = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/cells': () =>
        json({
          data: built ? [shared, building] : [shared],
          regions: { fra1: 'Frankfurt (interim)' },
          sizes,
        }),
      'GET /hq/customers': () =>
        json({ data: [{ id: 'g1', name: 'Mzansi Bank', slug: 'mzansi-bank', cell: 'za-1' }] }),
      'POST /hq/cells': () => {
        built = true;
        return json(
          {
            data: {
              cell: building,
              started: true,
              message: 'Building. This page shows each step as it finishes.',
            },
          },
          201,
        );
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <CellsPage />)], '/');
    expect(await screen.findByRole('listitem', { name: 'Cell za-1' })).toHaveTextContent(
      '41 customers',
    );

    await user.click(screen.getByRole('button', { name: /New server/ }));
    await user.type(screen.getByPlaceholderText('Type a customer’s name'), 'Mzansi');
    await user.click(await screen.findByRole('button', { name: /Mzansi Bank/ }));
    await user.click(screen.getByRole('radio', { name: /Medium/ }));
    await user.click(screen.getByRole('button', { name: 'Build the server' }));

    expect(await screen.findByText(/This page shows each step/)).toBeInTheDocument();
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({
      group_id: 'g1',
      region: 'fra1',
      size: 'medium',
      move_when_ready: true,
    });
    const card = await screen.findByRole('listitem', { name: 'Cell za-e1' });
    expect(within(card).getByRole('progressbar')).toHaveAttribute('aria-valuenow', '40');
    expect(card).toHaveTextContent('Keys and passwords: done');
    expect(card).toHaveTextContent('The app: running');
  });
});
