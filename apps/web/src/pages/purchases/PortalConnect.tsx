import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Copy, KeyRound, PlugZap } from 'lucide-react';
import { apiOrigin } from '../../lib/api';
import { connectionWords, eventWords, host, type PortalConnections } from '../../lib/connections';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { confirmAction } from '../../lib/confirm';

const card = 'rounded-xl bg-white p-4 shadow-sm sm:p-6';
const input = 'min-h-11 rounded-md border border-slate-300 bg-white px-3 font-normal';
const button =
  'inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold disabled:opacity-50';

function problem(e: unknown): string {
  return (e as { detail?: string } | undefined)?.detail ?? 'That didn’t work. Try again.';
}

/**
 * "Connect your system" in the supplier portal (Sprint 24D): ask a company to
 * connect, see the key and signing secret once, make a new key, and how the
 * API and signed updates work.
 */
export function PortalConnect({ token }: { token: string }) {
  const queryClient = useQueryClient();
  const key = ['supplier-portal-connections', token];
  const data = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: key,
    queryFn: async () =>
      (await getJson<{ data: PortalConnections }>(`supplier-links/${token}/connections`)).data,
    retry: false,
  });
  const [asking, setAsking] = useState(false);
  const [shown, setShown] = useState<{ id: string; key: string; secret: string } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const d = data.data;
  if (!d) return null;

  async function run<T>(fn: () => Promise<T>): Promise<T | null> {
    setBusy(true);
    setError(null);
    try {
      return await fn();
    } catch (e) {
      setError(problem(e));
      return null;
    } finally {
      setBusy(false);
    }
  }

  async function reveal(id: string, rotate = false) {
    if (
      rotate &&
      !(await confirmAction(
        'Make a new key? The old key stops working at once. Updates are signed with both secrets for 24 hours.',
      ))
    )
      return;
    const r = await run(() =>
      sendJson<{ data: { key: string; secret: string } }>(
        'POST',
        `supplier-links/${token}/connections/${id}/${rotate ? 'rotate' : 'reveal'}`,
      ),
    );
    if (r) {
      setShown({ id, ...r.data });
      void queryClient.invalidateQueries({ queryKey: key });
    }
  }

  return (
    <section id="connect" className={card} aria-label="Connect your system">
      <h2 className="mb-1 flex items-center gap-2 font-semibold">
        <PlugZap aria-hidden className="h-5 w-5 text-teal-700" /> Connect your system
      </h2>
      <p className="mb-3 text-sm text-slate-600">
        Get orders straight into your own system and send answers and invoices back. Each company
        approves first.
      </p>
      {error ? (
        <p role="alert" className="mb-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-900">
          {error}
        </p>
      ) : null}

      <ul className="flex flex-col gap-3">
        {d.connections.map((c) => (
          <li key={c.id} className="rounded-lg border border-slate-200 p-3">
            <div className="flex flex-wrap items-center gap-2">
              <span className="flex-1 font-medium">{c.company}</span>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ${connectionWords[c.status].tone}`}
              >
                {c.status === 'requested'
                  ? 'Waiting for them to approve'
                  : connectionWords[c.status].label}
              </span>
            </div>
            <p className="mt-1 text-xs text-slate-500">
              Updates go to {host(c.webhook_url)}
              {c.key_prefix ? ` · key ${c.key_prefix}…` : ''}
              {c.paused_reason ? ` · ${c.paused_reason}` : ''}
            </p>
            {shown?.id === c.id ? (
              <div className="mt-3 flex flex-col gap-2 rounded-md bg-amber-50 p-3">
                <p className="text-sm font-semibold text-amber-950">
                  Copy these now and keep them safe. We won’t show them again.
                </p>
                <Secret label="API key" value={shown.key} />
                <Secret label="Signing secret" value={shown.secret} />
              </div>
            ) : c.key_waiting ? (
              <button
                type="button"
                disabled={busy}
                onClick={() => void reveal(c.id)}
                className={`${button} mt-3 bg-teal-700 text-white`}
              >
                <KeyRound aria-hidden className="h-4 w-4" /> Show my key and secret (once)
              </button>
            ) : c.status === 'active' || c.status === 'paused' ? (
              <button
                type="button"
                disabled={busy}
                onClick={() => void reveal(c.id, true)}
                className={`${button} mt-3 border border-slate-300`}
              >
                <KeyRound aria-hidden className="h-4 w-4" /> Make a new key
              </button>
            ) : null}
          </li>
        ))}
      </ul>

      {d.companies.length ? (
        asking ? (
          <AskForm
            token={token}
            companies={d.companies}
            onDone={(ok) => (
              setAsking(false),
              ok && void queryClient.invalidateQueries({ queryKey: key })
            )}
          />
        ) : (
          <button
            type="button"
            onClick={() => setAsking(true)}
            className={`${button} mt-3 border border-slate-300`}
          >
            Ask to connect{d.connections.length ? ' to another company' : ''}
          </button>
        )
      ) : null}

      {d.connections.some((c) => c.key_prefix) ? (
        <details className="mt-4 text-sm">
          <summary className="cursor-pointer font-medium text-teal-800">For your developer</summary>
          <div className="mt-2 flex flex-col gap-2 text-slate-700">
            <p>
              Send{' '}
              <code className="rounded bg-slate-100 px-1">
                Authorization: Bearer &lt;API key&gt;
              </code>{' '}
              to <code className="rounded bg-slate-100 px-1">{apiOrigin}/api/v1/supplier-api</code>:
            </p>
            <ul className="list-disc pl-5">
              <li>
                <code>GET /orders</code> open orders (<code>?status=all</code>, <code>?since=</code>
                ), <code>GET /orders/&#123;id&#125;</code>
              </li>
              <li>
                <code>POST /orders/&#123;id&#125;/answer</code> with <code>accept</code>,{' '}
                <code>promised_on</code>, <code>note</code>
              </li>
              <li>
                <code>POST /orders/&#123;id&#125;/messages</code> with <code>body</code>;{' '}
                <code>POST /orders/&#123;id&#125;/invoice</code> with a PDF <code>file</code>
              </li>
            </ul>
            <p>
              We send JSON updates to your address:{' '}
              {d.events.map((e) => eventWords[e] ?? e).join(', ')}. Check the{' '}
              <code>Uwh-Signature</code> header:{' '}
              <code>
                t=&lt;time&gt;,v1=&lt;HMAC-SHA256 of “t.body” with your signing secret&gt;
              </code>
              . Reject it if the time is more than 5 minutes off, and use <code>Uwh-Event-Id</code>{' '}
              to skip repeats. Answer with any 2xx; we retry for about a day.
            </p>
          </div>
        </details>
      ) : null}
    </section>
  );
}

function Secret({ label, value }: { label: string; value: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="flex flex-col gap-1">
      <span className="text-xs font-medium text-slate-600">{label}</span>
      <div className="flex items-center gap-2">
        <code
          className="min-w-0 flex-1 truncate rounded bg-white px-2 py-2 font-mono text-sm"
          aria-label={label}
        >
          {value}
        </code>
        <button
          type="button"
          aria-label={`Copy ${label}`}
          onClick={() => void navigator.clipboard?.writeText(value).then(() => setCopied(true))}
          className="inline-flex min-h-10 items-center gap-1 rounded-md border border-slate-300 px-3 text-sm"
        >
          {copied ? (
            <Check aria-hidden className="h-4 w-4 text-teal-700" />
          ) : (
            <Copy aria-hidden className="h-4 w-4" />
          )}{' '}
          {copied ? 'Copied' : 'Copy'}
        </button>
      </div>
    </div>
  );
}

function AskForm({
  token,
  companies,
  onDone,
}: {
  token: string;
  companies: { id: string; name: string }[];
  onDone: (ok: boolean) => void;
}) {
  const [company, setCompany] = useState(companies[0]?.id ?? '');
  const [url, setUrl] = useState('');
  const [email, setEmail] = useState('');
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  async function submit() {
    setBusy(true);
    setError(null);
    try {
      await sendJson('POST', `supplier-links/${token}/connections`, {
        company_id: company,
        webhook_url: url || null,
        contact_email: email || null,
        name,
      });
      onDone(true);
    } catch (e) {
      setError(problem(e));
    } finally {
      setBusy(false);
    }
  }
  return (
    <div className="mt-3 grid gap-3 rounded-lg border border-teal-200 bg-teal-50/40 p-3 sm:grid-cols-2">
      <label className="flex flex-col gap-1 text-sm font-medium">
        Company
        <select value={company} onChange={(e) => setCompany(e.target.value)} className={input}>
          {companies.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Your name
        <input
          value={name}
          onChange={(e) => setName(e.target.value)}
          className={input}
          maxLength={120}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Where we send updates (https, optional)
        <input
          value={url}
          onChange={(e) => setUrl(e.target.value)}
          placeholder="https://erp.yourcompany.co.za/uwh"
          className={input}
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Technical contact email (optional)
        <input
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          className={input}
        />
      </label>
      {error ? (
        <p role="alert" className="text-sm text-red-800 sm:col-span-2">
          {error}
        </p>
      ) : null}
      <div className="flex gap-2 sm:col-span-2">
        <button
          type="button"
          disabled={busy || !name.trim()}
          onClick={() => void submit()}
          className={`${button} bg-teal-700 text-white`}
        >
          Ask to connect
        </button>
        <button type="button" onClick={() => onDone(false)} className={`${button}`}>
          Cancel
        </button>
      </div>
    </div>
  );
}
