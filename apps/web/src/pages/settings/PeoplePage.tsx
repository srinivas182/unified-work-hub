import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';

interface Invitation {
  id: string;
  company_id: string;
  email: string | null;
  phone: string | null;
  role: string;
  status: 'pending' | 'accepted' | 'cancelled' | 'expired';
  expires_at: string;
}

const roles = [
  { value: 'staff', label: 'Staff' },
  { value: 'company_admin', label: 'Company admin' },
  { value: 'group_admin', label: 'Group admin (all companies)' },
];

const statusLabel: Record<Invitation['status'], string> = {
  pending: 'Waiting',
  accepted: 'Joined',
  cancelled: 'Cancelled',
  expired: 'Expired',
};

/** Invite people by email or cell number, and see who's been invited. */
export function PeoplePage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const [by, setBy] = useState<'email' | 'phone'>('email');
  const [shared, setShared] = useState<{
    link: string;
    whatsapp: string | null;
    email: string | null;
  }>();
  const form = useSubmit();
  const companies = me.data?.workspace?.companies ?? [];

  const invitations = useQuery({
    queryKey: ['invitations'],
    queryFn: async () =>
      (unwrap(await api.GET('/invitations')) as unknown as { data: Invitation[] }).data,
  });

  async function onInvite(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const formElement = event.currentTarget;
    const data = new FormData(formElement);
    const contact = field(data, by);
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/invitations', {
          body: {
            company_id: field(data, 'company_id'),
            role: field(data, 'role') as 'staff',
            ...(by === 'email' ? { email: contact } : { phone: contact }),
          },
        }),
      ),
    );
    if (!result) return;
    const r = result as unknown as { link: string; whatsapp_url: string | null };
    setShared({ link: r.link, whatsapp: r.whatsapp_url, email: by === 'email' ? contact : null });
    formElement.reset();
    await queryClient.invalidateQueries({ queryKey: ['invitations'] });
  }

  const companyName = (id: string) => companies.find((c) => c.id === id)?.name ?? '';

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <h1 className="text-2xl font-bold">People</h1>

      <Card title="Invite someone">
        {shared ? (
          <div className="mb-4 flex flex-col gap-2 rounded-md bg-green-50 p-3 text-sm">
            {shared.email ? (
              <p>We’ve emailed an invitation to {shared.email}.</p>
            ) : (
              <>
                <p>Send them the invitation on WhatsApp:</p>
                {shared.whatsapp ? (
                  <a
                    href={shared.whatsapp}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="self-start rounded-md bg-[#128C7E] px-4 py-2.5 font-semibold text-white"
                  >
                    Share on WhatsApp
                  </a>
                ) : null}
              </>
            )}
            <button
              type="button"
              className="self-start font-semibold underline"
              onClick={() => void navigator.clipboard?.writeText(shared.link)}
            >
              Copy the invitation link
            </button>
          </div>
        ) : null}

        <form className="flex flex-col gap-4" onSubmit={onInvite} noValidate>
          <FormMessage message={form.message} />
          <fieldset className="flex gap-4 text-sm">
            <legend className="mb-1 text-sm font-semibold">Invite by</legend>
            {(['email', 'phone'] as const).map((option) => (
              <label key={option} className="flex items-center gap-2">
                <input
                  type="radio"
                  name="by"
                  checked={by === option}
                  onChange={() => setBy(option)}
                />
                {option === 'email' ? 'Email' : 'Cell number (WhatsApp)'}
              </label>
            ))}
          </fieldset>
          {by === 'email' ? (
            <Field
              key="email"
              name="email"
              type="email"
              label="Email address"
              required
              error={form.fieldErrors.email}
            />
          ) : (
            <Field
              key="phone"
              name="phone"
              type="tel"
              label="Cell number"
              hint="Like 082 123 4567"
              required
              error={form.fieldErrors.phone}
            />
          )}
          <label className="flex flex-col gap-1.5 text-sm font-semibold">
            Company
            <select
              name="company_id"
              className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
              required
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            {form.fieldErrors.company_id ? (
              <span role="alert" className="text-xs text-danger">
                {form.fieldErrors.company_id}
              </span>
            ) : null}
          </label>
          <label className="flex flex-col gap-1.5 text-sm font-semibold">
            Role
            <select
              name="role"
              className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
              defaultValue="staff"
            >
              {roles.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
          </label>
          <Button type="submit" loading={form.busy} className="self-start">
            Send invitation
          </Button>
        </form>
      </Card>

      <Card title="Invitations">
        {invitations.data && invitations.data.length === 0 ? (
          <EmptyState
            title="No invitations yet"
            message="Invite your team above. They’ll appear here until they join."
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {(invitations.data ?? []).map((i) => (
              <li key={i.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <span>
                  {i.email ?? i.phone}
                  <span className="block text-xs text-text-muted">
                    {companyName(i.company_id)} ·{' '}
                    {roles.find((r) => r.value === i.role)?.label ?? i.role}
                  </span>
                </span>
                <span className="flex items-center gap-2">
                  <span className="text-xs font-semibold">{statusLabel[i.status]}</span>
                  {i.status === 'pending' ? (
                    <Button
                      type="button"
                      variant="ghost"
                      onClick={() =>
                        void api
                          .DELETE('/invitations/{invitation}', {
                            params: { path: { invitation: i.id } },
                          })
                          .then(() => queryClient.invalidateQueries({ queryKey: ['invitations'] }))
                      }
                    >
                      Cancel
                    </Button>
                  ) : null}
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}
