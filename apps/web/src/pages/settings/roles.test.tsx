import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { can } from '../../lib/permissions';
import type { Me } from '../../lib/api';
import { stopViewAs } from '../../lib/viewAs';
import { RolesPage } from './RolesPage';
import { PeoplePage } from './PeoplePage';
import { AuditLogPage } from './AuditLogPage';

afterEach(() => vi.unstubAllGlobals());

const companies = [
  { id: 'c-ekasi', name: 'Ekasi iT Solutions' },
  { id: 'c-julo', name: 'Julocode' },
];

function me(permissions: Me['permissions'], extra: Partial<Me> = {}): Me {
  return {
    user: {
      id: 'u1',
      name: 'Thandi',
      email: 't@example.com',
      phone: null,
      email_verified: true,
      two_factor_enabled: true,
    },
    workspace: { name: 'Gatsheni Holdings', host: 'gatsheni.uwh.test', companies },
    memberships: [{ company_id: 'c-ekasi', role: 'company_admin', role_name: 'Company admin' }],
    permissions,
    ...extra,
  };
}

const admin = me({
  owner: false,
  group: [],
  companies: {
    'c-ekasi': [
      'identity.person.view',
      'identity.person.view-contact',
      'identity.person.manage',
      'identity.invitation.view',
      'identity.invitation.create',
      'identity.role.manage',
    ],
  },
  guest_company_ids: [],
});

const rolesResponse = {
  data: {
    system: [
      {
        key: 'group_owner',
        name: 'Group owner',
        description: '',
        level: 'group',
        permissions: [],
        editable: false,
      },
      {
        key: 'staff',
        name: 'Staff',
        description: 'Does the work',
        level: 'company',
        permissions: ['identity.person.view'],
        editable: false,
      },
      {
        key: 'supervisor',
        name: 'Supervisor',
        description: 'Leads a team',
        level: 'company',
        permissions: ['identity.person.view', 'identity.invitation.create'],
        editable: false,
      },
      {
        key: 'guest_client',
        name: 'Client (guest)',
        description: '',
        level: 'guest',
        permissions: [],
        editable: false,
      },
    ],
    custom: [],
  },
  permissions: [
    {
      key: 'identity.person.view',
      label: 'See people in the company',
      scope: 'company',
      sensitive: false,
      module: 'identity',
      module_name: 'Identity and access',
    },
    {
      key: 'identity.person.view-contact',
      label: 'See people’s email addresses and cell numbers',
      scope: 'company',
      sensitive: true,
      module: 'identity',
      module_name: 'Identity and access',
    },
    {
      key: 'identity.invitation.create',
      label: 'Invite people',
      scope: 'company',
      sensitive: false,
      module: 'identity',
      module_name: 'Identity and access',
    },
    {
      key: 'organisation.group.manage',
      label: 'Rename the group',
      scope: 'group',
      sensitive: false,
      module: 'organisation',
      module_name: 'Organisation',
    },
  ],
  ceilings: {
    group: [
      'identity.person.view',
      'identity.person.view-contact',
      'identity.invitation.create',
      'organisation.group.manage',
    ],
    company: ['identity.person.view', 'identity.person.view-contact', 'identity.invitation.create'],
    guest: [],
  },
};

describe('permissions helper', () => {
  it('answers per company, everywhere for group roles, and always for owners', () => {
    expect(can(admin, 'identity.role.manage', 'c-ekasi')).toBe(true);
    expect(can(admin, 'identity.role.manage', 'c-julo')).toBe(false);
    expect(can(admin, 'identity.role.manage')).toBe(true);
    expect(
      can(
        me({ owner: true, group: [], companies: {}, guest_company_ids: [] }),
        'anything.at.all',
        'c-julo',
      ),
    ).toBe(true);
    expect(can(undefined, 'identity.person.view')).toBe(false);
  });
});

describe('roles page', () => {
  it('creates a custom role from a built-in one, showing hidden fields and only allowed permissions', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: admin }),
      'GET /roles': () => json(rolesResponse),
      'POST /roles': () => json({ data: { id: 'r1' } }, 201),
    });
    renderRoutes([at('/', <RolesPage />)], '/');

    await userEvent.click(await screen.findByRole('button', { name: 'New role' }));
    // Each area is a simple choice; the switches are under "Details".
    for (const details of screen.queryAllByRole('button', { name: 'Details' })) {
      await userEvent.click(details);
    }
    expect(screen.getByText('Hidden field')).toBeTruthy();
    // A company role can't get group-wide permissions, so they aren't offered.
    expect(screen.queryByText('Rename the group')).toBeNull();
    // Starting from Staff ticks what Staff has.
    expect((screen.getByLabelText('See people in the company') as HTMLInputElement).checked).toBe(
      true,
    );

    await userEvent.type(screen.getByLabelText(/^Name/), 'Site manager');
    await userEvent.click(screen.getByLabelText('Invite people'));
    await userEvent.click(screen.getByRole('button', { name: 'Create role' }));

    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json();
    expect(body).toMatchObject({ name: 'Site manager', base: 'staff', company_id: 'c-ekasi' });
    expect(body.permissions).toEqual(
      expect.arrayContaining(['identity.person.view', 'identity.invitation.create']),
    );
  });

  it('compares roles side by side', async () => {
    mockApi({ 'GET /me': () => json({ data: admin }), 'GET /roles': () => json(rolesResponse) });
    renderRoutes([at('/', <RolesPage />)], '/');
    await userEvent.click(await screen.findByRole('button', { name: 'Compare roles' }));
    const row = screen.getByRole('row', { name: /Invite people/ });
    expect(within(row).getAllByLabelText('Yes')).toHaveLength(2); // the owner (everything) and the supervisor
  });
});

