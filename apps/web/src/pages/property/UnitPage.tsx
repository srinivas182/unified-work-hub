import { useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useNavigate, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  BellRing,
  Building,
  ClipboardCheck,
  Pencil,
  Phone,
  Plus,
  Wrench,
} from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { rand } from '../../lib/costing';
import { useSubmit } from '../../lib/forms';
import { dayLabel } from '../../lib/leave';
import {
  percent,
  phoneWords,
  reminderWords,
  repairStatus,
  toMinor,
  useUnit,
  type Lease,
  type UnitDetail,
} from '../../lib/property';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { UnitForm } from './UnitForm';

/** One unit: its owner, the lease with its next reminder, inspections and repairs (Sprint 28A). */
export function UnitPage() {
  const { id = '' } = useParams();
  const unit = useUnit(id);
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const [leaseForm, setLeaseForm] = useState<'new' | Lease | null>(null);
  const u = unit.data;
  if (unit.isError)
    return (
      <EmptyState
        icon={Building}
        title="This unit isn’t here"
        message="It may have been removed, or it belongs to a company you can’t see."
      />
    );
  if (!u) return <p className="text-sm text-text-muted">Loading…</p>;
  const lease = u.leases.find((l) => l.status === 'active') ?? null;
  async function inspect(kind: 'ingoing' | 'outgoing') {
    if (!lease) return;
    const r = await sendJson<{ data: { id: string } }>(
      'POST',
      `property/leases/${lease.id}/inspections`,
      { kind },
    );
    navigate(`/inspections/${r.data.id}`);
  }
  async function endLease() {
    if (!lease) return;
    await sendJson('POST', `property/leases/${lease.id}/end`);
    await queryClient.invalidateQueries({ queryKey: ['property'] });
  }
  const ingoing = lease
    ? u.inspections.find((i) => i.lease_id === lease.id && i.kind === 'ingoing')
    : undefined;
  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <Link to="/properties" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Properties
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">{u.name}</h1>
          {u.address ? <p className="text-sm text-text-muted">{u.address}</p> : null}
        </div>
        {u.can_manage && !editing ? (
          <Button variant="secondary" onClick={() => setEditing(true)}>
            <Pencil aria-hidden className="h-4 w-4" /> Change
          </Button>
        ) : null}
      </header>
      <SummaryStrip subject="unit" id={id} />
      {editing ? (
        <UnitForm
          unit={u}
          companies={[u.company_id]}
          onClose={() => setEditing(false)}
          onSaved={() => setEditing(false)}
        />
      ) : (
        <section
          aria-label="Owner"
          className="grid gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm sm:grid-cols-3"
        >
          <div>
            <p className="text-xs font-semibold text-text-muted">Owner</p>
            <p className="font-medium">{u.owner_name ?? 'Not added'}</p>
            {u.owner_phone ? (
              <a
                href={`tel:${u.owner_phone}`}
                className="inline-flex items-center gap-1 text-sm text-brand"
              >
                <Phone aria-hidden className="h-3 w-3" /> {phoneWords(u.owner_phone)}
              </a>
            ) : null}
          </div>
          <div>
            <p className="text-xs font-semibold text-text-muted">You may approve repairs up to</p>
            <p className="font-medium">{rand(u.approval_limit_minor)}</p>
            <p className="text-xs text-text-muted">Above this, the owner approves with one tap.</p>
          </div>
          <div>
            <p className="text-xs font-semibold text-text-muted">Owner’s email</p>
            <p className="text-sm">{u.owner_email ?? '—'}</p>
          </div>
        </section>
      )}

      <section
        aria-label="Lease"
        className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      >
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="flex-1 font-semibold">Lease</h2>
          {u.can_manage && lease && !leaseForm ? (
            <>
              <Button variant="ghost" onClick={() => setLeaseForm(lease)}>
                Change
              </Button>
              <Button variant="ghost" onClick={() => void endLease()}>
                End the lease
              </Button>
            </>
          ) : null}
        </div>
        {leaseForm ? (
          <LeaseForm
            unit={u}
            lease={leaseForm === 'new' ? null : leaseForm}
            onDone={() => setLeaseForm(null)}
          />
        ) : lease ? (
          <>
            <div className="grid gap-3 sm:grid-cols-4">
              <Fact
                label="Tenant"
                value={lease.tenant_name}
                sub={phoneWords(lease.tenant_phone) || undefined}
              />
              <Fact
                label="Rent"
                value={`${rand(lease.rent_now_minor)} a month`}
                sub={
                  lease.escalation_bp ? `Goes up ${percent(lease.escalation_bp)} a year` : undefined
                }
              />
              <Fact label="Deposit" value={rand(lease.deposit_minor)} />
              <Fact
                label="Ends"
                value={dayLabel(lease.ends_on)}
                sub={lease.days_left >= 0 ? `${lease.days_left} days to go` : 'Ended'}
              />
            </div>
            {lease.next_reminder ? (
              <p className="inline-flex items-center gap-2 rounded-lg bg-background px-3 py-2 text-sm">
                <BellRing aria-hidden className="h-4 w-4 text-brand" />
                {reminderWords[lease.next_reminder.kind]} on {dayLabel(lease.next_reminder.on)}. You
                and the other managers get it by email and on your phone.
              </p>
            ) : null}
          </>
        ) : (
          <div className="flex flex-wrap items-center gap-3">
            <p className="flex-1 text-sm text-text-muted">This unit is vacant.</p>
            {u.can_manage ? (
              <Button onClick={() => setLeaseForm('new')}>
                <Plus aria-hidden className="h-4 w-4" /> Add the lease
              </Button>
            ) : null}
          </div>
        )}
      </section>

      <section
        aria-label="Inspections"
        className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      >
        <div className="flex flex-wrap items-center gap-2">
          <ClipboardCheck aria-hidden className="h-5 w-5 text-brand" />
          <h2 className="flex-1 font-semibold">Inspections</h2>
          {u.can_inspect && lease ? (
            <>
              <Button
                variant={ingoing ? 'secondary' : 'primary'}
                onClick={() => void inspect('ingoing')}
              >
                Ingoing inspection
              </Button>
              <Button
                variant={ingoing ? 'primary' : 'secondary'}
                onClick={() => void inspect('outgoing')}
              >
                Outgoing inspection
              </Button>
            </>
          ) : null}
        </div>
        {u.inspections.length ? (
          <ul className="flex flex-col divide-y divide-border">
            {u.inspections.map((i) => (
              <li key={i.id}>
                <Link
                  to={`/inspections/${i.id}`}
                  className="flex flex-wrap items-center gap-3 py-2 text-sm"
                >
                  <span className="w-24 font-semibold capitalize">{i.kind}</span>
                  <span className="flex-1 text-text-muted">
                    {i.created_at ? dayLabel(i.created_at.slice(0, 10)) : ''}
                  </span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${i.status === 'signed' ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900'}`}
                  >
                    {i.status === 'signed'
                      ? 'Signed by both'
                      : i.status === 'agent_signed'
                        ? 'Waiting for the tenant'
                        : 'Not finished'}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-text-muted">
            {lease
              ? 'Do the ingoing inspection with the tenant on your phone: room by room, with photos. You both sign it there.'
              : 'Add the lease first.'}
          </p>
        )}
      </section>

      <section
        aria-label="Repairs"
        className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      >
        <div className="flex items-center gap-2">
          <Wrench aria-hidden className="h-5 w-5 text-brand" />
          <h2 className="font-semibold">Repairs</h2>
        </div>
        {u.repairs.length ? (
          <ul className="flex flex-col divide-y divide-border">
            {u.repairs.map((r) => (
              <li key={r.id}>
                <Link
                  to={`/jobs/${r.job_id}`}
                  className="flex flex-wrap items-center gap-3 py-2 text-sm"
                >
                  <span className="w-20 font-mono text-xs text-text-muted">{r.reference}</span>
                  <span className="flex-1 font-medium">{r.title}</span>
                  {r.quote_minor ? <span>{rand(r.quote_minor)}</span> : null}
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${repairStatus[r.status].tone}`}
                  >
                    {repairStatus[r.status].label}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-text-muted">
            When a tenant reports something on WhatsApp it becomes a work order; send it to a
            contractor from the work order.
          </p>
        )}
      </section>
    </div>
  );
}

function Fact({ label, value, sub }: { label: string; value: string; sub?: string | undefined }) {
  return (
    <div>
      <p className="text-xs font-semibold text-text-muted">{label}</p>
      <p className="font-medium">{value}</p>
      {sub ? <p className="text-xs text-text-muted">{sub}</p> : null}
    </div>
  );
}

function LeaseForm({
  unit,
  lease,
  onDone,
}: {
  unit: UnitDetail;
  lease: Lease | null;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const { busy, fieldErrors, message, run } = useSubmit();
  const [f, setF] = useState({
    tenant_name: lease?.tenant_name ?? '',
    tenant_phone: lease?.tenant_phone ?? '',
    tenant_email: lease?.tenant_email ?? '',
    starts_on: lease?.starts_on ?? '',
    ends_on: lease?.ends_on ?? '',
    rent: lease ? String(lease.rent_minor / 100) : '',
    deposit: lease ? String(lease.deposit_minor / 100) : '',
    escalation: lease ? String(lease.escalation_bp / 100) : '8',
  });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF((x) => ({ ...x, [k]: e.target.value }));
  async function save() {
    const body = {
      tenant_name: f.tenant_name,
      tenant_phone: f.tenant_phone || null,
      tenant_email: f.tenant_email || null,
      starts_on: f.starts_on,
      ends_on: f.ends_on,
      rent_minor: toMinor(f.rent),
      deposit_minor: toMinor(f.deposit),
      escalation_bp: Math.round(Number(f.escalation || 0) * 100),
    };
    const ok = await run(() =>
      lease
        ? sendJson('PATCH', `property/units/${unit.id}/leases/${lease.id}`, body)
        : sendJson('POST', `property/units/${unit.id}/leases`, body),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['property'] });
      onDone();
    }
  }
  return (
    <form
      aria-label={lease ? 'Change the lease' : 'Add the lease'}
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
      className="flex flex-col gap-3"
    >
      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="Tenant"
          value={f.tenant_name}
          onChange={set('tenant_name')}
          error={fieldErrors.tenant_name}
          required
        />
        <Field
          label="Tenant’s cell"
          value={f.tenant_phone}
          onChange={set('tenant_phone')}
          inputMode="tel"
          error={fieldErrors.phone}
          hint="Repairs they report on WhatsApp find this unit."
        />
        <Field
          label="Tenant’s email"
          type="email"
          value={f.tenant_email}
          onChange={set('tenant_email')}
          error={fieldErrors.tenant_email}
        />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Starts"
          type="date"
          value={f.starts_on}
          onChange={set('starts_on')}
          required
        />
        <Field
          label="Ends"
          type="date"
          value={f.ends_on}
          onChange={set('ends_on')}
          error={fieldErrors.ends_on}
          required
        />
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="Rent a month (R)"
          value={f.rent}
          onChange={set('rent')}
          inputMode="decimal"
          error={fieldErrors.rent_minor}
          required
        />
        <Field
          label="Deposit (R)"
          value={f.deposit}
          onChange={set('deposit')}
          inputMode="decimal"
        />
        <Field
          label="Yearly increase (%)"
          value={f.escalation}
          onChange={set('escalation')}
          inputMode="decimal"
        />
      </div>
      <FormMessage message={message} />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>
          {lease ? 'Save the lease' : 'Add the lease'}
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
