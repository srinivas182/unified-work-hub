import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ChevronDown, KeyRound, Plus } from 'lucide-react';
import { Button, EmptyState, Field } from '../../../components/ui';
import { apiOrigin } from '../../../lib/api';
import {
  ago,
  agoMid,
  KEY_PRESETS,
  useKeyRequests,
  type ApiKeyRow,
  type DevelopersData,
} from '../../../lib/developers';
import { sendJson } from '../../../lib/quotes';
import { Dialog } from '../../../components/ui/Dialog';
import { CodeBlock, ShownOnce } from './ShownOnce';

const statusTone = {
  on: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  off: 'bg-surface-muted text-text-muted ring-border',
  expired: 'bg-amber-50 text-amber-900 ring-amber-300',
};
const statusWord = { on: 'On', off: 'Turned off', expired: 'Expired' };

/** API keys: make one in three clicks, see what each can do and when it was last used. */
export function KeysTab({
  companyId,
  data,
  onGuide,
}: {
  companyId: string;
  data: DevelopersData;
  onGuide: () => void;
}) {
  const qc = useQueryClient();
  const [making, setMaking] = useState(false);
  const [made, setMade] = useState<ApiKeyRow | null>(null);
  const [turningOff, setTurningOff] = useState<ApiKeyRow | null>(null);
  const [activity, setActivity] = useState<string | null>(null);
  const labels = Object.fromEntries(data.scopes.map((s) => [s.scope, s.label]));

  async function turnOff(key: ApiKeyRow) {
    await sendJson('POST', `developers/keys/${key.id}/revoke`);
    setTurningOff(null);
    await qc.invalidateQueries({ queryKey: ['developers', companyId] });
  }

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <p className="flex-1 text-sm text-text-muted">
          Each key works for this company only, can do only what you tick, and never more than you
          can. {data.per_minute} requests a minute per key.
        </p>
        <Button onClick={() => setMaking(true)}>
          <Plus aria-hidden className="h-4 w-4" />
          New API key
        </Button>
      </div>

      {made?.key ? (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4">
          <h2 className="font-semibold">“{made.name}” is ready</h2>
          <ShownOnce
            label="API key"
            value={made.key}
            hint="Store it in the other system’s settings or a password manager. If it’s lost, make a new one and turn this one off."
          />
          <p className="text-sm font-semibold">Check it works</p>
          <CodeBlock
            label="Test the key"
            code={`curl ${apiOrigin}/api/v1/developers/me \\\n  -H "Authorization: Bearer ${made.key}"`}
          />
          <div className="flex gap-2">
            <Button variant="secondary" onClick={onGuide}>
              Open the API guide
            </Button>
            <Button variant="ghost" onClick={() => setMade(null)}>
              Done
            </Button>
          </div>
        </div>
      ) : null}

      {data.keys.length === 0 && !made ? (
        <EmptyState
          icon={KeyRound}
          title="No API keys yet"
          message="Make a key when another system needs to read or create work here, like your accounting or booking app."
        />
      ) : (
        <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
          {data.keys.map((k) => (
            <li key={k.id} className="flex flex-col">
              <div className="flex flex-col gap-2 p-4 sm:flex-row sm:items-start">
                <div className="flex flex-1 flex-col gap-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{k.name}</span>
                    <code className="rounded bg-surface-muted px-1.5 text-xs">{k.prefix}…</code>
                    <span
                      className={`rounded-full px-2 text-xs font-semibold ring-1 ${statusTone[k.status]}`}
                    >
                      {statusWord[k.status]}
                    </span>
                  </div>
                  <div className="flex flex-wrap gap-1">
                    {k.scopes
                      .filter((s) => s !== 'developers.me')
                      .map((s) => (
                        <span
                          key={s}
                          title={labels[s]}
                          className="rounded bg-brand/10 px-1.5 py-0.5 text-xs text-text"
                        >
                          {labels[s] ?? s}
                        </span>
                      ))}
                  </div>
                  <p className="text-xs text-text-muted">
                    {k.allowed_ips.length > 0 ? `Only from ${k.allowed_ips.join(', ')} · ` : ''}
                    Made by {k.made_by ?? 'someone who has left'} · Last used{' '}
                    {agoMid(k.last_used_at)}
                    {k.expires_at && k.status === 'on'
                      ? ` · Lasts until ${new Date(k.expires_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })}`
                      : ''}
                  </p>
                </div>
                {k.status === 'on' ? (
                  <Button variant="secondary" onClick={() => setTurningOff(k)}>
                    Turn off
                  </Button>
                ) : null}
              </div>
              <button
                type="button"
                aria-expanded={activity === k.id}
                onClick={() => setActivity(activity === k.id ? null : k.id)}
                className="flex min-h-10 items-center gap-2 border-t border-border px-4 text-sm font-semibold text-text-muted hover:text-text"
              >
                <ChevronDown
                  aria-hidden
                  className={`h-4 w-4 transition ${activity === k.id ? 'rotate-180' : ''}`}
                />
                Activity (last 30 days)
              </button>
              {activity === k.id ? <KeyActivity keyId={k.id} /> : null}
            </li>
          ))}
        </ul>
      )}

      {making ? (
        <NewKeyDialog
          companyId={companyId}
          data={data}
          onClose={() => setMaking(false)}
          onMade={(k) => {
            setMaking(false);
            setMade(k);
            void qc.invalidateQueries({ queryKey: ['developers', companyId] });
          }}
        />
      ) : null}

      {turningOff ? (
        <Dialog title={`Turn off “${turningOff.name}”?`} onClose={() => setTurningOff(null)}>
          <p className="text-sm">
            Anything using this key stops working straight away. This can’t be undone; you can make
            a new key.
          </p>
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => setTurningOff(null)}>
              Keep it
            </Button>
            <Button variant="danger" onClick={() => void turnOff(turningOff)}>
              Turn off key
            </Button>
          </div>
        </Dialog>
      ) : null}
    </section>
  );
}

