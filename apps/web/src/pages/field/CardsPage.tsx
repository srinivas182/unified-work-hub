import { memberCompanies } from '../../lib/permissions';
import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowDown, ArrowLeft, ArrowUp, ClipboardList, Plus, Trash2 } from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { useJobTypes } from '../../lib/jobs';
import { moduleOn } from '../../lib/modules';
import { sendJson } from '../../lib/quotes';
import {
  fieldTypeWords,
  useCards,
  type Card,
  type CardField,
  type CardFieldType,
} from '../../lib/field';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/**
 * Job cards (Sprint 42B, ADR-0119): the questions a technician answers on
 * site, as data. One card for any job, and one per job type if needed.
 */
export function CardsPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'field', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const cards = useCards(company);
  const [editing, setEditing] = useState<Card | null>(null);
  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={ClipboardList}
        title="Field service is off"
        message="An owner can switch it on in Settings → Modules."
      />
    );
  return (
    <div className="flex flex-col gap-4">
      <Link
        to="/visits"
        className="flex items-center gap-1 text-sm text-text-muted hover:underline"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Visits
      </Link>
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Job cards</h1>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
        <Button
          onClick={() =>
            setEditing({
              id: null,
              name: '',
              job_type_key: null,
              signature: 'required',
              fields: [{ key: '', label: '', type: 'text', required: false }],
            })
          }
        >
          <Plus aria-hidden className="h-4 w-4" /> New card
        </Button>
      </header>
      <p className="max-w-2xl text-sm text-text-muted">
        The questions a technician answers on site, with photos and the client’s signature. The
        answers make the service report your client gets.
      </p>
      {editing ? (
        <CardEditor companyId={company} card={editing} onClose={() => setEditing(null)} />
      ) : (
        <ul className="grid gap-3 md:grid-cols-2">
          {(cards.data ?? []).map((c) => (
            <li
              key={c.id ?? 'built-in'}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4"
            >
              <div className="flex items-start gap-2">
                <div className="flex-1">
                  <h2 className="font-semibold">{c.name}</h2>
                  <p className="text-xs text-text-muted">
                    {c.job_type_key ? `For ${c.job_type_key} jobs` : 'For any job'} ·{' '}
                    {c.signature === 'required'
                      ? 'client signs'
                      : c.signature === 'optional'
                        ? 'signature if they can'
                        : 'no signature'}
                    {c.id === null ? ' · built in' : ''}
                  </p>
                </div>
                <Button variant="secondary" className="min-h-9 px-3" onClick={() => setEditing(c)}>
                  {c.id === null ? 'Make it yours' : 'Change'}
                </Button>
              </div>
              <ol className="flex flex-col gap-1 text-sm">
                {c.fields.map((f) => (
                  <li key={f.key} className="flex gap-2">
                    <span className="flex-1">
                      {f.label}
                      {f.required ? <span className="text-red-700"> *</span> : null}
                    </span>
                    <span className="text-xs text-text-muted">{fieldTypeWords[f.type]}</span>
                  </li>
                ))}
              </ol>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function CardEditor({
  companyId,
  card,
  onClose,
}: {
  companyId: string;
  card: Card;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const types = useJobTypes(companyId);
  const [c, setC] = useState<Card>(card);
  const set = (i: number, patch: Partial<CardField>) =>
    setC((x) => ({ ...x, fields: x.fields.map((f, j) => (j === i ? { ...f, ...patch } : f)) }));
  const move = (i: number, by: number) =>
    setC((x) => {
      const fields = [...x.fields];
      const [f] = fields.splice(i, 1);
      fields.splice(i + by, 0, f!);
      return { ...x, fields };
    });
  async function save() {
    const body = {
      company_id: companyId,
      name: c.name,
      job_type_key: c.job_type_key,
      signature: c.signature,
      fields: c.fields.map((f) => ({
        ...(f.key ? { key: f.key } : {}),
        label: f.label,
        type: f.type,
        required: f.required,
        ...(f.options ? { options: f.options } : {}),
      })),
    };
    const r = await submit.run(() =>
      c.id ? sendJson('PUT', `field/cards/${c.id}`, body) : sendJson('POST', 'field/cards', body),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['field', 'cards'] });
      onClose();
    }
  }
  async function remove() {
    if (!c.id) return;
    if (!(await confirmAction(`Delete the job card “${c.name}”?`))) return;
    const r = await submit.run(() =>
      sendJson('DELETE', `field/cards/${c.id}?company_id=${companyId}`).then(() => true),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['field', 'cards'] });
      onClose();
    }
  }
  return (
    <section className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4">
      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="Card name"
          value={c.name}
          onChange={(e) => setC({ ...c, name: e.target.value })}
          placeholder="Aircon service"
          error={submit.fieldErrors.name}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          For
          <select
            value={c.job_type_key ?? ''}
            onChange={(e) => setC({ ...c, job_type_key: e.target.value || null })}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="">Any job</option>
            {(types.data ?? []).map((t) => (
              <option key={t.key} value={t.key}>
                {t.name} jobs
              </option>
            ))}
          </select>
          {submit.fieldErrors.job_type_key ? (
            <span className="text-xs font-normal text-red-700">
              {submit.fieldErrors.job_type_key}
            </span>
          ) : null}
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Client’s signature
          <select
            value={c.signature}
            onChange={(e) => setC({ ...c, signature: e.target.value as Card['signature'] })}
            className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
          >
            <option value="required">Always</option>
            <option value="optional">If they can</option>
            <option value="off">Not needed</option>
          </select>
        </label>
      </div>
      <ol className="flex flex-col gap-2">
        {c.fields.map((f, i) => (
          <li
            key={i}
            className="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-[1fr_11rem_auto_auto]"
          >
            <input
              aria-label={`Question ${i + 1}`}
              value={f.label}
              onChange={(e) => set(i, { label: e.target.value })}
              placeholder="What was done"
              className="min-h-10 rounded-md border border-border bg-background px-2 text-sm"
            />
            <select
              aria-label={`Answer type for question ${i + 1}`}
              value={f.type}
              onChange={(e) => {
                const type = e.target.value as CardFieldType;
                set(i, {
                  type,
                  options:
                    type === 'choice' || type === 'checklist' ? (f.options ?? ['', '']) : undefined,
                });
              }}
              className="min-h-10 rounded-md border border-border bg-background px-2 text-sm"
            >
              {(Object.keys(fieldTypeWords) as CardFieldType[]).map((t) => (
                <option key={t} value={t}>
                  {fieldTypeWords[t]}
                </option>
              ))}
            </select>
            <label className="flex items-center gap-1.5 text-sm">
              <input
                type="checkbox"
                checked={f.required}
                onChange={(e) => set(i, { required: e.target.checked })}
              />{' '}
              Must answer
            </label>
            <span className="flex items-center gap-1">
              <Button
                variant="ghost"
                className="min-h-9 px-2"
                aria-label="Move up"
                disabled={i === 0}
                onClick={() => move(i, -1)}
              >
                <ArrowUp aria-hidden className="h-4 w-4" />
              </Button>
              <Button
                variant="ghost"
                className="min-h-9 px-2"
                aria-label="Move down"
                disabled={i === c.fields.length - 1}
                onClick={() => move(i, 1)}
              >
                <ArrowDown aria-hidden className="h-4 w-4" />
              </Button>
              <Button
                variant="ghost"
                className="min-h-9 px-2"
                aria-label="Remove question"
                disabled={c.fields.length === 1}
                onClick={() => setC({ ...c, fields: c.fields.filter((_, j) => j !== i) })}
              >
                <Trash2 aria-hidden className="h-4 w-4" />
              </Button>
            </span>
            {f.options ? (
              <input
                aria-label={`Options for question ${i + 1}`}
                value={f.options.join(', ')}
                onChange={(e) =>
                  set(i, { options: e.target.value.split(',').map((o) => o.trimStart()) })
                }
                placeholder="Good, Needs repair"
                className="min-h-10 rounded-md border border-border bg-background px-2 text-sm sm:col-span-4"
              />
            ) : null}
          </li>
        ))}
      </ol>
      {submit.fieldErrors.fields ? (
        <p className="text-sm text-red-700">{submit.fieldErrors.fields}</p>
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        <Button
          variant="secondary"
          onClick={() =>
            setC({
              ...c,
              fields: [...c.fields, { key: '', label: '', type: 'text', required: false }],
            })
          }
        >
          <Plus aria-hidden className="h-4 w-4" /> Add a question
        </Button>
        <FormMessage message={submit.message} />
        <span className="flex-1" />
        {c.id ? (
          <Button variant="ghost" onClick={() => void remove()}>
            Delete card
          </Button>
        ) : null}
        <Button variant="secondary" onClick={onClose}>
          Cancel
        </Button>
        <Button onClick={() => void save()} disabled={submit.busy}>
          Save card
        </Button>
      </div>
    </section>
  );
}
