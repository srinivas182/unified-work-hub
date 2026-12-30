import { createElement, useMemo, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  BadgeCheck,
  Briefcase,
  Building2,
  CalendarDays,
  Check,
  ClipboardCheck,
  Eye,
  FileText,
  Gauge,
  Inbox,
  KeyRound,
  LayoutDashboard,
  Lightbulb,
  Minus,
  Pencil,
  Route,
  ScrollText,
  Settings2,
  ShieldCheck,
  Timer,
  Users,
  Workflow,
  type LucideIcon,
} from 'lucide-react';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { can, companiesWhere, memberCompanies } from '../../lib/permissions';
import {
  levelLabel,
  useRoles,
  type CustomRole,
  type PermissionInfo,
  type RolesResponse,
} from '../../lib/roles';
import { FormMessage } from '../auth/AuthLayout';
import { startViewAs } from '../../lib/viewAs';
import { companyNameOf, selectClass } from './people/shared';
import { confirmAction } from '../../lib/confirm';

type Editing = { mode: 'new' } | { mode: 'edit'; role: CustomRole };

/** Permissions grouped by module, for checklists and the comparison table. */
function byModule(permissions: PermissionInfo[]): [string, PermissionInfo[]][] {
  const groups = new Map<string, PermissionInfo[]>();
  for (const p of permissions) groups.set(p.module_name, [...(groups.get(p.module_name) ?? []), p]);
  return [...groups.entries()];
}

const moduleIcons: Record<string, LucideIcon> = {
  approvals: ClipboardCheck,
  audit: ScrollText,
  calendar: CalendarDays,
  chat: Users,
  clients: Briefcase,
  documents: FileText,
  feedback: Lightbulb,
  home: LayoutDashboard,
  identity: KeyRound,
  inbox: Inbox,
  organisation: Building2,
  platform: Settings2,
  routing: Route,
  setup: Gauge,
  targets: Timer,
  work: BadgeCheck,
  workflows: Workflow,
};

/** "See" permissions only let people look; the rest let them change things. */
const isSeeOnly = (key: string) => /\.view(-[a-z-]+)?$/.test(key);

type Access = 'none' | 'see' | 'all' | 'some';

function accessOf(list: PermissionInfo[], checked: Set<string>): Access {
  const on = list.filter((p) => checked.has(p.key));
  if (on.length === 0) return 'none';
  if (on.length === list.length) return 'all';
  const see = list.filter((p) => isSeeOnly(p.key));
  if (see.length > 0 && on.length === see.length && see.every((p) => checked.has(p.key)))
    return 'see';
  return 'some';
}

const accessWords: Record<Access, string> = {
  none: 'No access',
  see: 'Can see',
  all: 'Full access',
  some: 'Custom',
};

/** One coloured square per area: how much a role can do there. */
function AccessDots({
  permissions,
  granted,
}: {
  permissions: PermissionInfo[];
  granted: Set<string>;
}) {
  return (
    <span className="flex flex-wrap gap-1" aria-hidden>
      {byModule(permissions).map(([module, list]) => {
        const level = accessOf(list, granted);
        return (
          <span
            key={module}
            title={`${module}: ${accessWords[level]}`}
            className={`h-3 w-3 rounded-sm ${
              level === 'all'
                ? 'bg-emerald-600'
                : level === 'some'
                  ? 'bg-emerald-400'
                  : level === 'see'
                    ? 'bg-sky-400'
                    : 'bg-slate-200'
            }`}
          />
        );
      })}
    </span>
  );
}

/**
 * Roles: the built-in ones, your own custom roles, and a table that shows
 * who can do what. A custom role starts from a built-in one. Each area of the
 * app gets a simple choice (no access, can see, full access) with every
 * permission one tap away, and any role can be tried out by seeing the app as it.
 */
