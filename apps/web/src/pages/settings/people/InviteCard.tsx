import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../../components/ui';
import { api, unwrap, useMe } from '../../../lib/api';
import { field, useSubmit } from '../../../lib/forms';
import { companiesWhere, memberCompanies } from '../../../lib/permissions';
import { roleBody, roleChoices, useRoles } from '../../../lib/roles';
import { FormMessage } from '../../auth/AuthLayout';
import { contactsFromCsv, selectClass } from './shared';

type Mode = 'email' | 'phone' | 'many';

interface BulkRow {
  row: number;
  value: string;
  status: 'invited' | 'failed';
  error: string | null;
  whatsapp_url: string | null;
}

/** Invite one person by email or cell number, or many at once (pasted from a spreadsheet). */
export function InviteCard() {
  const me = useMe();
  const roles = useRoles();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [mode, setMode] = useState<Mode>('email');
  const [shared, setShared] = useState<{
    link: string;
    whatsapp: string | null;
    email: string | null;
  }>();
  const [bulk, setBulk] = useState<BulkRow[]>();
  const [people, setPeople] = useState('');
  const allowed = companiesWhere(me.data, 'identity.invitation.create');
  const companies = memberCompanies(me.data).filter((c) => allowed.includes(c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const isGroupLevel = Boolean(
    me.data?.permissions?.owner || me.data?.memberships.some((m) => m.company_id === null),
  );

  if (companies.length === 0) return null;

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const element = event.currentTarget;
    const data = new FormData(element);
    const role = roleBody(field(data, 'role'));
    setShared(undefined);
    setBulk(undefined);

    if (mode === 'many') {
      const people = field(data, 'people')
        .split(/[\n,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);
      const result = await form.run(async () =>
        unwrap(
          await api.POST('/invitations/bulk', {
            body: { company_id: company, people, ...role } as never,
          }),
        ),
      );
      if (!result) return;
      setBulk((result as unknown as { data: BulkRow[] }).data);
    } else {
      const contact = field(data, mode);
      const result = await form.run(async () =>
        unwrap(
          await api.POST('/invitations', {
            body: {
              company_id: company,
              ...role,
              ...(mode === 'email' ? { email: contact } : { phone: contact }),
            } as never,
          }),
        ),
      );
      if (!result) return;
      const r = result as unknown as { link: string; whatsapp_url: string | null };
      setShared({
        link: r.link,
        whatsapp: r.whatsapp_url,
        email: mode === 'email' ? contact : null,
      });
    }
    element.reset();
    setPeople('');
    await queryClient.invalidateQueries({ queryKey: ['invitations'] });
  }

  return (
    <Card title="Invite people">
      {shared ? (
        <div className="mb-4 flex flex-col gap-2 rounded-md bg-green-50 p-3 text-sm">
          {shared.email ? (
            <p>We’ve emailed an invitation to {shared.email}.</p>
          ) : shared.whatsapp ? (
            <a
              href={shared.whatsapp}
              target="_blank"
              rel="noopener noreferrer"
              className="self-start rounded-md bg-[#128C7E] px-4 py-2.5 font-semibold text-white"
            >
              Share on WhatsApp
            </a>
          ) : null}
          <button
            type="button"
            className="self-start font-semibold underline"
            onClick={() => void navigator.clipboard?.writeText(shared.link)}
          >
            Copy the invitation link
          </button>
        </div>
      ) : null}

      {bulk ? (
        <div className="mb-4 rounded-md bg-surface-muted p-3 text-sm" role="status">
          <p className="font-semibold">
            Invited {bulk.filter((r) => r.status === 'invited').length} of {bulk.length}.
          </p>
          <ul className="mt-2 flex flex-col gap-1">
            {bulk.map((r) => (
              <li key={r.row} className="flex justify-between gap-2">
                <span>{r.value}</span>
                {r.status === 'failed' ? (
                  <span className="text-danger">{r.error}</span>
                ) : r.whatsapp_url ? (
                  <a
                    className="font-semibold underline"
                    href={r.whatsapp_url}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Share on WhatsApp
                  </a>
                ) : (
                  <span className="text-text-muted">Emailed</span>
                )}
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
        <FormMessage message={form.message} />
        <fieldset className="flex flex-wrap gap-4 text-sm">
          <legend className="mb-1 text-sm font-semibold">Invite by</legend>
          {(
            [
              ['email', 'Email'],
              ['phone', 'Cell number (WhatsApp)'],
              ['many', 'Many at once'],
            ] as const
          ).map(([value, label]) => (
            <label key={value} className="flex items-center gap-2">
              <input
                type="radio"
                name="mode"
                checked={mode === value}
                onChange={() => setMode(value)}
              />
              {label}
            </label>
          ))}
        </fieldset>
        {mode === 'email' ? (
          <Field
            key="email"
            name="email"
            type="email"
            label="Email address"
            required
            error={form.fieldErrors.email}
          />
        ) : mode === 'phone' ? (
          <Field
            key="phone"
            name="phone"
            type="tel"
            label="Cell number"
            hint="Like 082 123 4567"
            required
            error={form.fieldErrors.phone}
          />
        ) : (
          <label className="flex flex-col gap-1.5 text-sm font-semibold">
            Email addresses or cell numbers
            <textarea
              name="people"
              rows={5}
              required
              value={people}
              onChange={(e) => setPeople(e.target.value)}
              className="rounded-md border border-border bg-surface p-3 font-normal"
              placeholder={'thandi@ekasi.co.za\n082 123 4567'}
            />
            <span className="text-xs font-normal text-text-muted">
              One per line, up to 100. Paste a column from a spreadsheet, or{' '}
              <label className="cursor-pointer underline">
                upload a CSV
                <input
                  type="file"
                  accept=".csv,text/csv"
                  className="sr-only"
                  onChange={(e) => {
                    const f = e.target.files?.[0];
                    if (f) void f.text().then((t) => setPeople(contactsFromCsv(t).join('\n')));
                  }}
                />
              </label>
              .
            </span>
          </label>
        )}
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Company
          <select
            name="company_id"
            className={selectClass}
            value={company}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Role
          <select name="role" className={selectClass} defaultValue="staff">
            {roleChoices(roles.data, company, { group: isGroupLevel, guest: true }).map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
                {r.level === 'group' ? ' (every company)' : ''}
              </option>
            ))}
          </select>
          {form.fieldErrors.role ? (
            <span role="alert" className="text-xs text-danger">
              {form.fieldErrors.role}
            </span>
          ) : null}
        </label>
        <Button type="submit" loading={form.busy} className="self-start">
          {mode === 'many' ? 'Send invitations' : 'Send invitation'}
        </Button>
      </form>
    </Card>
  );
}
