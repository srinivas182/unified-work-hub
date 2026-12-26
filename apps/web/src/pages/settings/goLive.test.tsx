import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { GoLivePage } from './GoLivePage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  data: {
    user: { id: 'u1', name: 'Muzi' },
    workspace: {
      name: 'Gatsheni Holdings',
      host: 'g',
      stage: 'ready',
      companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
    },
    memberships: [],
    permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
    modules_off: {},
    help: { whatsapp: { number: '+27820000000', hours: 'Mon to Fri, 8:00 to 17:00' } },
  },
};
const check = (key: string, label: string, done: boolean) => ({
  key,
  label,
  done,
  fix: `Fix ${key}.`,
  link: `/settings/${key}`,
});
const list = (stage: string, safeguards: boolean) => ({
  data: {
    stage,
    safeguards,
    ready: 4,
    total: 5,
    companies: [
      {
        id: 'c1',
        name: 'Ekasi iT Solutions',
        done: 4,
        total: 5,
        checks: [
          check('setup', 'Set up how the company works', true),
          check('people', 'Staff invited and signed in', true),
          check('work', 'Open work brought in', true),
          check('messages', 'WhatsApp or email connected', false),
          check('baseline', 'Starting point recorded', true),
        ],
      },
    ],
  },
});

describe('Go live (Sprint 49A)', () => {
  it('waits for the safeguards before the owner can go live', async () => {
    mockApi({ 'GET /me': () => json(me), 'GET /setup/go-live': () => json(list('setup', false)) });
    renderRoutes([at('/settings/go-live', <GoLivePage />)], '/settings/go-live');
    expect(await screen.findByRole('img', { name: '4 of 5 checks done' })).toHaveTextContent('80%');
    expect(screen.getByRole('status')).toHaveTextContent('We’re confirming the hosting safeguards');
    expect(screen.getByRole('button', { name: /We’re live/ })).toBeDisabled();
    expect(
      screen.getByRole('link', { name: 'WhatsApp or email connected in Ekasi iT Solutions' }),
    ).toHaveAttribute('href', '/settings/messages');
  });

  it('lists what is still open, then goes live and offers WhatsApp help', async () => {
    let live = false;
    const calls = mockApi({
      'GET /me': () => json(me),
      'GET /setup/go-live': () => json(list(live ? 'live' : 'ready', true)),
      'POST /setup/go-live': () => {
        live = true;
        return json({ data: { ...list('live', true).data, measured: 1 } });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/go-live', <GoLivePage />)], '/settings/go-live');

    await user.click(await screen.findByRole('button', { name: /We’re live/ }));
    const dialog = screen.getByRole('alertdialog', { name: 'Go live now' });
    expect(
      within(dialog).getByText('Ekasi iT Solutions: WhatsApp or email connected'),
    ).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Go live anyway' }));
    expect(await screen.findByRole('heading', { name: /You’re live/ })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /WhatsApp us/ })).toHaveAttribute(
      'href',
      expect.stringContaining('wa.me/27820000000'),
    );
    expect(calls.filter((r) => r.method === 'POST')).toHaveLength(1);
  });
});
