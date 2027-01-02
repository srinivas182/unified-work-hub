import { useRef, useState, type FormEvent } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Award, CircleAlert, CircleCheck, Plus, ShieldCheck, Upload } from 'lucide-react';
import { Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { moduleOn } from '../../lib/modules';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson } from '../../lib/quotes';
import {
  KINDS,
  day,
  everyWords,
  sendCertificateFile,
  useCertificates,
  useChecklists,
  useDue,
  useLibrary,
  useOverview,
  useRun,
  useRuns,
  type Certificate,
  type DueCheck,
  type RunDetail,
} from '../../lib/compliance';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';
import { CheckDialog } from './CheckDialog';
import { PopiaTab } from './PopiaTab';

type Tab = 'today' | 'checks' | 'certificates' | 'history' | 'popia';

/** Compliance (Sprint 44A): today's checks, the checks set up, certificates and the record. */
export function CompliancePage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'compliance', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const sees = companiesWhere(me.data, 'compliance.record.view')
    .concat(companiesWhere(me.data, 'compliance.record.manage'))
    .includes(company);
  const manages = companiesWhere(me.data, 'compliance.record.manage').includes(company);
  const keepsPopia = companiesWhere(me.data, 'compliance.popia.manage').includes(company);
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  const [tab, setTab] = useState<Tab>('today');
  const overview = useOverview(sees ? company : '');
  if (me.data && companies.length === 0)
    return (
      <EmptyState
        icon={ShieldCheck}
        title="Compliance is off"
        message="An owner can switch it on in Settings → Modules."
      />
    );
  const tabs: { key: Tab; label: string }[] = [
    { key: 'today', label: 'Due now' },
    ...(sees
      ? [
          { key: 'checks' as const, label: 'Checks' },
          { key: 'certificates' as const, label: 'Certificates' },
          { key: 'history' as const, label: 'Record' },
        ]
      : []),
    ...(keepsPopia ? [{ key: 'popia' as const, label: 'POPIA' }] : []),
  ];
  const o = overview.data;

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-semibold">Compliance</h1>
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
      </header>
      {company ? <ModuleKpis module="compliance" companyId={company} /> : null}
      {o ? (
        <div className="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
          <Tile
            label="Checks done on time (30 days)"
            value={o.on_time_pct === null ? '—' : `${o.on_time_pct}%`}
            tone={o.on_time_pct !== null && o.on_time_pct < 90 ? 'warn' : undefined}
            note={o.missed_30 ? `${o.missed_30} missed` : 'None missed'}
          />
          <Tile label="Due now" value={String(o.due_now)} onClick={() => setTab('today')} />
          <Tile
            label="Fixes still open"
            value={String(o.open_fixes)}
            tone={o.open_fixes ? 'warn' : undefined}
          />
          <Tile
            label="Certificates"
            value={
              o.certificates_expired
                ? `${o.certificates_expired} expired`
                : `${o.certificates_expiring} to renew`
            }
            tone={o.certificates_expired ? 'bad' : o.certificates_expiring ? 'warn' : undefined}
            note="in the next 90 days"
            onClick={() => setTab('certificates')}
          />
        </div>
      ) : null}
      {tabs.length > 1 ? (
        <div
          role="tablist"
          className="flex flex-wrap self-start rounded-full border border-border bg-surface p-0.5"
        >
          {tabs.map((t) => (
            <button
              key={t.key}
              type="button"
              role="tab"
              aria-selected={tab === t.key}
              onClick={() => setTab(t.key)}
              className={`min-h-9 rounded-full px-4 text-sm ${tab === t.key ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
            >
              {t.label}
            </button>
          ))}
        </div>
      ) : null}
      {tab === 'today' ? (
        <Today company={company} manages={manages} onSetUp={() => setTab('checks')} />
      ) : tab === 'checks' ? (
        <Checks company={company} manages={manages} />
      ) : tab === 'certificates' ? (
        <Certificates company={company} manages={manages} />
      ) : tab === 'popia' ? (
        <PopiaTab company={company} today={today} />
      ) : (
        <History company={company} />
      )}
    </div>
  );
}

function Today({
  company,
  manages,
  onSetUp,
}: {
  company: string;
  manages: boolean;
  onSetUp: () => void;
}) {
  const due = useDue(company);
  const [doing, setDoing] = useState<DueCheck | null>(null);
  const [done, setDone] = useState<RunDetail | null>(null);
  const rows = due.data ?? [];
  return (
    <>
      {done ? (
        <p
          role="status"
          className={`flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm ${done.failed ? 'border-amber-300 bg-amber-50' : 'border-emerald-300 bg-emerald-50'}`}
        >
          {done.failed ? (
            <CircleAlert aria-hidden className="h-5 w-5 text-amber-700" />
          ) : (
            <CircleCheck aria-hidden className="h-5 w-5 text-emerald-700" />
          )}
          <span className="flex-1">
            <span className="font-semibold">{done.checklist}</span> done.{' '}
            {done.failed
              ? `${done.failed} to fix: ${done.jobs.map((j) => j.reference).join(', ')}.`
              : 'All good.'}
          </span>
        </p>
      ) : null}
      {due.isSuccess && rows.length === 0 ? (
        <section className="flex flex-col items-center gap-2 rounded-lg border border-dashed border-border p-8 text-center">
          <CircleCheck aria-hidden className="h-10 w-10 text-emerald-600" />
          <h2 className="text-lg font-semibold">Nothing due right now</h2>
          <p className="max-w-md text-sm text-text-muted">
            Checks show here on the day they’re due, on the web and on your phone.
          </p>
          {manages ? (
            <Button variant="secondary" onClick={onSetUp}>
              Set up checks
            </Button>
          ) : null}
        </section>
      ) : (
        <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
          {rows.map((c) => (
            <li key={c.id} className="flex flex-wrap items-center gap-3 px-3 py-3 text-sm">
              <span className="min-w-[14rem] flex-1">
                <span className="font-semibold">{c.name}</span>
                <span className="block text-xs text-text-muted">
                  {[c.place, everyWords[c.every], `${c.items.length} things to check`]
                    .filter(Boolean)
                    .join(' · ')}
                </span>
              </span>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${c.late ? 'bg-amber-50 text-amber-900 ring-amber-300' : 'bg-sky-50 text-sky-900 ring-sky-300'}`}
              >
                {c.late
                  ? `Due since ${day(c.next_due_on)}, do by ${day(c.until)}`
                  : c.every === 'day'
                    ? 'Due today'
                    : `Do by ${day(c.until)}`}
              </span>
              <Button onClick={() => setDoing(c)}>Do it</Button>
            </li>
          ))}
        </ul>
      )}
      {doing ? (
        <CheckDialog
          check={doing}
          onClose={() => setDoing(null)}
          onDone={(r) => {
            setDoing(null);
            setDone(r);
          }}
        />
      ) : null}
    </>
  );
}

