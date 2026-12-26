import { useState } from 'react';
import { ModuleKpis } from '../components/ModuleKpis';
import type { ModuleInsights } from '../lib/insights';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bug, ExternalLink } from 'lucide-react';
import { Button, Card, EmptyState } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { rand } from '../lib/plan';
import { hq } from './client';

type Status = 'new' | 'triaging' | 'valid' | 'invalid' | 'duplicate' | 'fixed';
type Severity = 'low' | 'medium' | 'high' | 'critical';

interface Report {
  id: string;
  reference: string;
  reporter_name: string;
  reporter_email: string;
  title: string;
  details: string;
  affected: string | null;
  status: Status;
  severity: Severity | null;
  reward_minor: number | null;
  paid_at: string | null;
  credit_name: string | null;
  note: string | null;
  created_at: string;
  fixed_at: string | null;
}

const statusWords: Record<Status, string> = {
  new: 'New',
  triaging: 'Checking',
  valid: 'Confirmed',
  invalid: 'Not a problem',
  duplicate: 'Already reported',
  fixed: 'Fixed',
};
const statusTone: Record<Status, string> = {
  new: 'bg-sky-100 text-sky-900',
  triaging: 'bg-amber-100 text-amber-900',
  valid: 'bg-red-100 text-red-900',
  invalid: 'bg-slate-100 text-slate-700',
  duplicate: 'bg-slate-100 text-slate-700',
  fixed: 'bg-emerald-100 text-emerald-900',
};
const severityTone: Record<Severity, string> = {
  low: 'bg-slate-200 text-slate-800',
  medium: 'bg-amber-200 text-amber-900',
  high: 'bg-orange-200 text-orange-900',
  critical: 'bg-red-600 text-white',
};
const defaultReward: Record<Severity, number> = {
  low: 100000,
  medium: 500000,
  high: 1500000,
  critical: 4000000,
};
const filters: (Status | 'all')[] = ['all', 'new', 'triaging', 'valid', 'fixed'];
const daysOld = (iso: string) =>
  Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / 86_400_000));

/**
 * Security reports (Sprint 46B, ADR-0132): the bug bounty's inbox. Check,
 * confirm with a severity (which sets the reward), fix, pay; every change
 * emails the researcher. Unanswered reports show how many days they've waited.
 */
