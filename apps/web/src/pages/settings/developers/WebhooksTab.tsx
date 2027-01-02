import { Fragment, useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ChevronDown, Plus, RefreshCw, Send, Webhook as WebhookIcon } from 'lucide-react';
import { Button, EmptyState, Field } from '../../../components/ui';
import {
  ago,
  agoMid,
  useDeliveries,
  webhookHealth,
  type Delivery,
  type DevelopersData,
  type Webhook,
} from '../../../lib/developers';
import { sendJson } from '../../../lib/quotes';
import { Dialog } from '../../../components/ui/Dialog';
import { CodeBlock, ShownOnce } from './ShownOnce';

const tone = {
  ok: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  warn: 'bg-amber-50 text-amber-900 ring-amber-300',
  bad: 'bg-red-50 text-red-800 ring-red-300',
  muted: 'bg-surface-muted text-text-muted ring-border',
};

/** Webhooks: where events go, whether they arrive, a test send and a log to resend from. */
export function WebhooksTab({ companyId, data }: { companyId: string; data: DevelopersData }) {
  const qc = useQueryClient();
  const [adding, setAdding] = useState(false);
  const [secret, setSecret] = useState<{ url: string; secret: string } | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const [removing, setRemoving] = useState<Webhook | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const refresh = () => qc.invalidateQueries({ queryKey: ['developers'] });

  async function act(w: Webhook, what: 'test' | 'secret' | 'toggle') {
    setNote(null);
    if (what === 'test') {
      const r = await sendJson<{ data: Delivery }>('POST', `developers/webhooks/${w.id}/test`);
      setNote(
        r.data.status === 'delivered'
          ? `Test sent to ${w.url}: their system answered ${r.data.last_code}.`
          : `Test didn’t arrive: ${r.data.last_error}`,
      );
    } else if (what === 'secret') {
      const r = await sendJson<{ data: Webhook }>('POST', `developers/webhooks/${w.id}/secret`);
      if (r.data.secret) setSecret({ url: w.url, secret: r.data.secret });
    } else {
      await sendJson('PATCH', `developers/webhooks/${w.id}`, { active: !w.active });
    }
    await refresh();
  }

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <p className="flex-1 text-sm text-text-muted">
          We send a signed message to your address when something happens. If it doesn’t arrive we
          try again for about a day; after 20 failures in a row we pause it and show you why.
        </p>
        <Button onClick={() => setAdding(true)}>
          <Plus aria-hidden className="h-4 w-4" />
          Add webhook
        </Button>
      </div>

      {secret ? (
        <div className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-4">
          <h2 className="font-semibold">Signing secret for {secret.url}</h2>
          <ShownOnce
            label="signing secret"
            value={secret.secret}
            hint="Use it to check each message really came from us (see the API guide). After a new secret, the old one still works for 24 hours."
          />
          <div>
            <Button variant="ghost" onClick={() => setSecret(null)}>
              Done
            </Button>
          </div>
        </div>
      ) : null}
      {note ? (
        <p role="status" className="rounded-md bg-surface-muted p-3 text-sm">
          {note}
        </p>
      ) : null}

      {data.webhooks.length === 0 ? (
        <EmptyState
          icon={WebhookIcon}
          title="No webhooks yet"
          message="Add your system’s address to hear about new jobs, status changes, invoices and payments the moment they happen."
        />
      ) : (
        <ul className="flex flex-col gap-3">
          {data.webhooks.map((w) => {
            const h = webhookHealth(w);
            return (
              <li key={w.id} className="rounded-lg border border-border bg-surface">
                <div className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start">
                  <div className="flex flex-1 flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <code className="break-all text-sm font-semibold">{w.url}</code>
                      <span
                        className={`rounded-full px-2 text-xs font-semibold ring-1 ${tone[h.tone]}`}
                      >
                        {h.label}
                      </span>
                    </div>
                    {w.description ? <p className="text-sm">{w.description}</p> : null}
                    <p className="text-xs text-text-muted">
                      {w.events.join(' · ')} · Last event{' '}
                      {agoMid(w.last_delivery?.created_at ?? null)}
                    </p>
                    {w.paused_reason ? (
                      <p className="text-sm text-red-800">{w.paused_reason}</p>
                    ) : null}
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" onClick={() => void act(w, 'test')}>
                      <Send aria-hidden className="h-4 w-4" />
                      Send test
                    </Button>
                    <Button variant="secondary" onClick={() => void act(w, 'toggle')}>
                      {w.active ? 'Pause' : 'Turn on'}
                    </Button>
                    <Button variant="ghost" onClick={() => void act(w, 'secret')}>
                      New secret
                    </Button>
                    <Button variant="ghost" onClick={() => setRemoving(w)}>
                      Remove
                    </Button>
                  </div>
                </div>
                <button
                  type="button"
                  aria-expanded={open === w.id}
                  onClick={() => setOpen(open === w.id ? null : w.id)}
                  className="flex min-h-11 w-full items-center gap-2 border-t border-border px-4 text-sm font-semibold text-text-muted hover:text-text"
                >
                  <ChevronDown
                    aria-hidden
                    className={`h-4 w-4 transition ${open === w.id ? 'rotate-180' : ''}`}
                  />
                  Delivery log (last 30 days)
                </button>
                {open === w.id ? (
                  <DeliveryLog webhookId={w.id} onResent={() => void refresh()} />
                ) : null}
              </li>
            );
          })}
        </ul>
      )}

      {adding ? (
        <WebhookDialog
          companyId={companyId}
          data={data}
          onClose={() => setAdding(false)}
          onAdded={(w) => {
            setAdding(false);
            if (w.secret) setSecret({ url: w.url, secret: w.secret });
            void refresh();
          }}
        />
      ) : null}

      {removing ? (
        <Dialog
          title="Remove this webhook?"
          subtitle={removing.url}
          onClose={() => setRemoving(null)}
        >
          <p className="text-sm">We stop sending to this address and delete its delivery log.</p>
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => setRemoving(null)}>
              Keep it
            </Button>
            <Button
              variant="danger"
              onClick={() =>
                void sendJson('DELETE', `developers/webhooks/${removing.id}`).then(() => {
                  setRemoving(null);
                  void refresh();
                })
              }
            >
              Remove
            </Button>
          </div>
        </Dialog>
      ) : null}
    </section>
  );
}

