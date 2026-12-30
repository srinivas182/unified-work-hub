import { useState } from 'react';
import { Eye, Users as UsersIcon } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Avatar, Button, Card, EmptyState } from '../../../components/ui';
import { startViewAs, type ViewAs } from '../../../lib/viewAs';
import { api, unwrap, useMe } from '../../../lib/api';
import { can, memberCompanies } from '../../../lib/permissions';
import { roleBody, roleChoices, useRoles } from '../../../lib/roles';
import { useSubmit } from '../../../lib/forms';
import { FormMessage } from '../../auth/AuthLayout';
import { companyNameOf, selectClass } from './shared';
import { confirmAction } from '../../../lib/confirm';

export interface Person {
  id: string;
  user_id: string;
  name: string | null;
  email: string | null;
  phone: string | null;
  hidden_fields: string[];
  company_id: string | null;
  role: string;
  role_id: string | null;
  role_name: string;
  status: 'active' | 'pending';
  two_factor_enabled: boolean;
}

/** Everyone you may see, with role changes, removal and approvals. */
export function PeopleList() {
  const me = useMe();
  const roles = useRoles();
  const queryClient = useQueryClient();
  const action = useSubmit();
  const [companyId, setCompanyId] = useState('');
  const [search, setSearch] = useState('');
  const companies = memberCompanies(me.data);

  const people = useQuery({
    queryKey: ['people', companyId, search],
    queryFn: async () =>
      (
        unwrap(
          await api.GET('/people', {
            params: {
              query: {
                ...(companyId ? { company_id: companyId } : {}),
                ...(search ? { q: search } : {}),
              },
            },
          }),
        ) as unknown as { data: Person[] }
      ).data,
  });

  const navigate = useNavigate();
  const mayViewAs = can(me.data, 'identity.role.manage');
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['people'] });

  async function viewAs(p: Person) {
    const result = await action.run(async () =>
      unwrap(
        await api.GET('/people/{membership}/view-as', { params: { path: { membership: p.id } } }),
      ),
    );
    if (!result) return;
    const data = (
      result as unknown as { data: { name: string | null; permissions: ViewAs['permissions'] } }
    ).data;
    startViewAs({
      name: data.name ?? 'this person',
      kind: 'person',
      permissions: data.permissions,
    });
    navigate('/');
  }
  const pending = (people.data ?? []).filter((p) => p.status === 'pending');
  const active = (people.data ?? []).filter((p) => p.status === 'active');
  const isMe = (p: Person) => p.user_id === me.data?.user.id;
  const mayManage = (p: Person) =>
    !isMe(p) &&
    (p.company_id === null
      ? Boolean(
          me.data?.permissions?.owner ||
          me.data?.permissions?.group.includes('identity.person.manage'),
        )
      : can(me.data, 'identity.person.manage', p.company_id));

  async function changeRole(p: Person, value: string) {
    if (
      await action.run(async () =>
        unwrap(
          await api.PUT('/people/{membership}', {
            params: { path: { membership: p.id } },
            body: roleBody(value) as { role: string },
          }),
        ),
      )
    ) {
      await refresh();
    }
  }

  async function remove(p: Person) {
    if (
      !(await confirmAction(
        `Remove ${p.name ?? 'this person'} from ${companyNameOf(companies, p.company_id)}?`,
      ))
    )
      return;
    if (
      await action.run(async () =>
        unwrap(
          await api.DELETE('/people/{membership}', { params: { path: { membership: p.id } } }),
        ),
      )
    ) {
      await refresh();
    }
  }

  async function approve(p: Person) {
    if (
      await action.run(async () =>
        unwrap(
          await api.POST('/people/{membership}/approve', {
            params: { path: { membership: p.id } },
          }),
        ),
      )
    ) {
      await refresh();
    }
  }

  const contact = (p: Person) =>
    p.hidden_fields.length > 0 ? (
      <span className="italic">Contact details hidden</span>
    ) : (
      (p.email ?? p.phone)
    );

  return (
    <>
      {pending.length > 0 ? (
        <Card title={`Waiting for approval (${pending.length})`}>
          <ul className="flex flex-col divide-y divide-border">
            {pending.map((p) => (
              <li key={p.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <span>
                  {p.name}
                  <span className="block text-xs text-text-muted">
                    {contact(p)} · wants to join {companyNameOf(companies, p.company_id)} as{' '}
                    {p.role_name}
                  </span>
                </span>
                {mayManage(p) ? (
                  <span className="flex gap-2">
                    <Button type="button" onClick={() => void approve(p)}>
                      Approve
                    </Button>
                    <Button type="button" variant="ghost" onClick={() => void remove(p)}>
                      Decline
                    </Button>
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        </Card>
      ) : null}

      <Card title="Everyone">
        <FormMessage message={action.message} />
        <div className="mb-3 flex flex-wrap gap-3">
          <input
            type="search"
            aria-label="Search by name"
            placeholder="Search by name"
            className={`${selectClass} flex-1`}
            value={search}
            onChange={(e) => setSearch(e.currentTarget.value)}
          />
          <select
            aria-label="Company"
            className={selectClass}
            value={companyId}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
          >
            <option value="">All companies</option>
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
        {people.data && active.length === 0 ? (
          <EmptyState icon={UsersIcon} title="Nobody here yet" message="Invite your team below." />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {active.map((p) => (
              <li
                key={p.id}
                className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm"
              >
                <span className="flex min-w-0 items-center gap-3">
                  <Avatar name={p.name ?? '?'} size="sm" />
                  <span className="min-w-0">
                    {p.name}{' '}
                    {isMe(p) ? <span className="text-xs text-text-muted">(you)</span> : null}
                    <span className="block text-xs text-text-muted">
                      {contact(p)} · {companyNameOf(companies, p.company_id)}
                      {p.two_factor_enabled ? ' · Two-step on' : ''}
                    </span>
                  </span>
                </span>
                {mayManage(p) && p.role !== 'group_owner' ? (
                  <span className="flex items-center gap-2">
                    <select
                      aria-label={`Role for ${p.name ?? ''}`}
                      className={selectClass}
                      value={p.role === 'custom' ? `custom:${p.role_id}` : p.role}
                      onChange={(e) => void changeRole(p, e.currentTarget.value)}
                    >
                      {roleChoices(
                        roles.data,
                        p.company_id ?? '',
                        p.company_id === null ? { group: true } : { guest: true },
                      )
                        .filter((r) => (p.company_id === null) === (r.level === 'group'))
                        .map((r) => (
                          <option key={r.value} value={r.value}>
                            {r.label}
                          </option>
                        ))}
                    </select>
                    {mayViewAs ? (
                      <Button
                        type="button"
                        variant="ghost"
                        aria-label={`See the app as ${p.name ?? 'this person'}`}
                        title={`See the app as ${p.name ?? 'this person'}`}
                        onClick={() => void viewAs(p)}
                      >
                        <Eye aria-hidden className="h-4 w-4" /> See as
                      </Button>
                    ) : null}
                    <Button type="button" variant="ghost" onClick={() => void remove(p)}>
                      Remove
                    </Button>
                  </span>
                ) : (
                  <span className="text-xs font-semibold">{p.role_name}</span>
                )}
              </li>
            ))}
          </ul>
        )}
      </Card>
    </>
  );
}
