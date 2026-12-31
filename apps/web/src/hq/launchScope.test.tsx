import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { LaunchScopePage } from './LaunchScopePage';

afterEach(() => vi.unstubAllGlobals());

const admin = {
  id: 'h1',
  name: 'Thabo',
  email: 't@uwh.example',
  role: 'admin',
  abilities: ['customers.view', 'packages.manage', 'pilot.manage'],
};
const item = (key: string, kind: string, name: string, decision: string | null, core = false) => ({
  key,
  kind,
  name,
  about: `${name} in one line.`,
  core,
  decision,
  note: null,
  decided_by: null,
  fit: null,
});

describe('HQ launch scope (Sprint 50)', () => {
  it('marks what is still open as in, then confirms the scope', async () => {
    let decided = false;
    const board = () => ({
      data: {
        items: [
          item('module:work', 'module', 'Work', 'in', true),
          item('module:assets', 'module', 'Assets', decided ? 'in' : null),
          item('pack:solar', 'pack', 'Solar and electrical installers', decided ? 'in' : null),
        ],
        counts: {
          in: decided ? 3 : 1,
          later: 0,
          out: 0,
          undecided: decided ? 0 : 2,
          fit_confirmed: 0,
          packs: 1,
        },
        confirmed: null,
      },
    });
    const calls = mockApi({
      'GET /hq/me': () => json({ data: admin, two_factor_setup_required: false }),
      'GET /hq/launch-scope': () => json(board()),
      'PUT /hq/launch-scope/items': () => {
        decided = true;
        return json(board());
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/launch-scope', <LaunchScopePage />)], '/launch-scope');

    expect(await screen.findByRole('button', { name: /Confirm launch scope/ })).toBeDisabled();
    // The list starts on what still needs a decision; always-in parts sit behind their own filter.
    expect(screen.getByRole('list', { name: 'Modules' })).toHaveTextContent('Assets');
    expect(screen.getByRole('list', { name: 'Modules' })).not.toHaveTextContent('Work');
    await user.click(screen.getByRole('button', { name: /Always in/ }));
    expect(
      within(screen.getByRole('radiogroup', { name: 'Work in the launch' })).getByRole('radio', {
        name: 'In',
      }),
    ).toBeDisabled();
    await user.click(screen.getByRole('button', { name: /Still to decide/ }));
    await user.click(screen.getByRole('button', { name: /Mark the 2 still open as in/ }));
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put!.clone().json()).toEqual({
      items: [
        { key: 'module:assets', decision: 'in' },
        { key: 'pack:solar', decision: 'in' },
      ],
    });
    expect(await screen.findByRole('button', { name: /Confirm launch scope/ })).toBeEnabled();
    await user.click(screen.getByRole('tab', { name: /Industries/ }));
    expect(screen.getByText('No founding business has confirmed it fits yet')).toBeInTheDocument();
  });
});