function DeliveryLog({ webhookId, onResent }: { webhookId: string; onResent: () => void }) {
  const log = useDeliveries(webhookId);
  const [shown, setShown] = useState<string | null>(null);
  if (log.isLoading) return <p className="px-4 pb-4 text-sm text-text-muted">Loading…</p>;
  const rows = log.data ?? [];
  if (rows.length === 0)
    return (
      <p className="px-4 pb-4 text-sm text-text-muted">
        Nothing sent yet. Use “Send test” to try it.
      </p>
    );
  return (
    <table className="w-full text-left text-sm">
      <thead className="text-xs text-text-muted">
        <tr>
          <th className="px-4 py-2 font-semibold">Event</th>
          <th className="px-2 py-2 font-semibold">Result</th>
          <th className="px-2 py-2 font-semibold">When</th>
          <th className="px-4 py-2" />
        </tr>
      </thead>
      <tbody>
        {rows.map((d) => (
          <Fragment key={d.id}>
            <tr className="border-t border-border">
              <td className="px-4 py-2">
                <button
                  type="button"
                  className="font-mono text-xs underline-offset-2 hover:underline"
                  onClick={() => setShown(shown === d.id ? null : d.id)}
                >
                  {d.event}
                </button>
              </td>
              <td className="px-2 py-2">
                {d.status === 'delivered' ? (
                  <span className="text-emerald-800">Arrived ({d.last_code})</span>
                ) : (
                  <span className={d.status === 'failed' ? 'text-red-800' : 'text-amber-900'}>
                    {d.status === 'failed' ? 'Gave up' : 'Retrying'}: {d.last_error} · {d.attempts}{' '}
                    tries
                  </span>
                )}
              </td>
              <td className="px-2 py-2 text-text-muted">{ago(d.created_at)}</td>
              <td className="px-4 py-2 text-right">
                {d.status !== 'delivered' ? (
                  <Button
                    variant="ghost"
                    onClick={() =>
                      void sendJson('POST', `developers/deliveries/${d.id}/resend`).then(() => {
                        void log.refetch();
                        onResent();
                      })
                    }
                  >
                    <RefreshCw aria-hidden className="h-4 w-4" />
                    Resend
                  </Button>
                ) : null}
              </td>
            </tr>
            {shown === d.id ? (
              <tr>
                <td colSpan={4} className="px-4 pb-3">
                  <CodeBlock label="What we sent" code={JSON.stringify(d.payload, null, 2)} />
                </td>
              </tr>
            ) : null}
          </Fragment>
        ))}
      </tbody>
    </table>
  );
}

function WebhookDialog({
  companyId,
  data,
  onClose,
  onAdded,
}: {
  companyId: string;
  data: DevelopersData;
  onClose: () => void;
  onAdded: (w: Webhook) => void;
}) {
  const [url, setUrl] = useState('https://');
  const [description, setDescription] = useState('');
  const [events, setEvents] = useState<string[]>(data.events.map((e) => e.event));
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  async function save(e: FormEvent) {
    e.preventDefault();
    if (events.length === 0) return setError('Tick at least one event.');
    setSaving(true);
    try {
      const r = await sendJson<{ data: Webhook }>('POST', 'developers/webhooks', {
        company_id: companyId,
        url: url.trim(),
        events,
        description: description.trim() || null,
      });
      onAdded(r.data);
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setSaving(false);
    }
  }

  return (
    <Dialog
      title="Add a webhook"
      subtitle="Your system’s https address that receives our messages."
      onClose={onClose}
      wide
    >
      <form onSubmit={(e) => void save(e)} className="flex flex-col gap-4" noValidate>
        <Field
          label="Address"
          name="url"
          type="url"
          value={url}
          onChange={(e) => setUrl(e.target.value)}
          placeholder="https://erp.yourcompany.co.za/uwh-events"
          required
        />
        <Field
          label="What it’s for (optional)"
          name="description"
          value={description}
          onChange={(e) => setDescription(e.target.value)}
          placeholder="Sage: new invoices"
        />
        <fieldset className="flex flex-col gap-1">
          <legend className="text-sm font-semibold">Events to send</legend>
          {data.events.map((ev) => (
            <label key={ev.event} className="flex min-h-9 items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="h-4 w-4"
                checked={events.includes(ev.event)}
                onChange={() =>
                  setEvents((s) =>
                    s.includes(ev.event) ? s.filter((x) => x !== ev.event) : [...s, ev.event],
                  )
                }
              />
              {ev.label}
              <code className="text-xs text-text-muted">{ev.event}</code>
            </label>
          ))}
        </fieldset>
        {error ? (
          <p role="alert" className="text-sm text-danger">
            {error}
          </p>
        ) : null}
        <div className="flex justify-end gap-2">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" loading={saving}>
            Add webhook
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
