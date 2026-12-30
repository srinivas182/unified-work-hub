import { useState, type FormEvent } from 'react';
import type { ModuleInsights } from '../lib/insights';
import { ModuleKpis } from '../components/ModuleKpis';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Handshake, Plus } from 'lucide-react';
import { Button, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { isEmail } from '../lib/validate';
import { FormMessage } from '../pages/auth/AuthLayout';
import { rand, type PartnerOverview } from '../partners/client';
import { hq } from './client';
import { useHqCan } from './hooks';

interface PartnerRow {
  id: string;
  name: string;
  code: string;
  email: string;
  commission_percent: number;
  commission_months: number;
  status: 'active' | 'paused';
  payout_details: string | null;
  since: string;
  balance: number;
  earned: number;
  customers: number;
  paying: number;
}

type PartnerDetail = PartnerRow &
  Omit<PartnerOverview, 'partner' | 'me'> & {
    people: { id: string; name: string; email: string; last_sign_in_at: string | null }[];
  };

/** HQ → Partners (Sprint 46A, ADR-0131): resellers, their customers, what we owe them and payouts. */
export function PartnersPage() {
  const qc = useQueryClient();
  const canManage = useHqCan('subscriptions.manage');
  const list = useQuery({
    queryKey: ['hq-partners'],
    queryFn: async () => (await hq<{ data: PartnerRow[] }>('GET', 'partners')).data,
  });
  const [open, setOpen] = useState<string | null>(null);
  const [adding, setAdding] = useState(false);
  const form = useSubmit();

  async function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const f = new FormData(event.currentTarget);
    if (
      !form.check({
        name: !field(f, 'name') && 'Fill in the business name.',
        contact_name: !field(f, 'contact_name') && 'Fill in who we deal with there.',
        email: !field(f, 'email')
          ? 'Fill in their email: they sign in with it.'
          : !isEmail(field(f, 'email')) && 'Type an email address, like name@company.co.za.',
      })
    )
      return;
    const r = await form.run(() =>
      hq<{ data: PartnerDetail }>('POST', 'partners', {
        name: field(f, 'name'),
        contact_name: field(f, 'contact_name'),
        email: field(f, 'email'),
        code: field(f, 'code') || null,
        commission_percent: Number(field(f, 'commission_percent') || 20),
        commission_months: Number(field(f, 'commission_months') || 12),
      }),
    );
    if (r) {
      setAdding(false);
      setOpen(r.data.id);
      await qc.invalidateQueries({ queryKey: ['hq-partners'] });
    }
  }

  const rows = list.data ?? [];
  const owed = rows.reduce((t, p) => t + p.balance, 0);
  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="flex-1">
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Handshake aria-hidden className="h-6 w-6" /> Partners
          </h1>
          <p className="text-sm text-text-muted">
            IT resellers who bring customers. They earn a share of what their customers pay, before
            VAT. We owe partners {rand(owed)} in total.
          </p>
        </div>
        {canManage ? (
          <Button onClick={() => setAdding(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Add partner
          </Button>
        ) : null}
      </header>

      <ModuleKpis
        module="hq-partners"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/partners')).data}
      />

      {adding ? (
        <form
          onSubmit={(e) => void add(e)}
          className="grid gap-3 rounded-lg border border-border bg-surface p-4 sm:grid-cols-3"
          noValidate
        >
          <Field
            name="name"
            label="Business name"
            placeholder="Ekasi iT Solutions"
            required
            error={form.fieldErrors.name}
          />
          <Field
            name="contact_name"
            label="Contact person"
            placeholder="Sipho Ndlovu"
            required
            error={form.fieldErrors.contact_name}
          />
          <Field
            name="email"
            type="email"
            label="Their email (they sign in with it)"
            required
            error={form.fieldErrors.email}
          />
          <Field
            name="code"
            label="Referral code (optional)"
            placeholder="EKASI"
            error={form.fieldErrors.code}
          />
          <Field name="commission_percent" type="number" label="Share (%)" defaultValue="20" />
          <Field
            name="commission_months"
            type="number"
            label="For how many months"
            defaultValue="12"
          />
          <div className="flex items-center gap-2 sm:col-span-3">
            <Button type="submit" loading={form.busy}>
              Add partner
            </Button>
            <Button type="button" variant="ghost" onClick={() => setAdding(false)}>
              Cancel
            </Button>
            <FormMessage message={form.message} />
          </div>
        </form>
      ) : null}

      <div className="overflow-x-auto rounded-lg border border-border bg-surface">
        <table className="w-full text-left text-sm">
          <thead className="text-xs text-text-muted">
            <tr>
              <th className="px-4 py-2 font-semibold">Partner</th>
              <th className="px-2 py-2 font-semibold">Code</th>
              <th className="px-2 py-2 font-semibold">Share</th>
              <th className="px-2 py-2 font-semibold">Customers</th>
              <th className="px-2 py-2 font-semibold">Earned</th>
              <th className="px-4 py-2 font-semibold">Owed</th>
            </tr>
          </thead>
          <tbody>
            {rows.length === 0 ? (
              <tr>
                <td colSpan={6} className="px-4 py-6 text-text-muted">
                  No partners yet. Add Ekasi first.
                </td>
              </tr>
            ) : null}
            {rows.map((p) => (
              <tr
                key={p.id}
                className="cursor-pointer border-t border-border hover:bg-surface-muted"
                onClick={() => setOpen(p.id)}
              >
                <td className="px-4 py-2">
                  <p className="font-semibold">{p.name}</p>
                  <p className="text-xs text-text-muted">
                    {p.email}
                    {p.status === 'paused' ? ' · paused' : ''}
                  </p>
                </td>
                <td className="px-2 py-2 font-mono">{p.code}</td>
                <td className="px-2 py-2">
                  {p.commission_percent}% for {p.commission_months} months
                </td>
                <td className="px-2 py-2">
                  {p.customers} ({p.paying} paying)
                </td>
                <td className="px-2 py-2">{rand(p.earned)}</td>
                <td className="px-4 py-2 font-semibold">{rand(p.balance)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {open ? <PartnerPanel id={open} canManage={canManage} onClose={() => setOpen(null)} /> : null}
    </div>
  );
}

function PartnerPanel({
  id,
  canManage,
  onClose,
}: {
  id: string;
  canManage: boolean;
  onClose: () => void;
}) {
  const qc = useQueryClient();
  const detail = useQuery({
    queryKey: ['hq-partner', id],
    queryFn: async () => (await hq<{ data: PartnerDetail }>('GET', `partners/${id}`)).data,
  });
  const form = useSubmit();
  const d = detail.data;
  if (!d) return null;
  const refresh = async (data: PartnerDetail) => {
    qc.setQueryData(['hq-partner', id], data);
    await qc.invalidateQueries({ queryKey: ['hq-partners'] });
  };

  async function payout(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const f = new FormData(event.currentTarget);
    const r = await form.run(() =>
      hq<{ data: PartnerDetail }>('POST', `partners/${id}/payouts`, {
        amount: Math.round(Number(field(f, 'amount')) * 100),
        note: field(f, 'note'),
      }),
    );
    if (r) await refresh(r.data);
  }

  return (
    <section
      aria-label={d.name}
      className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-4"
    >
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="flex-1 text-lg font-semibold">{d.name}</h2>
        {canManage ? (
          <Button
            variant="secondary"
            onClick={() =>
              void hq<{ data: PartnerDetail }>('PATCH', `partners/${id}`, {
                status: d.status === 'active' ? 'paused' : 'active',
              }).then((r) => refresh(r.data))
            }
          >
            {d.status === 'active' ? 'Pause' : 'Turn back on'}
          </Button>
        ) : null}
        <Button variant="ghost" onClick={onClose}>
          Close
        </Button>
      </div>
      <p className="text-sm">
        Link: <code className="rounded bg-surface-muted px-1">{d.link}</code> · Earned{' '}
        {rand(d.earned)} · Paid {rand(d.paid_out)} · <strong>Owed {rand(d.balance)}</strong>
      </p>
      <p className="text-xs text-text-muted">
        People: {d.people.map((p) => `${p.name} (${p.email})`).join(', ')}
      </p>
      <table className="w-full text-left text-sm">
        <thead className="text-xs text-text-muted">
          <tr>
            <th className="py-1 font-semibold">Customer</th>
            <th className="py-1 font-semibold">Stage</th>
            <th className="py-1 font-semibold">Earned</th>
          </tr>
        </thead>
        <tbody>
          {d.customers.map((c) => (
            <tr key={c.id} className="border-t border-border">
              <td className="py-1.5">{c.name}</td>
              <td className="py-1.5 capitalize">{c.stage}</td>
              <td className="py-1.5">{c.earned > 0 ? rand(c.earned) : '—'}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {canManage && d.balance > 0 ? (
        <form
          onSubmit={(e) => void payout(e)}
          className="flex flex-wrap items-end gap-2"
          noValidate
        >
          <Field
            name="amount"
            type="number"
            label="Paid to them (R)"
            defaultValue={(d.balance / 100).toFixed(2)}
          />
          <Field name="note" label="Reference" placeholder="EFT 2 March" required />
          <Button type="submit" loading={form.busy}>
            Record payout
          </Button>
          <FormMessage message={form.message} />
        </form>
      ) : null}
    </section>
  );
}
