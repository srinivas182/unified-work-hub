import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../../components/ui';
import { api, unwrap, useMe } from '../../../lib/api';
import { field, useSubmit } from '../../../lib/forms';
import { companiesWhere, memberCompanies } from '../../../lib/permissions';
import { roleBody, roleChoices, useRoles } from '../../../lib/roles';
import { FormMessage } from '../../auth/AuthLayout';
import { companyNameOf, selectClass } from './shared';
import { confirmAction } from '../../../lib/confirm';

interface InviteLink {
  id: string;
  company_id: string;
  role_name: string;
  allowed_domain: string | null;
  max_uses: number | null;
  uses: number;
  status: 'open' | 'expired' | 'used_up' | 'off';
  expires_at: string;
}

const statusLabel: Record<InviteLink['status'], string> = {
  open: 'Open',
  expired: 'Expired',
  used_up: 'Used up',
  off: 'Turned off',
};

/** One link to share in a team chat. Everyone who uses it waits for approval. */
export function InviteLinksCard() {
  const me = useMe();
  const roles = useRoles();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [url, setUrl] = useState<string>();
  const allowed = companiesWhere(me.data, 'identity.invitation.create');
  const companies = memberCompanies(me.data);
  const [companyId, setCompanyId] = useState('');
  const company = companyId || allowed[0] || '';

  const links = useQuery({
    queryKey: ['invite-links'],
    queryFn: async () =>
      (unwrap(await api.GET('/invite-links')) as unknown as { data: InviteLink[] }).data,
    enabled: allowed.length > 0,
  });

  if (allowed.length === 0) return null;

  async function onCreate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const maxUses = field(data, 'max_uses');
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/invite-links', {
          body: {
            company_id: company,
            ...roleBody(field(data, 'role')),
            expires_in_days: Number(field(data, 'expires_in_days')),
            ...(maxUses ? { max_uses: Number(maxUses) } : {}),
            ...(field(data, 'allowed_domain')
              ? { allowed_domain: field(data, 'allowed_domain') }
              : {}),
          } as never,
        }),
      ),
    );
    if (!result) return;
    setUrl((result as unknown as { url: string }).url);
    await queryClient.invalidateQueries({ queryKey: ['invite-links'] });
  }

  async function turnOff(id: string) {
    if (
      !(await confirmAction(
        'Turn off this invite link? Anyone who has it can’t join with it any more.',
      ))
    )
      return;
    await api.DELETE('/invite-links/{link}', { params: { path: { link: id } } });
    await queryClient.invalidateQueries({ queryKey: ['invite-links'] });
  }

  return (
    <Card title="Invite link">
      <p className="mb-3 text-sm text-text-muted">
        Share one link in your team’s WhatsApp group. People who use it appear under “Waiting for
        approval”.
      </p>
      {url ? (
        <div className="mb-4 flex flex-col gap-2 rounded-md bg-green-50 p-3 text-sm">
          <p className="break-all font-mono text-xs">{url}</p>
          <span className="flex gap-3">
            <button
              type="button"
              className="font-semibold underline"
              onClick={() => void navigator.clipboard?.writeText(url)}
            >
              Copy link
            </button>
            <a
              className="font-semibold underline"
              href={`https://wa.me/?text=${encodeURIComponent(`Join us on Unified Work Hub: ${url}`)}`}
              target="_blank"
              rel="noopener noreferrer"
            >
              Share on WhatsApp
            </a>
          </span>
          <p className="text-xs text-text-muted">
            We show the link only once. Turn it off below if it gets out.
          </p>
        </div>
      ) : null}
      <form className="grid gap-3 sm:grid-cols-2" onSubmit={onCreate} noValidate>
        <div className="sm:col-span-2">
          <FormMessage message={form.message} />
        </div>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Company
          <select
            className={selectClass}
            value={company}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
          >
            {allowed.map((id) => (
              <option key={id} value={id}>
                {companyNameOf(companies, id)}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Role
          <select name="role" className={selectClass} defaultValue="staff">
            {roleChoices(roles.data, company).map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Works for
          <select name="expires_in_days" className={selectClass} defaultValue="14">
            {[1, 7, 14, 30, 90].map((d) => (
              <option key={d} value={d}>
                {d === 1 ? '1 day' : `${d} days`}
              </option>
            ))}
          </select>
        </label>
        <Field
          name="max_uses"
          type="number"
          label="Most people (optional)"
          min={1}
          max={1000}
          error={form.fieldErrors.max_uses}
        />
        <div className="sm:col-span-2">
          <Field
            name="allowed_domain"
            label="Only emails ending in (optional)"
            hint="Like ekasi.co.za"
            error={form.fieldErrors.allowed_domain}
          />
        </div>
        <Button type="submit" loading={form.busy} className="self-start">
          Create link
        </Button>
      </form>

      {(links.data ?? []).length > 0 ? (
        <ul className="mt-4 flex flex-col divide-y divide-border">
          {(links.data ?? []).map((l) => (
            <li key={l.id} className="flex items-center justify-between gap-3 py-2 text-sm">
              <span>
                {companyNameOf(companies, l.company_id)} · {l.role_name}
                <span className="block text-xs text-text-muted">
                  {l.uses}
                  {l.max_uses ? ` of ${l.max_uses}` : ''} used · until{' '}
                  {new Date(l.expires_at).toLocaleDateString('en-ZA')}
                  {l.allowed_domain ? ` · @${l.allowed_domain} only` : ''}
                </span>
              </span>
              <span className="flex items-center gap-2">
                <span className="text-xs font-semibold">{statusLabel[l.status]}</span>
                {l.status === 'open' ? (
                  <Button type="button" variant="ghost" onClick={() => void turnOff(l.id)}>
                    Turn off
                  </Button>
                ) : null}
              </span>
            </li>
          ))}
        </ul>
      ) : null}
    </Card>
  );
}
