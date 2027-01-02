import { useRef, useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  Download,
  FileSignature,
  Pencil,
  RefreshCw,
  Upload,
  XCircle,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { rand } from '../../lib/bookings';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import {
  attachFile,
  kindLabel,
  niceDate,
  renewalLabel,
  stateLine,
  useContract,
  type ContractDetail,
} from '../../lib/contracts';
import { FormMessage } from '../auth/AuthLayout';
import { ContractDialog } from './ContractDialog';
import { LoadError, Loading } from '../../components/PageState';

const banner = {
  ok: 'border-emerald-300 bg-emerald-50',
  warn: 'border-amber-300 bg-amber-50',
  bad: 'border-red-300 bg-red-50',
  muted: 'border-border bg-surface-muted',
};

const when = (iso: string) =>
  new Date(iso).toLocaleString('en-ZA', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Africa/Johannesburg',
  });

/** One contract (Sprint 43B): the decision it needs, its details, the signed copy and everything that happened. */
export function ContractPage() {
  const { id = '' } = useParams();
  const q = useContract(id);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const [until, setUntil] = useState('');
  const [picking, setPicking] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);
  const c = q.data;
  if (!c)
    return q.error ? (
      <LoadError
        error={q.error}
        onRetry={() => q.refetch()}
        notFound="That contract isn’t there, or you can’t see it."
      />
    ) : (
      <Loading />
    );
  const line = stateLine(c);
  const live = c.status !== 'ended';

  async function act(run: () => Promise<{ data: ContractDetail }>) {
    const r = await submit.run(run);
    if (r) {
      queryClient.setQueryData(['contracts', 'one', id], r.data);
      void queryClient.invalidateQueries({ queryKey: ['contracts', r.data.company_id] });
      setPicking(false);
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <Link
        to="/contracts"
        className="flex items-center gap-1 text-sm text-text-muted hover:underline"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Contracts
      </Link>
      <header className="flex flex-wrap items-start gap-3">
        <span className="grid h-12 w-12 place-items-center rounded-full bg-brand/10 text-brand">
          <FileSignature aria-hidden className="h-6 w-6" />
        </span>
        <div className="min-w-0 flex-1 sm:min-w-[22rem]">
          <h1 className="text-2xl font-semibold">{c.title}</h1>
          <p className="text-sm text-text-muted">
            {kindLabel[c.party_kind]} · {c.party_name}
            {c.reference ? ` · ${c.reference}` : ''}
          </p>
        </div>
        {c.can_manage ? (
          <Button variant="secondary" onClick={() => setEditing(true)}>
            <Pencil aria-hidden className="h-4 w-4" /> Change
          </Button>
        ) : null}
      </header>
      <SummaryStrip subject="contract" id={id} />

      <section className={`flex flex-col gap-3 rounded-lg border p-4 ${banner[line.tone]}`}>
        <p className="text-base font-semibold">{line.text}</p>
        {live && c.ends_on ? (
          <p className="text-sm">
            {c.renewal === 'auto'
              ? `If nobody gives notice, it renews for ${c.renew_months} months on ${niceDate(c.ends_on)}.`
              : c.status === 'ending'
                ? `It closes on ${niceDate(c.ends_on)}. Changed your mind? Renew it.`
                : `${c.party_name} needs ${c.notice_days} days’ notice. Renew it, or say you won’t.`}
            {c.job_id ? (
              <>
                {' '}
                <Link to={`/jobs/${c.job_id}`} className="font-semibold text-brand hover:underline">
                  Open the renewal job
                </Link>
              </>
            ) : null}
          </p>
        ) : null}
        {c.can_manage && live && c.ends_on ? (
          picking ? (
            <form
              className="flex flex-wrap items-end gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                void act(() => sendJson('POST', `contracts/${c.id}/renew`, until ? { until } : {}));
              }}
            >
              <label className="flex flex-col gap-1 text-sm font-semibold">
                New end date
                <input
                  type="date"
                  value={until}
                  min={c.ends_on}
                  onChange={(e) => setUntil(e.target.value)}
                  className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
                />
              </label>
              <Button type="submit" disabled={submit.busy}>
                Renew
              </Button>
              <Button type="button" variant="secondary" onClick={() => setPicking(false)}>
                Cancel
              </Button>
              <span className="text-xs text-text-muted">
                Leave the date empty to renew for another {c.renew_months} months.
              </span>
            </form>
          ) : (
            <div className="flex flex-wrap gap-2">
              <Button onClick={() => setPicking(true)}>
                <RefreshCw aria-hidden className="h-4 w-4" /> Renew
              </Button>
              {c.status === 'active' ? (
                <Button
                  variant="secondary"
                  onClick={() => void act(() => sendJson('POST', `contracts/${c.id}/end`))}
                >
                  <XCircle aria-hidden className="h-4 w-4" /> We won’t renew
                </Button>
              ) : null}
            </div>
          )
        ) : null}
        <FormMessage message={submit.message} />
      </section>

      <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="mb-3 font-semibold">Details</h2>
          <dl className="grid grid-cols-1 gap-x-3 gap-y-0.5 text-sm sm:grid-cols-[9rem_1fr] sm:gap-y-2">
            <dt className="mt-2 text-text-muted sm:mt-0">Runs</dt>
            <dd>
              {niceDate(c.starts_on)} – {c.ends_on ? niceDate(c.ends_on) : 'until cancelled'}
            </dd>
            <dt className="mt-2 text-text-muted sm:mt-0">Notice</dt>
            <dd>
              {c.notice_days} days{c.decide_by ? ` · decide by ${niceDate(c.decide_by)}` : ''}
            </dd>
            {c.decide_by ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">Owner told</dt>
                <dd>
                  {c.alert_days === 14
                    ? '2 weeks'
                    : c.alert_days === 30
                      ? 'A month'
                      : `${c.alert_days / 30} months`}{' '}
                  before the notice date, then a week before and on the day
                </dd>
              </>
            ) : null}
            <dt className="mt-2 text-text-muted sm:mt-0">At the end</dt>
            <dd>{renewalLabel[c.renewal]}</dd>
            <dt className="mt-2 text-text-muted sm:mt-0">Value</dt>
            <dd>
              {c.value_minor != null
                ? `${rand(c.value_minor)} ${c.value_period === 'once' ? 'once' : `a ${c.value_period}`}`
                : '—'}
              {c.value_period === 'month' && c.yearly_minor
                ? ` (${rand(c.yearly_minor)} a year)`
                : ''}
            </dd>
            <dt className="mt-2 text-text-muted sm:mt-0">Looked after by</dt>
            <dd>{c.owner ?? '—'}</dd>
            {c.notes ? (
              <>
                <dt className="mt-2 text-text-muted sm:mt-0">Notes</dt>
                <dd className="whitespace-pre-line">{c.notes}</dd>
              </>
            ) : null}
          </dl>
          <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-border pt-4">
            {c.file ? (
              <a
                href={c.file.url}
                className="inline-flex min-h-10 items-center gap-2 rounded-md border border-border px-3 text-sm font-semibold hover:bg-surface-muted"
              >
                <Download aria-hidden className="h-4 w-4" /> {c.file.name}
              </a>
            ) : (
              <span className="text-sm text-text-muted">No signed copy yet.</span>
            )}
            {c.can_manage ? (
              <>
                <input
                  ref={fileInput}
                  type="file"
                  accept="application/pdf,image/*,.doc,.docx"
                  className="sr-only"
                  aria-label="Signed copy"
                  onChange={(e) => {
                    const f = e.target.files?.[0];
                    if (f) void act(async () => ({ data: await attachFile(c.id, f) }));
                    e.target.value = '';
                  }}
                />
                <Button
                  variant="secondary"
                  onClick={() => fileInput.current?.click()}
                  disabled={submit.busy}
                >
                  <Upload aria-hidden className="h-4 w-4" />{' '}
                  {c.file ? 'Replace signed copy' : 'Add signed copy'}
                </Button>
              </>
            ) : null}
          </div>
        </section>

        <section className="rounded-lg border border-border bg-surface p-4">
          <h2 className="mb-3 font-semibold">What happened</h2>
          <ol className="flex flex-col gap-3 border-l-2 border-border pl-4 text-sm">
            {c.events.map((ev, i) => (
              <li key={`${ev.at}-${i}`} className="relative">
                <span
                  aria-hidden
                  className="absolute -left-[1.4rem] top-1.5 h-2.5 w-2.5 rounded-full bg-brand"
                />
                <span className="font-medium">{ev.note ?? eventWords[ev.kind] ?? ev.kind}</span>
                <span className="block text-xs text-text-muted">
                  {ev.by} · {when(ev.at)}
                </span>
              </li>
            ))}
          </ol>
        </section>
      </div>

      {editing ? (
        <ContractDialog
          companyId={c.company_id}
          contract={c}
          onClose={() => setEditing(false)}
          onSaved={(d) => {
            queryClient.setQueryData(['contracts', 'one', id], d);
            setEditing(false);
          }}
        />
      ) : null}
    </div>
  );
}

const eventWords: Record<string, string> = {
  added: 'Added',
  alert: 'Up for renewal: job made',
  reminder: 'Reminder sent',
  renewed: 'Renewed',
  ending: 'Won’t renew',
  ended: 'Ended',
  file: 'Signed copy added',
};
