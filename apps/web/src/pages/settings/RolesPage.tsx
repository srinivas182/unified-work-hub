import { useMemo, useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { can, companiesWhere } from '../../lib/permissions';
import {
  levelLabel,
  useRoles,
  type CustomRole,
  type PermissionInfo,
  type RolesResponse,
} from '../../lib/roles';
import { FormMessage } from '../auth/AuthLayout';
import { companyNameOf, selectClass } from './people/shared';

type Editing = { mode: 'new' } | { mode: 'edit'; role: CustomRole };

/** Permissions grouped by module, for checklists and the comparison table. */
function byModule(permissions: PermissionInfo[]): [string, PermissionInfo[]][] {
  const groups = new Map<string, PermissionInfo[]>();
  for (const p of permissions) groups.set(p.module_name, [...(groups.get(p.module_name) ?? []), p]);
  return [...groups.entries()];
}

/**
 * Roles: the built-in ones, your own custom roles, and a table that shows
 * who can do what. A custom role starts from a built-in one.
 */
export function RolesPage() {
  const me = useMe();
  const roles = useRoles();
  const [editing, setEditing] = useState<Editing>();
  const [compare, setCompare] = useState(false);
  const mayManage = can(me.data, 'identity.role.manage');
  const companies = me.data?.workspace?.companies ?? [];

  if (!roles.data) return <p className="text-sm text-text-muted">Loading roles…</p>;
  const { system, custom } = roles.data.data;

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">Roles</h1>
        <span className="flex gap-2">
          <Button type="button" variant="ghost" onClick={() => setCompare((c) => !c)}>
            {compare ? 'Hide comparison' : 'Compare roles'}
          </Button>
          {mayManage ? (
            <Button type="button" onClick={() => setEditing({ mode: 'new' })}>
              New role
            </Button>
          ) : null}
        </span>
      </div>

      {editing ? (
        <RoleEditor roles={roles.data} editing={editing} onDone={() => setEditing(undefined)} />
      ) : null}
      {compare ? <CompareTable roles={roles.data} /> : null}

      <Card title="Your custom roles">
        {custom.length === 0 ? (
          <p className="text-sm text-text-muted">
            None yet. Start from a built-in role and change what it can do.
          </p>
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {custom.map((r) => (
              <li key={r.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <span>
                  <span className="font-semibold">{r.name}</span>
                  <span className="block text-xs text-text-muted">
                    Based on {system.find((s) => s.key === r.base)?.name ?? r.base} ·{' '}
                    {r.company_id ? companyNameOf(companies, r.company_id) : 'Every company'} ·{' '}
                    {r.member_count} {r.member_count === 1 ? 'person' : 'people'}
                  </span>
                </span>
                {mayManage ? (
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setEditing({ mode: 'edit', role: r })}
                  >
                    Change
                  </Button>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </Card>

      <Card title="Built-in roles">
        <ul className="flex flex-col divide-y divide-border">
          {system.map((r) => (
            <li key={r.key} className="py-2 text-sm">
              <span className="font-semibold">{r.name}</span>{' '}
              <span className="text-xs text-text-muted">· {levelLabel[r.level]}</span>
              <span className="block text-xs text-text-muted">{r.description}</span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}

function RoleEditor({
  roles,
  editing,
  onDone,
}: {
  roles: RolesResponse;
  editing: Editing;
  onDone: () => void;
}) {
  const me = useMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const existing = editing.mode === 'edit' ? editing.role : undefined;
  const [base, setBase] = useState(existing?.base ?? 'staff');
  const baseRole = roles.data.system.find((r) => r.key === base);
  const [checked, setChecked] = useState<Set<string>>(
    new Set(existing?.permissions ?? baseRole?.permissions ?? []),
  );
  const ceiling = new Set(roles.ceilings[baseRole?.level ?? 'company']);
  const companies = (me.data?.workspace?.companies ?? []).filter((c) =>
    companiesWhere(me.data, 'identity.role.manage').includes(c.id),
  );
  const groupWide = Boolean(
    me.data?.permissions?.owner || me.data?.permissions?.group.includes('identity.role.manage'),
  );

  function pickBase(key: string) {
    setBase(key);
    setChecked(new Set(roles.data.system.find((r) => r.key === key)?.permissions ?? []));
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const body = {
      name: field(data, 'name'),
      description: field(data, 'description') || null,
      permissions: [...checked],
    };
    const result = await form.run(async () =>
      existing
        ? unwrap(
            await api.PUT('/roles/{role}', {
              params: { path: { role: existing.id } },
              body: body as never,
            }),
          )
        : unwrap(
            await api.POST('/roles', {
              body: { ...body, base, company_id: field(data, 'company_id') || null } as never,
            }),
          ),
    );
    if (!result) return;
    await queryClient.invalidateQueries({ queryKey: ['roles'] });
    onDone();
  }

  async function onDelete() {
    if (!existing || !window.confirm(`Delete the role “${existing.name}”?`)) return;
    if (
      await form.run(async () =>
        unwrap(await api.DELETE('/roles/{role}', { params: { path: { role: existing.id } } })),
      )
    ) {
      await queryClient.invalidateQueries({ queryKey: ['roles'] });
      onDone();
    }
  }

  return (
    <Card title={existing ? `Change “${existing.name}”` : 'New role'}>
      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <Field
          name="name"
          label="Name"
          defaultValue={existing?.name}
          required
          error={form.fieldErrors.name}
        />
        <Field
          name="description"
          label="What it’s for (optional)"
          defaultValue={existing?.description ?? ''}
        />
        {existing ? null : (
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Start from
              <select
                className={selectClass}
                value={base}
                onChange={(e) => pickBase(e.currentTarget.value)}
              >
                {roles.data.system
                  .filter((r) => r.key !== 'group_owner' && (groupWide || r.level !== 'group'))
                  .map((r) => (
                    <option key={r.key} value={r.key}>
                      {r.name} ({levelLabel[r.level]})
                    </option>
                  ))}
              </select>
              {form.fieldErrors.base ? (
                <span role="alert" className="text-xs text-danger">
                  {form.fieldErrors.base}
                </span>
              ) : null}
            </label>
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Use in
              <select
                name="company_id"
                className={selectClass}
                defaultValue={groupWide ? '' : companies[0]?.id}
              >
                {groupWide ? <option value="">Every company</option> : null}
                {baseRole?.level !== 'group'
                  ? companies.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name} only
                      </option>
                    ))
                  : null}
              </select>
            </label>
          </div>
        )}

        <fieldset className="flex flex-col gap-4">
          <legend className="text-sm font-semibold">What people with this role can do</legend>
          {form.fieldErrors.permissions ? (
            <span role="alert" className="text-xs text-danger">
              {form.fieldErrors.permissions}
            </span>
          ) : null}
          {byModule(roles.permissions.filter((p) => ceiling.has(p.key))).map(([module, list]) => (
            <div key={module}>
              <h3 className="mb-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                {module}
              </h3>
              {list.map((p) => (
                <label key={p.key} className="flex min-h-10 items-center gap-3 text-sm">
                  <input
                    type="checkbox"
                    className="size-5"
                    checked={checked.has(p.key)}
                    onChange={(e) => {
                      const next = new Set(checked);
                      if (e.currentTarget.checked) next.add(p.key);
                      else next.delete(p.key);
                      setChecked(next);
                    }}
                  />
                  {p.label}
                  {p.sensitive ? (
                    <span className="rounded bg-amber-100 px-1.5 text-xs text-amber-900">
                      Hidden field
                    </span>
                  ) : null}
                  {p.scope === 'group' ? (
                    <span className="text-xs text-text-muted">(group-wide)</span>
                  ) : null}
                </label>
              ))}
            </div>
          ))}
        </fieldset>

        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={form.busy}>
            {existing ? 'Save changes' : 'Create role'}
          </Button>
          <Button type="button" variant="ghost" onClick={onDone}>
            Cancel
          </Button>
          {existing ? (
            <Button type="button" variant="ghost" onClick={() => void onDelete()}>
              Delete role
            </Button>
          ) : null}
        </div>
        {existing && existing.member_count > 0 ? (
          <p className="text-xs text-text-muted">
            Changes apply straight away to the {existing.member_count}{' '}
            {existing.member_count === 1 ? 'person' : 'people'} with this role.
          </p>
        ) : null}
      </form>
    </Card>
  );
}

/** Who can do what: built-in and custom roles side by side. */
function CompareTable({ roles }: { roles: RolesResponse }) {
  const columns = useMemo(
    () => [
      ...roles.data.system.map((r) => ({
        id: r.key,
        name: r.name,
        permissions: new Set(r.permissions),
      })),
      ...roles.data.custom.map((r) => ({
        id: r.id,
        name: r.name,
        permissions: new Set(r.permissions),
      })),
    ],
    [roles],
  );
  return (
    <Card title="Who can do what">
      <div className="overflow-x-auto">
        <table className="min-w-full text-xs">
          <thead>
            <tr>
              <th scope="col" className="sticky left-0 bg-surface p-2 text-left">
                Permission
              </th>
              {columns.map((c) => (
                <th key={c.id} scope="col" className="p-2 text-left font-semibold">
                  {c.name}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {roles.permissions.map((p) => (
              <tr key={p.key} className="border-t border-border">
                <th scope="row" className="sticky left-0 bg-surface p-2 text-left font-normal">
                  {p.label}
                </th>
                {columns.map((c) => (
                  <td key={c.id} className="p-2 text-center">
                    {c.permissions.has(p.key) ? (
                      <span aria-label="Yes">✓</span>
                    ) : (
                      <span aria-label="No" className="text-text-muted">
                        –
                      </span>
                    )}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  );
}
