import { type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { CompanyMark } from '../../lib/branding';
import { useCompanies } from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';

/** The group's companies; group owners and admins can add more. */
export function CompaniesPage() {
  const companies = useCompanies();
  const me = useMe();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const canManageGroup =
    me.data?.memberships.some((m) => m.role === 'group_owner' || m.role === 'group_admin') ?? false;

  async function onAdd(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const element = event.currentTarget;
    const name = field(new FormData(element), 'name');
    const ok = await form.run(async () => unwrap(await api.POST('/companies', { body: { name } })));
    if (!ok) return;
    element.reset();
    await queryClient.invalidateQueries({ queryKey: ['companies'] });
    await queryClient.invalidateQueries({ queryKey: ['me'] });
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Companies</h1>
      <Card>
        <ul className="flex flex-col divide-y divide-border">
          {(companies.data?.data ?? []).map((c) => (
            <li key={c.id} className="flex items-center justify-between gap-3 py-3">
              <span className="flex items-center gap-3">
                <CompanyMark company={c} />
                <span>
                  <span className="font-semibold">{c.name}</span>
                  {c.archived ? (
                    <span className="ml-2 text-xs text-text-muted">Archived</span>
                  ) : null}
                  <span className="block text-xs text-text-muted">
                    {c.addresses.find((a) => a.is_primary)?.host ?? 'Uses the group’s address'}
                  </span>
                </span>
              </span>
              {c.archived ? null : (
                <Link
                  to={`/settings/companies/${c.id}`}
                  className="text-sm font-semibold text-brand underline"
                >
                  Branding and addresses
                </Link>
              )}
            </li>
          ))}
        </ul>
      </Card>
      {canManageGroup ? (
        <Card title="Add a company">
          <form
            className="flex flex-col gap-4 sm:flex-row sm:items-end"
            onSubmit={onAdd}
            noValidate
          >
            <div className="flex-1">
              <Field name="name" label="Company name" required error={form.fieldErrors.name} />
            </div>
            <Button type="submit" loading={form.busy}>
              Add company
            </Button>
          </form>
          <p className="mt-2 text-xs text-text-muted">
            It gets its own web address straight away. You can add your own domain afterwards.
          </p>
          <FormMessage message={form.message} />
        </Card>
      ) : null}
    </div>
  );
}
