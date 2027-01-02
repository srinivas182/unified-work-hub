import { useState, type FormEvent } from 'react';
import type { ModuleInsights } from '../lib/insights';
import { ModuleKpis } from '../components/ModuleKpis';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState, Field, StatusBadge } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq, money, type Customer, type Package } from './client';
import { useHqCan } from './hooks';
import { CustomerBillingCard } from './CustomerBillingCard';
import { CustomerCellCard } from './CustomerCellCard';
import { CustomerStageCard } from './CustomerStageCard';
import { CheckInsCard } from './CheckInsCard';
import { LoadError, Loading } from '../components/PageState';

const selectClass = 'min-h-11 rounded-md border border-border bg-surface px-3 font-normal';
const statusLabel: Record<Customer['status'], string> = {
  trial: 'Trial',
  active: 'Active',
  suspended: 'Paused',
  quarantined: 'Quarantined',
};

function seats(c: Customer): string {
  return c.subscription
    ? `${c.paid_seats_used} of ${c.subscription.seats} seats`
    : `${c.paid_seats_used} people`;
}

/** Every workspace, newest first. */
export function CustomersPage() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const customers = useQuery({
    queryKey: ['hq-customers', q, status],
    queryFn: () =>
      hq<{ data: Customer[]; meta: { total: number } }>(
        'GET',
        `customers?${new URLSearchParams({ ...(q ? { q } : {}), ...(status ? { status } : {}) }).toString()}`,
      ),
  });

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Customers</h1>
      <ModuleKpis
        module="hq-customers"
        load={async () => (await hq<{ data: ModuleInsights }>('GET', 'insights/customers')).data}
      />
      <div className="flex flex-wrap gap-3">
        <input
          type="search"
          aria-label="Search customers"
          placeholder="Name, slug or web address"
          className={`${selectClass} flex-1`}
          value={q}
          onChange={(e) => setQ(e.currentTarget.value)}
        />
        <select
          aria-label="Status"
          className={selectClass}
          value={status}
          onChange={(e) => setStatus(e.currentTarget.value)}
        >
          <option value="">Any status</option>
          {Object.entries(statusLabel).map(([value, label]) => (
            <option key={value} value={value}>
              {label}
            </option>
          ))}
        </select>
      </div>
      <Card
        title={`${customers.data?.meta.total ?? 0} ${customers.data?.meta.total === 1 ? 'customer' : 'customers'}`}
      >
        {customers.data && customers.data.data.length === 0 ? (
          <EmptyState title="No customers found" message="Try another search." />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {(customers.data?.data ?? []).map((c) => (
              <li
                key={c.id}
                className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
              >
                <span>
                  <Link to={`/customers/${c.id}`} className="font-semibold underline">
                    {c.name ?? c.slug}
                  </Link>
                  <span className="block text-xs text-text-muted">
                    {c.host} · {c.companies} {c.companies === 1 ? 'company' : 'companies'} ·{' '}
                    {seats(c)} · {c.guests} guests · cell {c.cell}
                  </span>
                </span>
                <span className="flex items-center gap-3">
                  {c.subscription ? (
                    <span className="text-xs">
                      {c.subscription.package} ·{' '}
                      {money(c.subscription.monthly_minor, c.subscription.currency)}/month
                    </span>
                  ) : (
                    <span className="text-xs text-text-muted">No package</span>
                  )}
                  {c.subscription && c.subscription.over_by > 0 ? (
                    <StatusBadge status="at_risk" label={`Over by ${c.subscription.over_by}`} />
                  ) : null}
                  <span className="text-xs font-semibold">{statusLabel[c.status]}</span>
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}

/** One customer: subscription, feature switches, pause and restore. */
export function CustomerPage() {
  const { groupId = '' } = useParams();
  const queryClient = useQueryClient();
  const canPause = useHqCan('customers.pause');
  const canBill = useHqCan('subscriptions.manage');
  const canFeatures = useHqCan('features.manage');
  const action = useSubmit();
  const subscriptionForm = useSubmit();

  const customer = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['hq-customer', groupId],
    queryFn: () => hq<{ data: Customer }>('GET', `customers/${groupId}`),
  });
  const packages = useQuery({
    queryKey: ['hq-packages'],
    queryFn: () => hq<{ data: Package[] }>('GET', 'packages'),
    enabled: canBill,
  });
  const c = customer.data?.data;
  const set = (data: Customer) => queryClient.setQueryData(['hq-customer', groupId], { data });

  if (!c)
    return customer.error ? (
      <LoadError
        error={customer.error}
        onRetry={() => customer.refetch()}
        notFound="Customer not found."
      />
    ) : (
      <Loading />
    );
  const onSale = (packages.data?.data ?? []).filter(
    (p) => p.status === 'published' || p.id === c.subscription?.package_id,
  );

  async function onSubscribe(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const status = field(data, 'status');
    const result = await subscriptionForm.run(() =>
      hq<{ data: Customer }>('PUT', `customers/${groupId}/subscription`, {
        package_id: field(data, 'package_id'),
        seats: Number(field(data, 'seats')),
        status,
        trial_ends_on: status === 'trial' ? field(data, 'trial_ends_on') || null : null,
      }),
    );
    if (result) set(result.data);
  }

  async function pause() {
    const reason = window.prompt(
      `Why pause ${c?.name ?? 'this workspace'}? Its people won’t be able to sign in.`,
    );
    if (!reason) return;
    const result = await action.run(() =>
      hq<{ data: Customer }>('POST', `customers/${groupId}/pause`, { reason }),
    );
    if (result) set(result.data);
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <div>
        <Link to="/customers" className="text-sm underline">
          Customers
        </Link>
        <h1 className="text-2xl font-bold">{c.name ?? c.slug}</h1>
        <p className="text-sm text-text-muted">
          {c.host} · cell {c.cell} ({c.region}) · {statusLabel[c.status]}
        </p>
      </div>
      <FormMessage message={action.message} />

      <Card title="Usage">
        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
          <div>
            <dt className="text-text-muted">Companies</dt>
            <dd className="text-lg font-semibold">{c.companies}</dd>
          </div>
          <div>
            <dt className="text-text-muted">Paid seats used</dt>
            <dd className="text-lg font-semibold">{c.paid_seats_used}</dd>
          </div>
          <div>
            <dt className="text-text-muted">Guests (free)</dt>
            <dd className="text-lg font-semibold">{c.guests}</dd>
          </div>
          <div>
            <dt className="text-text-muted">Last report</dt>
            <dd>
              {c.usage_reported_at ? new Date(c.usage_reported_at).toLocaleString('en-ZA') : '–'}
            </dd>
          </div>
        </dl>
      </Card>

      <CustomerStageCard groupId={c.id} stage={c.stage ?? 'live'} />
      <CheckInsCard groupId={c.id} />
      <CustomerCellCard groupId={c.id} cell={c.cell} />

      <CustomerBillingCard groupId={c.id} />

      <Card title="Package and seats">
        {c.subscription ? (
          <p className="mb-3 text-sm">
            {c.subscription.package} (version {c.subscription.version}) · {c.subscription.seats}{' '}
            seats ·{' '}
            <strong>{money(c.subscription.monthly_minor, c.subscription.currency)} a month</strong>
            {c.subscription.over_by > 0 ? (
              <span className="text-danger">
                {' '}
                · using {c.subscription.over_by} more seats than paid for
              </span>
            ) : null}
          </p>
        ) : (
          <p className="mb-3 text-sm text-text-muted">No package yet.</p>
        )}
        {canBill ? (
          <form className="grid gap-3 sm:grid-cols-2" onSubmit={onSubscribe} noValidate>
            <div className="sm:col-span-2">
              <FormMessage message={subscriptionForm.message} />
            </div>
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Package
              <select
                name="package_id"
                className={selectClass}
                defaultValue={c.subscription?.package_id ?? onSale[0]?.id}
              >
                {onSale.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.name} v{p.version} · {money(p.price_per_seat_minor, p.currency)}/seat
                  </option>
                ))}
              </select>
              {subscriptionForm.fieldErrors.package_id ? (
                <span role="alert" className="text-xs text-danger">
                  {subscriptionForm.fieldErrors.package_id}
                </span>
              ) : null}
            </label>
            <Field
              name="seats"
              type="number"
              label="Paid seats"
              min={1}
              defaultValue={String(c.subscription?.seats ?? Math.max(1, c.paid_seats_used))}
              error={subscriptionForm.fieldErrors.seats}
            />
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Status
              <select
                name="status"
                className={selectClass}
                defaultValue={c.subscription?.status ?? 'trial'}
              >
                <option value="trial">Trial</option>
                <option value="active">Active</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </label>
            <Field
              name="trial_ends_on"
              type="date"
              label="Trial ends (for trials)"
              defaultValue={c.subscription?.trial_ends_on ?? ''}
              error={subscriptionForm.fieldErrors.trial_ends_on}
            />
            <Button type="submit" loading={subscriptionForm.busy} className="self-start">
              Save
            </Button>
          </form>
        ) : null}
      </Card>

      <Card title="Features">
        <ul className="flex flex-col divide-y divide-border">
          {(c.features ?? []).map((f) => (
            <li
              key={f.key}
              className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm"
            >
              <span>
                {f.description}
                <span className="block text-xs text-text-muted">
                  {f.enabled ? 'On' : 'Off'} ·{' '}
                  {f.source === 'override'
                    ? 'set for this customer'
                    : f.source === 'package'
                      ? 'from their package'
                      : 'default'}
                </span>
              </span>
              {canFeatures ? (
                <select
                  aria-label={`Feature ${f.key}`}
                  className={selectClass}
                  value={f.source === 'override' ? String(f.enabled) : 'package'}
                  onChange={(e) => {
                    const value = e.currentTarget.value;
                    void action
                      .run(() =>
                        hq<{ data: Customer }>('PUT', `customers/${groupId}/features/${f.key}`, {
                          enabled: value === 'package' ? null : value === 'true',
                        }),
                      )
                      .then((r) => r && set(r.data));
                  }}
                >
                  <option value="package">As their package says</option>
                  <option value="true">Always on</option>
                  <option value="false">Always off</option>
                </select>
              ) : null}
            </li>
          ))}
        </ul>
      </Card>

      <CustomerRewards groupId={groupId} canGive={canBill} />

      {canPause ? (
        <Card title="Access">
          {c.status === 'suspended' ? (
            <Button
              type="button"
              loading={action.busy}
              onClick={() =>
                void action
                  .run(() => hq<{ data: Customer }>('POST', `customers/${groupId}/resume`))
                  .then((r) => r && set(r.data))
              }
            >
              Restore access
            </Button>
          ) : (
            <Button
              type="button"
              variant="ghost"
              loading={action.busy}
              onClick={() => void pause()}
            >
              Pause this workspace
            </Button>
          )}
          <p className="mt-2 text-xs text-text-muted">
            Paused workspaces show their branded sign-in page with a message. Nothing is deleted.
          </p>
        </Card>
      ) : null}
    </div>
  );
}