function Checks({ company, manages }: { company: string; manages: boolean }) {
  const list = useChecklists(company);
  const library = useLibrary();
  const people = useAssignable(company);
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const [adding, setAdding] = useState(false);
  const have = new Set((list.data ?? []).map((c) => c.name));
  async function add(from: string) {
    const r = await submit.run(() =>
      sendJson('POST', 'compliance/checklists', { company_id: company, from }),
    );
    if (r) void queryClient.invalidateQueries({ queryKey: ['compliance', company] });
  }
  async function change(id: string, patch: Record<string, unknown>) {
    const r = await submit.run(() =>
      sendJson('PATCH', `compliance/checklists/${id}`, { company_id: company, ...patch }),
    );
    if (r) void queryClient.invalidateQueries({ queryKey: ['compliance', company] });
  }
  return (
    <>
      {manages ? (
        <div className="flex justify-end">
          <Button onClick={() => setAdding(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Add a check
          </Button>
        </div>
      ) : null}
      <FormMessage message={submit.message} />
      <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
        {(list.data ?? []).map((c) => (
          <li
            key={c.id}
            className={`flex flex-wrap items-center gap-3 px-3 py-3 text-sm ${c.active ? '' : 'opacity-60'}`}
          >
            <span className="min-w-[14rem] flex-1">
              <span className="font-semibold">{c.name}</span>
              <span className="block text-xs text-text-muted">
                {[
                  c.place,
                  everyWords[c.every],
                  c.active ? `next due ${day(c.next_due_on)}` : 'Paused',
                ]
                  .filter(Boolean)
                  .join(' · ')}
                {c.last
                  ? ` · last: ${c.last.status === 'missed' ? 'missed' : c.last.failed ? `${c.last.failed} to fix` : 'all good'}`
                  : ''}
              </span>
            </span>
            {manages ? (
              <>
                <label className="flex items-center gap-1.5 text-xs text-text-muted">
                  Done by
                  <select
                    aria-label={`Who does ${c.name}`}
                    value={c.assignee_id ?? ''}
                    onChange={(e) => void change(c.id, { assignee_id: e.target.value || null })}
                    className="min-h-9 rounded-md border border-border bg-surface px-2 text-sm text-text"
                  >
                    <option value="">Anyone</option>
                    {(people.data ?? []).map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name}
                      </option>
                    ))}
                  </select>
                </label>
                <Button
                  variant="secondary"
                  className="min-h-9 px-3"
                  onClick={() => void change(c.id, { active: !c.active })}
                >
                  {c.active ? 'Pause' : 'Start again'}
                </Button>
              </>
            ) : (
              <span className="text-xs text-text-muted">{c.assignee ?? 'Anyone'}</span>
            )}
          </li>
        ))}
      </ul>
      {adding ? (
        <Dialog
          title="Add a check"
          subtitle="Start from a ready-made one. You can change it after."
          onClose={() => setAdding(false)}
          wide
        >
          <ul className="grid gap-2 sm:grid-cols-2">
            {(library.data ?? []).map((l) => (
              <li
                key={l.key}
                className="flex flex-col gap-1 rounded-lg border border-border bg-surface p-3 text-sm"
              >
                <span className="font-semibold">{l.name}</span>
                <span className="text-xs text-text-muted">
                  {everyWords[l.every]} · {l.items.length} things · {l.why}
                </span>
                <Button
                  variant="secondary"
                  className="mt-1 min-h-9 self-start px-3"
                  disabled={have.has(l.name) || submit.busy}
                  onClick={() => void add(l.key)}
                >
                  {have.has(l.name) ? 'Added' : 'Add'}
                </Button>
              </li>
            ))}
          </ul>
        </Dialog>
      ) : null}
    </>
  );
}

