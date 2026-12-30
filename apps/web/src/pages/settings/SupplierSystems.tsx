import { useCallback, useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ChevronDown, Pause, Play, PlugZap, RotateCw, Trash2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import {
  ago,
  connectionWords,
  eventWords,
  host,
  useConnections,
  type Connection,
  type Delivery,
} from '../../lib/connections';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { companiesWhere } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import { SupplierPicker } from '../purchases/SupplierPicker';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/**
 * Supplier systems on Settings → Integrations (Sprint 24D): suppliers whose
 * own systems get your orders and send answers and invoices back. You approve
 * each one; the supplier collects their key in their portal.
 */
export function SupplierSystems({ companyId }: { companyId: string | null }) {
  const me = useMe();
  const can =
    Boolean(companyId) &&
    companiesWhere(me.data, 'purchasing.supplier.manage').includes(companyId ?? '');
  const list = useConnections(companyId, can);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [adding, setAdding] = useState(false);
  const [open, setOpen] = useState<string | null>(null);
  if (!can || !companyId) return null;
  const rows = list.data ?? [];
  const refresh = () =>
    void queryClient.invalidateQueries({ queryKey: ['supplier-connections', companyId] });

  async function change(c: Connection, status: 'active' | 'paused' | 'revoked') {
    if (
      status === 'revoked' &&
      !(await confirmAction(
        `Remove ${c.supplier.name}’s connection? Their key stops working at once.`,
      ))
    )
      return;
    if (await act.run(() => sendJson('PUT', `purchasing/connections/${c.id}/status`, { status })))
      refresh();
  }
  async function approve(c: Connection) {
    if (await act.run(() => sendJson('POST', `purchasing/connections/${c.id}/approve`))) refresh();
  }

  return (
    <section
      id="supplier-systems"
      aria-labelledby="supplier-systems-title"
      className="flex scroll-mt-6 flex-col gap-3"
    >
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 id="supplier-systems-title" className="flex items-center gap-2 text-lg font-semibold">
            <PlugZap aria-hidden className="h-5 w-5 text-brand" /> Supplier systems
          </h2>
          <p className="text-sm text-text-muted">
            Suppliers whose own systems get your orders and send answers and invoices back. Nothing
            connects until you approve. Updates to them are signed.
          </p>
        </div>
        <Button type="button" variant="secondary" onClick={() => setAdding((a) => !a)}>
          Connect a supplier
        </Button>
      </div>
      {adding ? (
        <AddConnection companyId={companyId} onDone={() => (setAdding(false), refresh())} />
      ) : null}
      <FormMessage message={act.message} />
      {rows.length === 0 && !list.isLoading ? (
        <p className="rounded-lg border border-dashed border-border p-4 text-sm text-text-muted">
          No supplier systems yet. Suppliers can ask from their portal (“Connect your system”), or
          you can connect one here.
        </p>
      ) : null}
      <ul className="flex flex-col gap-2">
        {rows.map((c) => (
          <li key={c.id} className="rounded-xl border border-border bg-surface shadow-sm">
            <div className="flex flex-wrap items-center gap-3 p-4">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{c.supplier.name}</p>
                <p className="text-xs text-text-muted">
                  {c.status === 'requested'
                    ? `Asked ${ago(c.created_at)}${c.requested_by ? ` by ${c.requested_by}` : ''} · updates go to ${host(c.webhook_url)}`
                    : `Key ${c.key_prefix}… · ${c.last_used_at ? `last used ${ago(c.last_used_at)}` : 'not used yet'} · updates to ${host(c.webhook_url)}`}
                </p>
                {c.paused_reason ? (
                  <p className="mt-1 text-xs text-amber-800">{c.paused_reason}</p>
                ) : null}
                {c.status === 'active' && c.failures > 0 ? (
                  <p className="mt-1 text-xs text-amber-800">
                    {c.failures} updates in a row didn’t reach their system. We keep trying.
                  </p>
                ) : null}
              </div>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ${connectionWords[c.status].tone}`}
              >
                {connectionWords[c.status].label}
              </span>
              {c.status === 'requested' ? (
                <Button type="button" onClick={() => void approve(c)} loading={act.busy}>
                  Approve
                </Button>
              ) : null}
              {c.status === 'active' ? (
                <Button
                  type="button"
                  variant="ghost"
                  onClick={() => void change(c, 'paused')}
                  aria-label={`Pause ${c.supplier.name}`}
                >
                  <Pause aria-hidden className="h-4 w-4" /> Pause
                </Button>
              ) : null}
              {c.status === 'paused' ? (
                <Button
                  type="button"
                  variant="ghost"
                  onClick={() => void change(c, 'active')}
                  aria-label={`Turn ${c.supplier.name} back on`}
                >
                  <Play aria-hidden className="h-4 w-4" /> Turn on
                </Button>
              ) : null}
              <Button
                type="button"
                variant="ghost"
                onClick={() => void change(c, 'revoked')}
                aria-label={`${c.status === 'requested' ? 'Turn down' : 'Remove'} ${c.supplier.name}`}
              >
                <Trash2 aria-hidden className="h-4 w-4" />{' '}
                {c.status === 'requested' ? 'Turn down' : 'Remove'}
              </Button>
              {c.status !== 'requested' ? (
                <button
                  type="button"
                  aria-expanded={open === c.id}
                  onClick={() => setOpen(open === c.id ? null : c.id)}
                  className="inline-flex min-h-11 items-center gap-1 text-sm text-text-muted"
                >
                  Updates{' '}
                  <ChevronDown
                    aria-hidden
                    className={`h-4 w-4 transition ${open === c.id ? 'rotate-180' : ''}`}
                  />
                </button>
              ) : null}
            </div>
            {open === c.id ? <Deliveries connection={c} /> : null}
          </li>
        ))}
      </ul>
    </section>
  );
}

function Deliveries({ connection }: { connection: Connection }) {
  const [rows, setRows] = useState<Delivery[] | null>(null);
  const act = useSubmit();
  const load = useCallback(() => {
    void getJson<{ data: Delivery[] }>(`purchasing/connections/${connection.id}/deliveries`).then(
      (r) => setRows(r.data),
    );
  }, [connection.id]);
  useEffect(() => load(), [load]);
  if (rows === null) {
    return <p className="border-t border-border px-4 py-3 text-sm text-text-muted">Loading…</p>;
  }
  return (
    <div className="border-t border-border px-4 py-3">
      {rows.length === 0 ? <p className="text-sm text-text-muted">No updates sent yet.</p> : null}
      <ul className="flex flex-col divide-y divide-border/60 text-sm">
        {rows.map((d) => (
          <li key={d.id} className="flex flex-wrap items-center gap-3 py-2">
            <span
              className={`h-2 w-2 rounded-full ${d.status === 'delivered' ? 'bg-emerald-500' : d.status === 'failed' ? 'bg-red-500' : 'bg-amber-500'}`}
              aria-hidden
            />
            <span className="flex-1">
              {eventWords[d.event] ?? d.event}{' '}
              <span className="text-text-muted">· {ago(d.created_at)}</span>
            </span>
            <span className="text-text-muted">
              {d.status === 'delivered'
                ? 'Delivered'
                : d.status === 'failed'
                  ? `Gave up after ${d.attempts} tries`
                  : d.last_error
                    ? `${d.last_error} Trying again`
                    : 'Sending'}
            </span>
            {d.status !== 'delivered' ? (
              <button
                type="button"
                onClick={() =>
                  void act
                    .run(() => sendJson('POST', `purchasing/webhook-deliveries/${d.id}/resend`))
                    .then(load)
                }
                className="inline-flex items-center gap-1 text-brand underline"
              >
                <RotateCw aria-hidden className="h-3.5 w-3.5" /> Send again
              </button>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

function AddConnection({ companyId, onDone }: { companyId: string; onDone: () => void }) {
  const save = useSubmit();
  const [name, setName] = useState('');
  const [supplierId, setSupplierId] = useState<string | null>(null);
  const [url, setUrl] = useState('');
  const [email, setEmail] = useState('');
  async function submit() {
    if (
      await save.run(() =>
        sendJson('POST', 'purchasing/connections', {
          company_id: companyId,
          supplier_id: supplierId,
          webhook_url: url || null,
          contact_email: email || null,
        }),
      )
    )
      onDone();
  }
  const input = 'min-h-11 rounded-md border border-border bg-background px-3';
  return (
    <div className="grid gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm sm:grid-cols-3">
      <SupplierPicker
        label="Supplier"
        name={name}
        supplierId={supplierId}
        onChange={(n, s) => (setName(n), setSupplierId(s?.id ?? null))}
      />
      <label className="flex flex-col gap-1 text-sm font-medium">
        Where to send updates (optional)
        <input
          value={url}
          onChange={(e) => setUrl(e.target.value)}
          placeholder="https://erp.supplier.co.za/uwh"
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Their technical contact (optional)
        <input
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          placeholder="it@supplier.co.za"
          className={input}
        />
      </label>
      <p className="text-xs text-text-muted sm:col-span-3">
        They get an email with a link to their portal, where they see their key once. You never see
        it.
      </p>
      <div className="flex gap-2 sm:col-span-3">
        <Button
          type="button"
          onClick={() => void submit()}
          loading={save.busy}
          disabled={!supplierId}
        >
          Connect and email them
        </Button>
        <Button type="button" variant="ghost" onClick={onDone}>
          Cancel
        </Button>
      </div>
      <div className="sm:col-span-3">
        <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      </div>
    </div>
  );
}

/** A line at the top of Integrations when suppliers are waiting for approval. */
export function SupplierRequestsBanner({ companyId }: { companyId: string | null }) {
  const me = useMe();
  const can =
    Boolean(companyId) &&
    companiesWhere(me.data, 'purchasing.supplier.manage').includes(companyId ?? '');
  const waiting = (useConnections(companyId, can).data ?? []).filter(
    (c) => c.status === 'requested',
  );
  if (!can || waiting.length === 0) return null;
  return (
    <a
      href="#supplier-systems"
      className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950"
    >
      <PlugZap aria-hidden className="h-4 w-4" />
      <span className="flex-1">
        {waiting.length === 1
          ? `${waiting[0]!.supplier.name} wants`
          : `${waiting.length} suppliers want`}{' '}
        to connect their system. Nothing happens until you approve.
      </span>
      <span className="font-semibold underline">Review</span>
    </a>
  );
}
