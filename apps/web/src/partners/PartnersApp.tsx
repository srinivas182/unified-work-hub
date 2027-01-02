import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Navigate, useNavigate, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Copy, Handshake, LogOut, Send } from 'lucide-react';
import { Button, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { partnerApi, rand, type PartnerCustomer, type PartnerOverview } from './client';

function Centered({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main className="flex min-h-screen items-center justify-center bg-background p-6">
      <div className="w-full max-w-md rounded-xl border border-border bg-surface p-8 shadow-sm">
        <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
          <Handshake aria-hidden className="h-4 w-4" /> Unified Work Hub partners
        </p>
        <h1 className="mb-6 mt-1 text-2xl font-bold">{title}</h1>
        {children}
      </div>
    </main>
  );
}

/** Sign in with an emailed link: no password to remember. */
export function PartnerSignInPage() {
  const form = useSubmit();
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [params] = useSearchParams();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const email = field(new FormData(event.currentTarget), 'email');
    if (await form.run(() => partnerApi('POST', 'sign-in/link', { email }))) setSentTo(email);
  }

  return (
    <Centered title="Sign in">
      {sentTo ? (
        <p className="text-sm">
          If <strong>{sentTo}</strong> is a partner address, a sign-in link is on its way. It works
          once, for 15 minutes.
        </p>
      ) : (
        <form className="flex flex-col gap-4" onSubmit={onSubmit} noValidate>
          <FormMessage
            message={
              form.message ??
              (params.get('expired') ? 'That link has expired. Ask for a new one.' : undefined)
            }
          />
          <Field name="email" type="email" label="Your work email" autoComplete="email" required />
          <Button type="submit" loading={form.busy}>
            Email me a sign-in link
          </Button>
        </form>
      )}
    </Centered>
  );
}

/** Opening the emailed link signs in. */
export function PartnerLinkPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const started = useRef(false);
  useEffect(() => {
    if (started.current) return;
    started.current = true;
    void partnerApi<{ data: PartnerOverview }>('POST', 'sign-in', {
      token: params.get('token') ?? '',
    })
      .then((r) => {
        qc.setQueryData(['partner-me'], r.data);
        navigate('/', { replace: true });
      })
      .catch(() => navigate('/sign-in?expired=1', { replace: true }));
  }, [navigate, params, qc]);
  return <Centered title="Signing you in…">{null}</Centered>;
}

const stageStyle = {
  invited: 'bg-surface-muted text-text-muted ring-border',
  trial: 'bg-amber-50 text-amber-900 ring-amber-300',
  paying: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
};
const stageWord = { invited: 'Invited', trial: 'On free trial', paying: 'Paying' };