function NewKeyDialog({
  companyId,
  data,
  onClose,
  onMade,
}: {
  companyId: string;
  data: DevelopersData;
  onClose: () => void;
  onMade: (k: ApiKeyRow) => void;
}) {
  const [name, setName] = useState('');
  const [scopes, setScopes] = useState<string[]>(KEY_PRESETS[0]!.pick(data.scopes));
  const [days, setDays] = useState<string>('365');
  const [ips, setIps] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const modules = [
    ...new Set(data.scopes.filter((s) => s.scope !== 'developers.me').map((s) => s.module_name)),
  ];

  async function save(e: FormEvent) {
    e.preventDefault();
    if (name.trim().length < 2)
      return setError('Give the key a name, like the system that will use it.');
    if (scopes.length === 0) return setError('Tick at least one thing the key may do.');
    setSaving(true);
    try {
      const res = await sendJson<{ data: ApiKeyRow }>('POST', 'developers/keys', {
        company_id: companyId,
        name: name.trim(),
        scopes,
        expires_in_days: days === 'never' ? null : Number(days),
        allowed_ips: ips.split(/[\s,]+/).filter(Boolean),
      });
      onMade(res.data);
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setSaving(false);
    }
  }

  const toggle = (scope: string) =>
    setScopes((s) => (s.includes(scope) ? s.filter((x) => x !== scope) : [...s, scope]));

  return (
    <Dialog
      title="New API key"
      subtitle="You’ll see the key once, straight after this."
      onClose={onClose}
      wide
    >
      <form onSubmit={(e) => void save(e)} className="flex flex-col gap-4" noValidate>
        <Field
          label="Name"
          name="name"
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="Sage sync, Booking website"
          required
        />
        <fieldset className="flex flex-col gap-2">
          <legend className="text-sm font-semibold">What it may do</legend>
          <div className="grid gap-2 sm:grid-cols-3">
            {KEY_PRESETS.map((p) => {
              const picks = p.pick(data.scopes);
              const on = picks.length === scopes.length && picks.every((s) => scopes.includes(s));
              return (
                <button
                  key={p.key}
                  type="button"
                  aria-pressed={on}
                  onClick={() => setScopes(picks)}
                  className={`rounded-lg border p-3 text-left text-sm ${on ? 'border-brand bg-brand/5' : 'border-border hover:bg-surface'}`}
                >
                  <span className="block font-semibold">{p.label}</span>
                  <span className="text-xs text-text-muted">{p.help}</span>
                </button>
              );
            })}
          </div>
          <div className="flex flex-col gap-3 rounded-lg border border-border p-3">
            {modules.map((m) => (
              <div key={m} className="flex flex-col gap-1">
                <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">{m}</p>
                {data.scopes
                  .filter((s) => s.module_name === m && s.scope !== 'developers.me')
                  .map((s) => (
                    <label
                      key={s.scope}
                      className={`flex min-h-9 items-center gap-2 text-sm ${s.on ? '' : 'opacity-50'}`}
                    >
                      <input
                        type="checkbox"
                        checked={scopes.includes(s.scope)}
                        disabled={!s.on}
                        onChange={() => toggle(s.scope)}
                        className="h-4 w-4"
                      />
                      {s.label}
                      {!s.on ? (
                        <span className="text-xs text-text-muted">(switched off)</span>
                      ) : null}
                    </label>
                  ))}
              </div>
            ))}
          </div>
        </fieldset>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          How long it lasts
          <select
            className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
            value={days}
            onChange={(e) => setDays(e.target.value)}
          >
            {data.expiry_choices.map((d) => (
              <option key={d} value={String(d)}>
                {d === 365 ? '1 year' : `${d} days`}
              </option>
            ))}
            <option value="never">Until I turn it off</option>
          </select>
        </label>
        <Field
          label="Only from these addresses (optional)"
          name="allowed_ips"
          value={ips}
          onChange={(e) => setIps(e.target.value)}
          placeholder="196.25.1.10, 196.25.1.0/24"
        />
        <p className="-mt-3 text-xs text-text-muted">
          Leave empty to allow any address. Add your server’s address so a leaked key is useless
          elsewhere.
        </p>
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
            Make key
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function KeyActivity({ keyId }: { keyId: string }) {
  const log = useKeyRequests(keyId);
  if (log.isLoading) return <p className="px-4 pb-4 text-sm text-text-muted">Loading…</p>;
  const rows = log.data ?? [];
  if (rows.length === 0) return <p className="px-4 pb-4 text-sm text-text-muted">Not used yet.</p>;
  return (
    <table className="w-full text-left text-sm">
      <thead className="text-xs text-text-muted">
        <tr>
          <th className="px-4 py-2 font-semibold">Call</th>
          <th className="px-2 py-2 font-semibold">Answer</th>
          <th className="px-4 py-2 font-semibold">When</th>
        </tr>
      </thead>
      <tbody>
        {rows.map((r, i) => (
          <tr key={`${r.at}-${i}`} className="border-t border-border">
            <td className="px-4 py-2 font-mono text-xs">
              {r.method} {r.route}
            </td>
            <td className={`px-2 py-2 ${r.status < 400 ? 'text-emerald-800' : 'text-red-800'}`}>
              {r.status < 400
                ? 'OK'
                : r.status === 403
                  ? 'Not allowed'
                  : r.status === 429
                    ? 'Too many'
                    : 'Refused'}{' '}
              ({r.status})
            </td>
            <td className="px-4 py-2 text-text-muted">{ago(r.at)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