function Certificates({ company, manages }: { company: string; manages: boolean }) {
  const list = useCertificates(company);
  const [editing, setEditing] = useState<Certificate | 'new' | null>(null);
  const queryClient = useQueryClient();
  const file = useRef<HTMLInputElement>(null);
  const [uploadFor, setUploadFor] = useState<string | null>(null);
  const tone = {
    ok: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
    renew: 'bg-amber-50 text-amber-900 ring-amber-300',
    expired: 'bg-red-50 text-red-800 ring-red-300',
    no_expiry: 'bg-surface-muted text-text-muted ring-border',
  };
  const words = (c: Certificate) =>
    c.state === 'expired'
      ? `Expired ${day(c.expires_on)}`
      : c.state === 'renew'
        ? `Renew by ${day(c.expires_on)} (${c.days_left} days)`
        : c.state === 'ok'
          ? `Valid to ${day(c.expires_on)}`
          : 'Doesn’t expire';
  return (
    <>
      {manages ? (
        <div className="flex justify-end">
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden className="h-4 w-4" /> Add a certificate
          </Button>
        </div>
      ) : null}
      {list.isSuccess && list.data.length === 0 ? (
        <section className="flex flex-col items-center gap-2 rounded-lg border border-dashed border-border p-8 text-center">
          <Award aria-hidden className="h-10 w-10 text-brand" />
          <h2 className="text-lg font-semibold">Keep certificates and licences current</h2>
          <p className="max-w-md text-sm text-text-muted">
            Electrical COC, liquor licence, B-BBEE, tax status, COIDA. Before each one expires, its
            owner gets a job to renew it.
          </p>
        </section>
      ) : (
        <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
          {(list.data ?? []).map((c) => (
            <li key={c.id} className="flex flex-wrap items-center gap-3 px-3 py-3 text-sm">
              <span className="min-w-[14rem] flex-1">
                <span className="font-semibold">{c.name}</span>
                <span className="block text-xs text-text-muted">
                  {[c.reference, c.issued_by, c.owner].filter(Boolean).join(' · ')}
                </span>
              </span>
              {c.file ? (
                <a href={c.file.url} className="text-xs font-semibold text-brand hover:underline">
                  {c.file.name ?? 'Copy'}
                </a>
              ) : manages ? (
                <button
                  type="button"
                  className="inline-flex items-center gap-1 text-xs font-semibold text-brand hover:underline"
                  onClick={() => {
                    setUploadFor(c.id);
                    file.current?.click();
                  }}
                >
                  <Upload aria-hidden className="h-3.5 w-3.5" /> Add the copy
                </button>
              ) : null}
              {c.job_id ? (
                <Link
                  to={`/jobs/${c.job_id}`}
                  className="text-xs font-semibold text-brand hover:underline"
                >
                  Renewal job
                </Link>
              ) : null}
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${tone[c.state]}`}
              >
                {words(c)}
              </span>
              {manages ? (
                <Button variant="secondary" className="min-h-9 px-3" onClick={() => setEditing(c)}>
                  {c.state === 'renew' || c.state === 'expired' ? 'Renewed' : 'Change'}
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      <input
        ref={file}
        type="file"
        accept="application/pdf,image/*"
        className="sr-only"
        aria-label="Certificate copy"
        onChange={async (e) => {
          const f = e.target.files?.[0];
          e.target.value = '';
          if (f && uploadFor) {
            await sendCertificateFile(uploadFor, f);
            void queryClient.invalidateQueries({ queryKey: ['compliance', company] });
          }
        }}
      />
      {editing ? (
        <CertificateDialog
          company={company}
          cert={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      ) : null}
    </>
  );
}

function CertificateDialog({
  company,
  cert,
  onClose,
}: {
  company: string;
  cert: Certificate | null;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const renewing = cert !== null && (cert.state === 'renew' || cert.state === 'expired');
  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const t = (k: string) => String(f.get(k) ?? '').trim() || null;
    const body = {
      company_id: company,
      kind: t('kind') ?? 'other',
      name: t('name'),
      reference: t('reference'),
      issued_by: t('issued_by'),
      issued_on: t('issued_on'),
      expires_on: t('expires_on'),
      alert_days: Number(t('alert_days') ?? 60),
    };
    const r = await submit.run(() =>
      cert
        ? sendJson('PATCH', `compliance/certificates/${cert.id}`, body)
        : sendJson('POST', 'compliance/certificates', body),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company] });
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title={renewing ? `Renewed: ${cert.name}` : cert ? 'Change certificate' : 'Add a certificate'}
      subtitle={
        renewing
          ? 'Put in the new dates. The renewal job closes.'
          : 'Its owner gets a job before it expires.'
      }
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          What it is
          <select
            name="kind"
            defaultValue={cert?.kind ?? 'electrical_coc'}
            className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
          >
            {Object.entries(KINDS).map(([k, l]) => (
              <option key={k} value={k}>
                {l}
              </option>
            ))}
          </select>
        </label>
        <div className="sm:col-span-2">
          <Field
            label="Name (optional)"
            name="name"
            defaultValue={cert?.name ?? ''}
            placeholder="Main building, Orlando"
            error={e.name}
          />
        </div>
        <Field
          label="Number or reference"
          name="reference"
          defaultValue={renewing ? '' : (cert?.reference ?? '')}
          error={e.reference}
        />
        <Field
          label="Issued by"
          name="issued_by"
          defaultValue={cert?.issued_by ?? ''}
          placeholder="City of Johannesburg"
          error={e.issued_by}
        />
        <Field
          label="Issued on"
          name="issued_on"
          type="date"
          defaultValue={renewing ? '' : (cert?.issued_on ?? '')}
          error={e.issued_on}
        />
        <Field
          label="Expires on"
          name="expires_on"
          type="date"
          defaultValue={renewing ? '' : (cert?.expires_on ?? '')}
          hint="Leave empty if it doesn’t expire."
          error={e.expires_on}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Tell the owner
          <select
            name="alert_days"
            defaultValue={String(cert?.alert_days ?? 60)}
            className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
          >
            <option value="30">a month before</option>
            <option value="60">2 months before</option>
            <option value="90">3 months before</option>
          </select>
        </label>
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
        </div>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Save
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function History({ company }: { company: string }) {
  const runs = useRuns(company);
  const [open, setOpen] = useState<string | null>(null);
  const run = useRun(open);
  return (
    <>
      <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
        {(runs.data ?? []).map((r) => (
          <li key={r.id}>
            <button
              type="button"
              onClick={() => setOpen(r.id)}
              disabled={r.status === 'missed'}
              className="flex w-full flex-wrap items-center gap-3 px-3 py-2.5 text-left text-sm hover:bg-surface-muted disabled:cursor-default"
            >
              <span className="w-24 text-text-muted tabular-nums">{day(r.due_on)}</span>
              <span className="min-w-[12rem] flex-1 font-medium">{r.checklist}</span>
              <span className="text-xs text-text-muted">{r.done_by ?? ''}</span>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${r.status === 'missed' ? 'bg-red-50 text-red-800 ring-red-300' : r.failed ? 'bg-amber-50 text-amber-900 ring-amber-300' : 'bg-emerald-50 text-emerald-800 ring-emerald-200'}`}
              >
                {r.status === 'missed' ? 'Missed' : r.failed ? `${r.failed} to fix` : 'All good'}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {open && run.data ? (
        <Dialog
          title={run.data.checklist}
          subtitle={`${day(run.data.due_on)} · ${run.data.done_by ?? ''}`}
          onClose={() => setOpen(null)}
          wide
        >
          <ul className="divide-y divide-border rounded-md border border-border text-sm">
            {run.data.results.map((x) => (
              <li key={x.key} className="flex flex-wrap items-center gap-2 px-3 py-2">
                <span className="flex-1">{x.label}</span>
                <span className={`font-semibold ${x.ok ? 'text-emerald-700' : 'text-amber-800'}`}>
                  {x.type === 'yes_no'
                    ? ({ yes: 'Yes', no: 'No', na: 'N/A' } as Record<string, string>)[
                        String(x.answer)
                      ]
                    : `${x.answer ?? ''}${x.unit ? ` ${x.unit}` : ''}`}
                </span>
                {x.photo ? (
                  <a href={x.photo} className="text-xs font-semibold text-brand hover:underline">
                    Photo
                  </a>
                ) : null}
                {x.note ? <span className="w-full text-xs text-text-muted">{x.note}</span> : null}
              </li>
            ))}
          </ul>
          {run.data.jobs.length ? (
            <p className="text-sm">
              Fixes:{' '}
              {run.data.jobs.map((j, i) => (
                <span key={j.id}>
                  {i ? ', ' : ''}
                  <Link to={`/jobs/${j.id}`} className="font-semibold text-brand hover:underline">
                    {j.reference}
                  </Link>{' '}
                  ({j.open ? 'open' : 'done'})
                </span>
              ))}
            </p>
          ) : null}
        </Dialog>
      ) : null}
    </>
  );
}

function Tile({
  label,
  value,
  note,
  tone,
  onClick,
}: {
  label: string;
  value: string;
  note?: string;
  tone?: 'warn' | 'bad';
  onClick?: () => void;
}) {
  const cls = `flex flex-col items-start gap-1 rounded-lg border p-2.5 text-left sm:p-3 ${tone === 'bad' ? 'border-red-300 bg-red-50' : tone === 'warn' ? 'border-amber-300 bg-amber-50' : 'border-border bg-surface'}`;
  const body = (
    <>
      <span className="text-[11px] leading-tight text-text-muted sm:text-xs">{label}</span>
      <span className="text-lg font-semibold tabular-nums sm:text-2xl">{value}</span>
      {note ? <span className="text-xs text-text-muted">{note}</span> : null}
    </>
  );
  return onClick ? (
    <button type="button" onClick={onClick} className={`${cls} hover:ring-2 hover:ring-brand/30`}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