/** The partner's home: their link, what they've earned, inviting a customer, and every customer's stage. */
export function PartnerHome() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const me = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['partner-me'],
    retry: false,
    queryFn: async () => (await partnerApi<{ data: PartnerOverview }>('GET', 'me')).data,
  });
  const [copied, setCopied] = useState(false);
  const form = useSubmit();
  const [sent, setSent] = useState<string | null>(null);
  if (me.isError) return <Navigate to="/sign-in" replace />;
  const d = me.data;
  if (!d) return <p className="p-6 text-sm text-text-muted">Loading…</p>;

  async function invite(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const el = event.currentTarget;
    const f = new FormData(el);
    const r = await form.run(() =>
      partnerApi<{ data: PartnerOverview }>('POST', 'invitations', {
        customer_name: field(f, 'customer_name'),
        email: field(f, 'email'),
        note: field(f, 'note') || null,
      }),
    );
    if (r) {
      qc.setQueryData(['partner-me'], r.data);
      setSent(field(f, 'email'));
      el.reset();
    }
  }

  const paying = d.customers.filter((c) => c.stage === 'paying').length;
  return (
    <div className="min-h-screen bg-background">
      <header className="border-b border-border bg-surface">
        <div className="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
          <Handshake aria-hidden className="h-5 w-5 text-brand" />
          <p className="flex-1 font-semibold">{d.partner.name} · partner portal</p>
          <span className="hidden text-sm text-text-muted sm:inline">{d.me.name}</span>
          <Button
            variant="ghost"
            onClick={() => void partnerApi('POST', 'sign-out').then(() => navigate('/sign-in'))}
          >
            <LogOut aria-hidden className="h-4 w-4" /> Sign out
          </Button>
        </div>
      </header>
      <main className="mx-auto flex max-w-5xl flex-col gap-5 p-4 sm:p-6">
        <section className="grid gap-3 sm:grid-cols-4" aria-label="Your numbers">
          {[
            ['Owed to you', rand(d.balance)],
            ['Earned so far', rand(d.earned)],
            ['Customers', String(d.customers.filter((c) => c.stage !== 'invited').length)],
            ['Paying', String(paying)],
          ].map(([label, value]) => (
            <div key={label} className="rounded-lg border border-border bg-surface p-4">
              <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {label}
              </p>
              <p className="mt-1 text-2xl font-bold">{value}</p>
            </div>
          ))}
        </section>

        <section
          className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
          aria-labelledby="link-h"
        >
          <h2 id="link-h" className="font-semibold">
            Your link
          </h2>
          <p className="text-sm text-text-muted">
            Anyone who signs up with it is your customer. You earn {d.partner.commission_percent}%
            of what they pay us (before VAT) for their first {d.partner.commission_months} months.
          </p>
          <div className="flex gap-2">
            <code className="flex-1 overflow-x-auto rounded-md bg-surface-muted px-3 py-2.5 text-sm">
              {d.link}
            </code>
            <Button
              variant="secondary"
              onClick={() =>
                void navigator.clipboard?.writeText(d.link).then(() => setCopied(true))
              }
            >
              {copied ? (
                <Check aria-hidden className="h-4 w-4" />
              ) : (
                <Copy aria-hidden className="h-4 w-4" />
              )}
              {copied ? 'Copied' : 'Copy'}
            </Button>
          </div>
          <p className="text-xs text-text-muted">
            Your code: <span className="font-mono font-semibold">{d.partner.code}</span>
          </p>
        </section>

        <section
          className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
          aria-labelledby="invite-h"
        >
          <h2 id="invite-h" className="font-semibold">
            Invite a customer
          </h2>
          <form className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => void invite(e)} noValidate>
            <Field
              name="customer_name"
              label="Business name"
              placeholder="Mzansi Plumbing"
              required
            />
            <Field
              name="email"
              type="email"
              label="Owner’s email"
              placeholder="owner@mzansi.co.za"
              required
            />
            <div className="sm:col-span-2">
              <Field
                name="note"
                label="A note from you (optional)"
                placeholder="As we discussed on Tuesday."
              />
            </div>
            <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
              <Button type="submit" loading={form.busy}>
                <Send aria-hidden className="h-4 w-4" /> Send invitation
              </Button>
              <FormMessage message={form.message} />
              {sent && !form.message ? (
                <p role="status" className="text-sm text-emerald-800">
                  Sent to {sent}. They appear below as they sign up and pay.
                </p>
              ) : null}
            </div>
          </form>
        </section>

        <section
          className="rounded-lg border border-border bg-surface"
          aria-labelledby="customers-h"
        >
          <h2 id="customers-h" className="px-4 pt-4 font-semibold">
            Your customers
          </h2>
          {d.customers.length === 0 ? (
            <p className="p-4 text-sm text-text-muted">
              Invite your first customer above, or share your link.
            </p>
          ) : (
            <div className="overflow-x-auto">
              <table className="mt-2 w-full text-left text-sm">
                <thead className="text-xs text-text-muted">
                  <tr>
                    <th className="px-4 py-2 font-semibold">Business</th>
                    <th className="px-2 py-2 font-semibold">Stage</th>
                    <th className="px-2 py-2 font-semibold">People</th>
                    <th className="px-2 py-2 font-semibold">You earned</th>
                    <th className="px-4 py-2 font-semibold">Earning until</th>
                  </tr>
                </thead>
                <tbody>
                  {d.customers.map((c: PartnerCustomer) => (
                    <tr key={c.id} className="border-t border-border">
                      <td className="px-4 py-2">
                        <p className="font-semibold">{c.name}</p>
                        {c.email ? <p className="text-xs text-text-muted">{c.email}</p> : null}
                      </td>
                      <td className="px-2 py-2">
                        <span
                          className={`rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ${stageStyle[c.stage]}`}
                        >
                          {stageWord[c.stage]}
                        </span>
                      </td>
                      <td className="px-2 py-2">{c.seats ?? '—'}</td>
                      <td className="px-2 py-2">{c.earned > 0 ? rand(c.earned) : '—'}</td>
                      <td className="px-4 py-2 text-text-muted">
                        {c.earning_until
                          ? c.earning
                            ? new Date(c.earning_until).toLocaleDateString('en-ZA', {
                                day: 'numeric',
                                month: 'short',
                                year: 'numeric',
                              })
                            : 'Ended'
                          : 'From their first payment'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section
          className="rounded-lg border border-border bg-surface"
          aria-labelledby="statement-h"
        >
          <h2 id="statement-h" className="px-4 pt-4 font-semibold">
            Statement
          </h2>
          {d.ledger.length === 0 ? (
            <p className="p-4 text-sm text-text-muted">
              Nothing yet. You’re credited the moment a customer pays.
            </p>
          ) : (
            <ul className="mt-2 divide-y divide-border text-sm">
              {d.ledger.map((l) => (
                <li key={l.id} className="flex items-center gap-3 px-4 py-2">
                  <span className="w-24 shrink-0 text-text-muted">
                    {new Date(l.at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}
                  </span>
                  <span className="flex-1">
                    {l.kind === 'commission'
                      ? `${l.customer ?? 'A customer'} paid`
                      : l.kind === 'payout'
                        ? 'Paid to you'
                        : 'Adjustment'}
                    {l.note ? <span className="text-text-muted"> · {l.note}</span> : null}
                  </span>
                  <span
                    className={l.amount < 0 ? 'text-text-muted' : 'font-semibold text-emerald-800'}
                  >
                    {l.amount < 0 ? `− ${rand(-l.amount)}` : `+ ${rand(l.amount)}`}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </main>
    </div>
  );
}
