import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { moduleOn, usableSomewhere, type CompanyModule } from '../../lib/modules';
import type { Me } from '../../lib/api';
import { ModulesPage } from './ModulesPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['organisation.company.view', 'organisation.company.manage'] },
    guest_company_ids: [],
  },
  modules_off: { c1: [] as string[] },
};
const mod = (key: string, name: string, extra: Partial<CompanyModule> = {}): CompanyModule => ({
  key,
  name,
  summary: `${name} in one line.`,
  icon: 'box',
  core: false,
  can_switch_off: true,
  on: true,
  needs: [],
  needed_by: [],
  can_do: [],
  stores: [],
  uses: [],
  settings: [],
  values: {},
  ...extra,
});

describe('which modules show in the menu', () => {
  it('hides a module only where it is switched off', () => {
    const m = { ...me, modules_off: { c1: ['leave'] } } as unknown as Me;
    expect(moduleOn(m, 'leave', 'c1')).toBe(false);
    expect(moduleOn(m, 'leave')).toBe(false);
    expect(moduleOn(m, 'desk')).toBe(true);
    expect(moduleOn(undefined, 'leave')).toBe(true);
    const two = {
      ...m,
      workspace: {
        ...me.workspace,
        companies: [
          { id: 'c1', name: 'A' },
          { id: 'c2', name: 'B' },
        ],
      },
    } as unknown as Me;
    // On in c2, but the person only works in c1 (Sprint 53G): still hidden.
    expect(moduleOn(two, 'leave')).toBe(false);
    const both = {
      ...two,
      permissions: { ...me.permissions, companies: { c1: [], c2: [] } },
    } as unknown as Me;
    expect(moduleOn(both, 'leave')).toBe(true);
  });

  it('shows a menu item only where the module is on and the person may use it', () => {
    const m = {
      ...me,
      workspace: {
        ...me.workspace,
        companies: [
          { id: 'c1', name: 'Ekasi' },
          { id: 'c2', name: 'Shisa Nyama' },
        ],
      },
      permissions: {
        ...me.permissions,
        companies: { c1: ['work.job.view'], c2: ['bookings.view'] },
      },
      modules_off: { c1: ['bookings'], c2: [] },
    } as unknown as Me;
    expect(usableSomewhere(m, 'bookings.view', 'bookings')).toBe(true);
    expect(usableSomewhere(m, 'work.job.view', 'bookings')).toBe(false);
    const techOnly = {
      ...m,
      permissions: { ...m.permissions, companies: { c1: ['work.job.view'] } },
    } as unknown as Me;
    expect(usableSomewhere(techOnly, undefined, 'bookings')).toBe(false);
    expect(usableSomewhere(techOnly, 'work.job.view')).toBe(true);
  });
});

describe('Settings → Modules', () => {
  it('explains a module, switches it on with what it needs, and saves its generated settings', async () => {
    const calls: string[] = [];
    let leave = mod('leave', 'Leave', {
      icon: 'palmtree',
      on: false,
      needs: [{ key: 'staff', name: 'Staff', on: false }],
      can_do: [{ label: 'Set up leave and see everyone’s balances', sensitive: false }],
      stores: [{ what: 'Sick notes (private)', personal: true }],
      uses: ['Staff records', 'Calendars'],
      settings: [
        {
          key: 'whos_away',
          label: 'Who sees who’s away',
          type: 'choice',
          default: 'everyone',
          help: 'Colleagues never see which kind of leave.',
          options: [
            { value: 'everyone', label: 'Everyone in the company' },
            { value: 'managers', label: 'Only managers' },
          ],
          min: null,
          max: null,
        },
      ],
      values: { whos_away: 'everyone' },
    });
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /companies/c1/modules': () =>
        json({
          data: [
            leave,
            mod('staff', 'Staff', { on: leave.on }),
            mod('work', 'Jobs and tasks', { core: true, can_switch_off: false }),
          ],
        }),
      'PUT /companies/c1/modules/leave': async (r) => {
        calls.push(`on:${JSON.stringify(await r.json())}`);
        leave = { ...leave, on: true, needs: [{ key: 'staff', name: 'Staff', on: true }] };
        return json({ data: { module: leave, also_on: ['Staff'] } });
      },
      'PUT /companies/c1/modules/leave/settings': async (r) => {
        calls.push(`settings:${JSON.stringify(await r.json())}`);
        leave = { ...leave, values: { whos_away: 'managers' } };
        return json({ data: leave });
      },
    });
    renderRoutes([at('/settings/modules', <ModulesPage />)], '/settings/modules');
    const chosen = await screen.findByRole('region', { name: 'You choose' });
    const card = (await within(chosen).findByText('Leave')).closest('li')!;
    expect(within(card).getByText(/Needs Staff/)).toBeInTheDocument();
    await userEvent.click(within(card).getByRole('button', { name: /What it keeps/ }));
    expect(within(card).getByText('personal')).toBeInTheDocument();
    expect(within(card).getByText('Staff records, Calendars')).toBeInTheDocument();
    expect(
      within(screen.getByRole('region', { name: 'Always on' })).queryByRole('switch'),
    ).toBeNull();

    await userEvent.click(within(card).getByRole('switch', { name: 'Leave off' }));
    expect(
      await within(card).findByText('Staff switched on too: Leave needs it.'),
    ).toBeInTheDocument();
    expect(calls).toContain('on:{"on":true}');

    const form = await within(card).findByRole('form', { name: 'Leave settings' });
    expect(within(form).getByRole('button', { name: 'Save' })).toBeDisabled();
    await userEvent.selectOptions(within(form).getByLabelText(/Who sees who’s away/), 'managers');
    await userEvent.click(within(form).getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(calls).toContain('settings:{"values":{"whos_away":"managers"}}'));
  });

  it('asks before switching off and says nothing is lost', async () => {
    const confirm = vi.fn(() => false);
    vi.stubGlobal('confirm', confirm);
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /companies/c1/modules': () => json({ data: [mod('desk', 'Service desk')] }),
    });
    renderRoutes([at('/settings/modules', <ModulesPage />)], '/settings/modules');
    await userEvent.click(await screen.findByRole('switch', { name: 'Service desk on' }));
    expect(confirm).toHaveBeenCalledWith(expect.stringContaining('its information is kept'));
  });
});