describe('area access', () => {
  it('sets a whole area with one tap: no access, can see, full access', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: admin }),
      'GET /roles': () => json(rolesResponse),
      'POST /roles': () => json({ data: { id: 'r1' } }, 201),
    });
    renderRoutes([at('/', <RolesPage />)], '/');
    await userEvent.click(await screen.findByRole('button', { name: 'New role' }));
    const area = screen.getByRole('group', { name: /access$/ });
    await userEvent.click(within(area).getByRole('button', { name: 'Full access' }));
    await userEvent.type(screen.getByLabelText(/^Name/), 'Office lead');
    await userEvent.click(screen.getByRole('button', { name: 'Create role' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json();
    expect(body.permissions).toEqual(expect.arrayContaining(['identity.invitation.create']));
  });

  it('tries a role out by seeing the app as it', async () => {
    mockApi({ 'GET /me': () => json({ data: admin }), 'GET /roles': () => json(rolesResponse) });
    renderRoutes([at('/', <RolesPage />)], '/');
    const tries = await screen.findAllByRole('button', { name: 'Try it' });
    await userEvent.click(tries[0]!);
    expect(JSON.parse(sessionStorage.getItem('uwh.viewAs') ?? '{}')).toMatchObject({
      kind: 'role',
      name: 'Staff',
    });
    stopViewAs();
  });
});

describe('people page', () => {
  it('shows hidden contact details as hidden and approves people waiting', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: admin }),
      'GET /roles': () => json(rolesResponse),
      'GET /invitations': () => json({ data: [] }),
      'GET /invite-links': () => json({ data: [] }),
      'GET /people': () =>
        json({
          data: [
            {
              id: 'm1',
              user_id: 'u2',
              name: 'Sipho',
              email: null,
              phone: null,
              hidden_fields: ['email', 'phone'],
              company_id: 'c-ekasi',
              role: 'staff',
              role_id: null,
              role_name: 'Staff',
              status: 'pending',
              two_factor_enabled: false,
            },
            {
              id: 'm2',
              user_id: 'u3',
              name: 'Lerato',
              email: null,
              phone: null,
              hidden_fields: ['email', 'phone'],
              company_id: 'c-julo',
              role: 'staff',
              role_id: null,
              role_name: 'Staff',
              status: 'active',
              two_factor_enabled: false,
            },
          ],
          meta: { current_page: 1, last_page: 1, total: 2 },
        }),
      'POST /people/m1/approve': () => json({ data: {} }),
    });
    renderRoutes([at('/', <PeoplePage />)], '/');

    expect(await screen.findByText('Waiting for approval (1)')).toBeTruthy();
    expect(screen.getAllByText('Contact details hidden').length).toBeGreaterThan(0);
    // Lerato is in Julocode, where this admin can't manage people: no role picker.
    expect(screen.queryByLabelText('Role for Lerato')).toBeNull();

    await userEvent.click(screen.getByRole('button', { name: 'Approve' }));
    await waitFor(() =>
      expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/people/m1/approve'))).toBe(
        true,
      ),
    );
  });
});

describe('audit log page', () => {
  it('lists events in plain language and loads older ones', async () => {
    const event = (id: string) => ({
      id,
      occurred_at: '2026-12-22T10:00:00+00:00',
      action: 'organisation.branding.updated',
      label: 'Changed branding',
      actor: { id: 'u1', name: 'Thandi', type: 'person' },
      company_id: 'c-ekasi',
      changes: {},
      ip: '127.0.0.1',
      device: null,
    });
    mockApi({
      'GET /me': () => json({ data: admin }),
      'GET /audit-events': (r) =>
        new URL(r.url).searchParams.get('cursor')
          ? json({ data: [event('e2')], next_cursor: null })
          : json({ data: [event('e1')], next_cursor: 'next' }),
    });
    renderRoutes([at('/', <AuditLogPage />)], '/');

    expect(await screen.findByText('changed branding')).toBeTruthy();
    await userEvent.click(screen.getByRole('button', { name: 'Show older' }));
    await waitFor(() => expect(screen.getAllByText('changed branding')).toHaveLength(2));
  });

  it('filters to money only and asks for the CSV with the same filters', async () => {
    const asked: string[] = [];
    mockApi({
      'GET /me': () => json({ data: admin }),
      'GET /audit-events': (r) => {
        asked.push(new URL(r.url).search);
        return json({ data: [], next_cursor: null });
      },
      'GET /audit-events/export': (r) => {
        asked.push(`export${new URL(r.url).search}`);
        return new Response('When,Who', { status: 200, headers: { 'Content-Type': 'text/csv' } });
      },
    });
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
    renderRoutes([at('/', <AuditLogPage />)], '/');
    await userEvent.click(await screen.findByRole('checkbox', { name: /Money only/ }));
    await waitFor(() => expect(asked.some((q) => q.includes('area=finance'))).toBe(true));
    await userEvent.click(screen.getByRole('button', { name: /Download for your accountant/ }));
    await waitFor(() => expect(asked).toContain('export?area=finance'));
  });
});