export function SecurityReportsPage() {
  const [filter, setFilter] = useState<Status | 'all'>('all');
  const [open, setOpen] = useState<string>();
  const list = useQuery({
    queryKey: ['hq-security-reports', filter],
    queryFn: () =>
      hq<{ data: Report[] }>(
        'GET',
        `security-reports${filter === 'all' ? '' : `?status=${filter}`}`,
      ),
  });
  const reports = list.data?.data ?? [];
  const waiting = reports.filter((r) => r.status === 'new');

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Security reports</h1>
          <p className="max-w-2xl text-sm text-text-muted">
            Reports from researchers through the public security page. Reply within 3 working days:
            every status change emails them. Only admins and owners see these.
          </p>
        </div>
        <a
          href={`${location.protocol}//${location.host.replace(/^hq\./, 'app.')}/security`}
          target="_blank"
          rel="noreferrer"
          className="flex items-center gap-1 text-sm font-semibold text-brand"
        >
          Public page <ExternalLink aria-hidden className="h-3.5 w-3.5" />
        </a>
      </div>
      <ModuleKpis
        module="hq-security-reports"
        load={async () =>
          (await hq<{ data: ModuleInsights }>('GET', 'insights/security-reports')).data
        }
      />
      {waiting.length > 0 ? (
        <p role="status" className="rounded-md bg-sky-50 p-3 text-sm text-sky-900">
          {waiting.length} new {waiting.length === 1 ? 'report waits' : 'reports wait'} for a first
          reply
          {waiting.some((r) => daysOld(r.created_at) >= 3) ? ', and one is past 3 days.' : '.'}
        </p>
      ) : null}
      <div role="tablist" className="flex flex-wrap gap-2">
        {filters.map((f) => (
          <button
            key={f}
            role="tab"
            aria-selected={filter === f}
            onClick={() => setFilter(f)}
            className={`rounded-md px-3 py-1.5 text-sm font-semibold ${filter === f ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {f === 'all' ? 'All' : statusWords[f]}
          </button>
        ))}
      </div>
      {list.data && reports.length === 0 ? (
        <EmptyState icon={Bug} title="No reports" message="Nothing here yet." />
      ) : null}
      <ul className="flex flex-col gap-2">
        {reports.map((r) => (
          <li key={r.id} className="rounded-lg border border-border bg-surface">
            <button
              type="button"
              aria-expanded={open === r.id}
              onClick={() => setOpen(open === r.id ? undefined : r.id)}
              className="flex w-full flex-wrap items-center gap-2 px-4 py-3 text-left text-sm"
            >
              <span className="font-mono text-xs text-text-muted">{r.reference}</span>
              <span className="min-w-0 flex-1 font-semibold">{r.title}</span>
              {r.severity ? (
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-semibold ${severityTone[r.severity]}`}
                >
                  {r.severity.charAt(0).toUpperCase() + r.severity.slice(1)}
                </span>
              ) : null}
              <span
                className={`rounded-full px-2 py-0.5 text-xs font-semibold ${statusTone[r.status]}`}
              >
                {statusWords[r.status]}
              </span>
              {r.reward_minor ? (
                <span className="text-xs text-text-muted">
                  {rand(r.reward_minor)} {r.paid_at ? '· paid' : '· to pay'}
                </span>
              ) : null}
              <span className="text-xs text-text-muted">
                {daysOld(r.created_at) === 0 ? 'today' : `${daysOld(r.created_at)}d ago`}
              </span>
            </button>
            {open === r.id ? <Triage report={r} /> : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

function Triage({ report }: { report: Report }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [status, setStatus] = useState<Status>(report.status);
  const [severity, setSeverity] = useState<Severity | ''>(report.severity ?? '');
  const [reward, setReward] = useState(
    report.reward_minor !== null ? String(report.reward_minor / 100) : '',
  );
  const [note, setNote] = useState('');
  const [paid, setPaid] = useState(report.paid_at !== null);
  const earns = status === 'valid' || status === 'fixed';
  const suggested = severity ? defaultReward[severity] / 100 : undefined;

  async function save() {
    const ok = await form.run(() =>
      hq('PATCH', `security-reports/${report.id}`, {
        status,
        severity: severity || null,
        reward_minor: earns && reward !== '' ? Math.round(Number(reward) * 100) : null,
        note: note || null,
        paid,
      }),
    );
    if (ok) {
      setNote('');
      await queryClient.invalidateQueries({ queryKey: ['hq-security-reports'] });
    }
  }

  return (
    <div className="grid gap-4 border-t border-border p-4 text-sm md:grid-cols-[1fr_18rem]">
      <div className="flex min-w-0 flex-col gap-2">
        <p className="text-xs text-text-muted">
          From {report.reporter_name} · {report.reporter_email}
          {report.credit_name ? ' · happy to be thanked by name' : ' · not to be named'}
        </p>
        {report.affected ? (
          <p>
            <span className="text-text-muted">Where: </span>
            <code className="rounded bg-slate-100 px-1 dark:bg-slate-800">{report.affected}</code>
          </p>
        ) : null}
        <p className="max-h-72 overflow-y-auto rounded-md bg-slate-50 p-3 whitespace-pre-wrap dark:bg-slate-900">
          {report.details}
        </p>
        {report.note ? <p className="text-text-muted">Last told them: {report.note}</p> : null}
      </div>
      <Card title="Answer">
        <div className="flex flex-col gap-2">
          <label className="flex flex-col gap-1">
            Status
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={status}
              onChange={(e) => setStatus(e.target.value as Status)}
            >
              {(Object.keys(statusWords) as Status[]).map((s) => (
                <option key={s} value={s}>
                  {statusWords[s]}
                </option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1">
            How serious
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={severity}
              onChange={(e) => setSeverity(e.target.value as Severity | '')}
            >
              <option value="">Not decided</option>
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
              <option value="critical">Critical</option>
            </select>
          </label>
          {earns ? (
            <label className="flex flex-col gap-1">
              Reward (rand)
              <input
                inputMode="decimal"
                className="min-h-10 rounded-md border border-border bg-surface px-2"
                value={reward}
                placeholder={
                  suggested !== undefined ? `${suggested} (usual)` : 'Choose how serious first'
                }
                onChange={(e) => setReward(e.target.value.replace(/[^0-9.]/g, ''))}
              />
            </label>
          ) : null}
          {earns ? (
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={paid} onChange={(e) => setPaid(e.target.checked)} />
              Reward paid
            </label>
          ) : null}
          <textarea
            aria-label="Message to the researcher (optional)"
            rows={3}
            className="rounded-md border border-border bg-surface p-2"
            placeholder="Message to the researcher (optional)"
            value={note}
            onChange={(e) => setNote(e.target.value)}
          />
          <FormMessage message={form.message} />
          <Button loading={form.busy} onClick={() => void save()}>
            {status !== report.status ? 'Save and email them' : 'Save'}
          </Button>
        </div>
      </Card>
    </div>
  );
}