interface RewardsStatement {
  balance: number;
  idea: number;
  bug: number;
  lines: { kind: string; amount: number; note: string | null; date: string }[];
}

/** Rewards (Sprint 30D): earned for accepted ideas and confirmed bugs, or given by us as thanks. */
function CustomerRewards({ groupId, canGive }: { groupId: string; canGive: boolean }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const rewards = useQuery({
    queryKey: ['hq-rewards', groupId],
    queryFn: () => hq<{ data: RewardsStatement }>('GET', `customers/${groupId}/rewards`),
  });
  const r = rewards.data?.data;

  async function give(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const target = event.currentTarget;
    const done = await form.run(() =>
      hq<{ data: RewardsStatement }>('POST', `customers/${groupId}/rewards`, {
        amount: Math.round(Number(field(data, 'amount')) * 100),
        note: field(data, 'note'),
      }),
    );
    if (done) {
      queryClient.setQueryData(['hq-rewards', groupId], done);
      target.reset();
    }
  }

  return (
    <Card
      title={r ? `Rewards · ${money(r.balance, 'ZAR')} to come off the next invoice` : 'Rewards'}
    >
      <ul className="flex flex-col divide-y divide-border text-sm">
        {(r?.lines ?? []).map((l, i) => (
          <li key={`${l.date}-${i}`} className="flex items-center gap-3 py-2">
            <span className="w-24 shrink-0 text-text-muted">{l.date}</span>
            <span className="min-w-0 flex-1 truncate">{l.note ?? l.kind}</span>
            <span className={l.amount > 0 ? 'font-semibold text-success' : 'text-text-muted'}>
              {l.amount > 0 ? '+' : '−'}
              {money(Math.abs(l.amount), 'ZAR')}
            </span>
          </li>
        ))}
        {r && r.lines.length === 0 ? (
          <li className="py-2 text-text-muted">
            None yet. Accepting an idea gives {money(r.idea, 'ZAR')}; confirming a bug gives{' '}
            {money(r.bug, 'ZAR')}.
          </li>
        ) : null}
      </ul>
      {canGive ? (
        <form onSubmit={(e) => void give(e)} className="mt-3 flex flex-wrap items-end gap-2">
          <Field
            label="Thank-you credit (rand)"
            error={form.fieldErrors.amount}
            name="amount"
            type="number"
            min="1"
            step="1"
            required
          />
          <Field
            label="Why"
            error={form.fieldErrors.note}
            name="note"
            required
            minLength={3}
            maxLength={200}
            placeholder="For example: found a security bug"
          />
          <Button type="submit" loading={form.busy}>
            Give credit
          </Button>
          <FormMessage message={form.message} />
        </form>
      ) : null}
    </Card>
  );
}