export function RolesPage() {
  const me = useMe();
  const roles = useRoles();
  const [editing, setEditing] = useState<Editing>();
  const [compare, setCompare] = useState(false);
  const mayManage = can(me.data, 'identity.role.manage');
  const companies = memberCompanies(me.data);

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

      <p className="flex flex-wrap items-center gap-3 text-xs text-text-muted">
        <span className="flex items-center gap-1">
          <span className="h-3 w-3 rounded-sm bg-emerald-600" /> Full access
        </span>
        <span className="flex items-center gap-1">
          <span className="h-3 w-3 rounded-sm bg-emerald-400" /> Some changes
        </span>
        <span className="flex items-center gap-1">
          <span className="h-3 w-3 rounded-sm bg-sky-400" /> Can see
        </span>
        <span className="flex items-center gap-1">
          <span className="h-3 w-3 rounded-sm bg-slate-200" /> No access
        </span>
        <span>· one square per area of the app</span>
      </p>

      <section aria-label="Your custom roles" className="flex flex-col gap-3">
        <h2 className="text-lg font-semibold">Your custom roles</h2>
        {custom.length === 0 ? (
          <p className="rounded-lg border border-dashed border-border p-4 text-sm text-text-muted">
            None yet. Start from a built-in role and change what it can do.
          </p>
        ) : (
          <ul className="grid gap-3 sm:grid-cols-2">
            {custom.map((r) => (
              <RoleCard
                key={r.id}
                name={r.name}
                subtitle={`Based on ${system.find((s) => s.key === r.base)?.name ?? r.base} · ${
                  r.company_id ? companyNameOf(companies, r.company_id) : 'Every company'
                }`}
                level={r.level}
                people={r.member_count}
                permissions={roles.data.permissions}
                granted={r.permissions}
                companyIds={r.company_id ? [r.company_id] : companies.map((c) => c.id)}
                onChange={mayManage ? () => setEditing({ mode: 'edit', role: r }) : undefined}
              />
            ))}
          </ul>
        )}
      </section>

      <section aria-label="Built-in roles" className="flex flex-col gap-3">
        <h2 className="text-lg font-semibold">Built-in roles</h2>
        <ul className="grid gap-3 sm:grid-cols-2">
          {system.map((r) => (
            <RoleCard
              key={r.key}
              name={r.name}
              subtitle={r.description}
              level={r.level}
              permissions={roles.data.permissions}
              granted={r.permissions}
              owner={r.key === 'group_owner'}
              companyIds={companies.map((c) => c.id)}
            />
          ))}
        </ul>
      </section>
    </div>
  );
}

const levelIcon: Record<string, LucideIcon> = {
  group: ShieldCheck,
  company: Building2,
  guest: Eye,
};

function RoleCard({
  name,
  subtitle,
  level,
  people,
  permissions,
  granted,
  owner = false,
  companyIds,
  onChange,
}: {
  name: string;
  subtitle: string;
  level: keyof typeof levelLabel;
  people?: number;
  permissions: PermissionInfo[];
  granted: string[];
  owner?: boolean;
  companyIds: string[];
  onChange?: () => void;
}) {
  const navigate = useNavigate();
  const set = useMemo(
    () => new Set(owner ? permissions.map((p) => p.key) : granted),
    [owner, permissions, granted],
  );
  return (
    <li className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
      <div className="flex items-start gap-3">
        <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-brand/10 text-brand">
          {createElement(levelIcon[level] ?? ShieldCheck, {
            'aria-hidden': true,
            className: 'h-5 w-5',
          })}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">{name}</span>
          <span className="block text-xs text-text-muted">{subtitle}</span>
        </span>
        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
          {levelLabel[level]}
        </span>
      </div>
      <AccessDots permissions={permissions} granted={set} />
      <div className="flex flex-wrap items-center gap-2 text-xs text-text-muted">
        <span className="flex-1">
          {owner ? 'Everything, always' : `${set.size} of ${permissions.length} permissions`}
          {people !== undefined ? ` · ${people} ${people === 1 ? 'person' : 'people'}` : ''}
        </span>
        {owner ? null : (
          <Button
            type="button"
            variant="ghost"
            onClick={() => {
              startViewAs({
                name,
                kind: 'role',
                permissions: {
                  owner: false,
                  group: [...set].filter(
                    (k) => permissions.find((p) => p.key === k)?.scope === 'group',
                  ),
                  companies: Object.fromEntries(companyIds.map((id) => [id, [...set]])),
                  guest_company_ids: level === 'guest' ? companyIds : [],
                },
              });
              navigate('/');
            }}
          >
            <Eye aria-hidden className="h-4 w-4" /> Try it
          </Button>
        )}
        {onChange ? (
          <Button type="button" variant="ghost" onClick={onChange}>
            <Pencil aria-hidden className="h-4 w-4" /> Change
          </Button>
        ) : null}
      </div>
    </li>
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
  const companies = memberCompanies(me.data).filter((c) =>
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
    if (!existing || !(await confirmAction(`Delete the role “${existing.name}”?`))) return;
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
          <div className="grid gap-3">
            {byModule(roles.permissions.filter((p) => ceiling.has(p.key))).map(([module, list]) => (
              <AreaCard
                key={module}
                module={module}
                icon={moduleIcons[list[0]?.module ?? ''] ?? Settings2}
                list={list}
                checked={checked}
                onChange={setChecked}
              />
            ))}
          </div>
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

/**
 * One area of the app: a three-way choice (no access, can see, full access),
 * and every permission as a switch underneath.
 */
function AreaCard({
  module,
  icon,
  list,
  checked,
  onChange,
}: {
  module: string;
  icon: LucideIcon;
  list: PermissionInfo[];
  checked: Set<string>;
  onChange: (next: Set<string>) => void;
}) {
  const level = accessOf(list, checked);
  const [open, setOpen] = useState(level === 'some');
  const hasSee = list.some((p) => isSeeOnly(p.key));

  function setLevel(next: 'none' | 'see' | 'all') {
    const out = new Set(checked);
    for (const p of list) {
      const on = next === 'all' || (next === 'see' && isSeeOnly(p.key));
      if (on) out.add(p.key);
      else out.delete(p.key);
    }
    onChange(out);
  }

  const choices: { value: 'none' | 'see' | 'all'; label: string }[] = [
    { value: 'none', label: 'No access' },
    ...(hasSee ? [{ value: 'see' as const, label: 'Can see' }] : []),
    { value: 'all', label: 'Full access' },
  ];

  return (
    <div className="rounded-lg border border-border p-3">
      <div className="flex flex-wrap items-center gap-3">
        <span className="grid h-9 w-9 place-items-center rounded-md bg-slate-100 text-slate-700">
          {createElement(icon, { 'aria-hidden': true, className: 'h-5 w-5' })}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block text-sm font-semibold">{module}</span>
          <span className="block text-xs text-text-muted">
            {accessWords[level]} · {list.filter((p) => checked.has(p.key)).length} of {list.length}
          </span>
        </span>
        <span
          role="group"
          aria-label={`${module} access`}
          className="flex rounded-md border border-border p-0.5"
        >
          {choices.map((c) => (
            <button
              key={c.value}
              type="button"
              aria-pressed={level === c.value}
              onClick={() => setLevel(c.value)}
              className={`min-h-8 rounded px-2 text-xs font-semibold ${
                level === c.value
                  ? 'bg-brand text-brand-contrast'
                  : 'text-text-muted hover:bg-slate-100'
              }`}
            >
              {c.label}
            </button>
          ))}
        </span>
        <button
          type="button"
          aria-expanded={open}
          onClick={() => setOpen((o) => !o)}
          className="text-xs font-semibold text-brand underline"
        >
          {open ? 'Hide details' : 'Details'}
        </button>
      </div>
      {open ? (
        <ul className="mt-3 grid gap-1 border-t border-border pt-2 sm:grid-cols-2">
          {list.map((p) => (
            <li
              key={p.key}
              className="flex min-h-10 items-center gap-2 rounded-md px-1 hover:bg-slate-50"
            >
              <label className="flex flex-1 cursor-pointer items-center gap-3 text-sm">
                <input
                  type="checkbox"
                  role="switch"
                  className="peer sr-only"
                  checked={checked.has(p.key)}
                  onChange={(e) => {
                    const next = new Set(checked);
                    if (e.currentTarget.checked) next.add(p.key);
                    else next.delete(p.key);
                    onChange(next);
                  }}
                />
                <span
                  aria-hidden
                  className="relative h-5 w-9 shrink-0 rounded-full bg-slate-300 transition peer-checked:bg-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand after:absolute after:left-0.5 after:top-0.5 after:h-4 after:w-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-4"
                />
                <span className="flex-1">{p.label}</span>
              </label>
              <span className="text-xs text-text-muted">
                {isSeeOnly(p.key) ? 'see' : 'change'}
                {p.scope === 'group' ? ' · group-wide' : ''}
              </span>
              {p.sensitive ? (
                <span className="rounded bg-amber-100 px-1.5 text-xs text-amber-900">
                  Hidden field
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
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
          {byModule(roles.permissions).map(([module, list]) => (
            <tbody key={module}>
              <tr className="bg-slate-50">
                <th
                  scope="rowgroup"
                  colSpan={columns.length + 1}
                  className="sticky left-0 p-2 text-left text-xs font-semibold uppercase tracking-wide text-text-muted"
                >
                  {module}
                </th>
              </tr>
              {list.map((p) => (
                <tr key={p.key} className="border-t border-border">
                  <th scope="row" className="sticky left-0 bg-surface p-2 text-left font-normal">
                    {p.label}
                  </th>
                  {columns.map((c) => (
                    <td key={c.id} className="p-2 text-center">
                      {c.permissions.has(p.key) || c.id === 'group_owner' ? (
                        <span
                          aria-label="Yes"
                          className="inline-grid h-5 w-5 place-items-center rounded-full bg-emerald-100 text-emerald-700"
                        >
                          <Check aria-hidden className="h-3.5 w-3.5" />
                        </span>
                      ) : (
                        <span
                          aria-label="No"
                          className="inline-grid h-5 w-5 place-items-center text-slate-300"
                        >
                          <Minus aria-hidden className="h-3.5 w-3.5" />
                        </span>
                      )}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          ))}
        </table>
      </div>
    </Card>
  );
}
