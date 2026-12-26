import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
  Briefcase,
  CheckCircle2,
  CircleAlert,
  Download,
  FileSpreadsheet,
  Lock,
  Upload,
  UserPlus,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { can, memberCompanies } from '../../lib/permissions';
import { sendForm } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

type Kind = 'staff' | 'clients' | 'jobs';

interface Row {
  row: number;
  status: string;
  message: string;
  [key: string]: unknown;
}

interface Result {
  rows: Row[];
  saved: boolean;
  unused_columns?: string[];
  errors: number;
  ready?: number;
  invited?: number;
  added?: number;
  new?: number;
  added_to_company?: number;
}

interface Kit {
  title: string;
  icon: LucideIcon;
  path: string;
  permission: string;
  headings: string;
  template: string;
  example: string;
  needsCompany: boolean;
  label: (r: Row) => string;
  done: (r: Result) => string;
}

const kits: Record<Kind, Kit> = {
  staff: {
    title: 'Staff',
    icon: UserPlus,
    path: 'invitations/import',
    permission: 'identity.invitation.create',
    headings: 'Email or Cell, and optionally Company and Role.',
    template: 'Email,Cell,Company,Role\n',
    example: 'thandi@company.co.za,,Ekasi iT Solutions,Staff\n,082 555 1234,Julocode,Supervisor\n',
    needsCompany: false,
    label: (r) =>
      `${String(r.contact ?? '')}${r.company ? ` · ${String(r.company)}` : ''}${r.role ? ` · ${String(r.role)}` : ''}`,
    done: (r) => `${r.invited ?? 0} invited`,
  },
  clients: {
    title: 'Clients',
    icon: Users,
    path: 'clients/import',
    permission: 'clients.client.manage',
    headings: 'Name, and Email or Cell. Company is optional.',
    template: 'Name,Email,Cell,Company\n',
    example: 'Soweto Primary,office@sowetoprimary.co.za,,Ekasi iT Solutions\n',
    needsCompany: false,
    label: (r) => `${String(r.name ?? '')}${r.contact ? ` · ${String(r.contact)}` : ''}`,
    done: (r) => `${(r.new ?? 0) + (r.added_to_company ?? 0)} added`,
  },
  jobs: {
    title: 'Open jobs',
    icon: Briefcase,
    path: 'jobs/import',
    permission: 'work.job.assign',
    headings:
      'Title, and optionally Details, Client, Client email, Client cell, Who, Status, Priority, Due date, Type and Reference.',
    template:
      'Title,Details,Client,Client email,Client cell,Who,Status,Priority,Due date,Type,Reference\n',
    example:
      'Wi-Fi for Soweto Primary,Two access points,Soweto Primary,office@sowetoprimary.co.za,,Sipho Dlamini,In progress,Urgent,2027-01-31,,EK-1042\n',
    needsCompany: true,
    label: (r) => `${String(r.title ?? '')}${r.who ? ` · ${String(r.who)}` : ''}`,
    done: (r) => `${r.added ?? 0} jobs added`,
  },
};

/**
 * Settings → Bring your data in (Sprint 48B, ADR-0140): staff, clients and open jobs from
 * spreadsheets. Every row is checked and shown before anything is added; only the good
 * rows go in. Real lists wait until the workspace's hosting safeguards are confirmed.
 */
export function ImportCentrePage() {
  const me = useMe();
  const [kind, setKind] = useState<Kind>('staff');
  const stage = me.data?.workspace?.stage ?? 'live';
  const visible = (Object.keys(kits) as Kind[]).filter((k) => can(me.data, kits[k].permission));

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4 p-4">
      <header className="flex flex-col gap-1">
        <h1 className="flex items-center gap-2 text-2xl font-semibold">
          <FileSpreadsheet aria-hidden className="h-6 w-6 text-brand" /> Bring your data in
        </h1>
        <p className="text-text-muted">
          Move your staff, clients and open jobs over from spreadsheets. Save each one as CSV from
          Excel or Google Sheets. We check every row first.
        </p>
      </header>
      {stage === 'setup' ? (
        <div
          role="status"
          className="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
        >
          <Lock aria-hidden className="mt-0.5 h-5 w-5 shrink-0" />
          <p>
            <strong>Real lists come in once we confirm the hosting safeguards</strong> for your
            workspace (privacy law, POPIA). Until then, add a few made-up people and jobs by hand to
            try things out. We’ll tell you when it’s ready.
          </p>
        </div>
      ) : null}
      <div role="tablist" aria-label="What to bring in" className="grid gap-2 sm:grid-cols-3">
        {visible.map((k, i) => {
          const Icon = kits[k].icon;
          return (
            <button
              key={k}
              role="tab"
              type="button"
              aria-selected={kind === k}
              onClick={() => setKind(k)}
              className={`flex min-h-14 items-center gap-3 rounded-lg border p-3 text-left ${
                kind === k ? 'border-brand bg-brand/5' : 'border-border bg-surface'
              }`}
            >
              <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand/10 text-sm font-semibold text-brand">
                {i + 1}
              </span>
              <Icon aria-hidden className="h-5 w-5 text-text-muted" />
              <span className="font-semibold">{kits[k].title}</span>
            </button>
          );
        })}
      </div>
      {visible.includes(kind) ? (
        <ImportPanel key={kind} kind={kind} locked={stage === 'setup'} />
      ) : null}
    </div>
  );
}

function ImportPanel({ kind, locked }: { kind: Kind; locked: boolean }) {
  const kit = kits[kind];
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = memberCompanies(me.data);
  const [file, setFile] = useState<File | null>(null);
  const [company, setCompany] = useState(kit.needsCompany ? (companies[0]?.id ?? '') : '');
  const [role, setRole] = useState('staff');
  const [result, setResult] = useState<Result | null>(null);
  const form = useSubmit();

  function template() {
    const blob = new Blob(['\uFEFF' + kit.template + kit.example], { type: 'text/csv' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${kind}-template.csv`;
    a.click();
    URL.revokeObjectURL(a.href);
  }

  async function send(save: boolean) {
    if (!file) return;
    const body = new FormData();
    body.append('file', file);
    if (company) body.append('company_id', company);
    if (kind === 'staff') body.append('role', role);
    if (save) body.append('save', '1');
    const r = await form.run(async () => sendForm<{ data: Result }>(kit.path, body));
    if (r) {
      setResult(r.data);
      if (r.data.saved) await queryClient.invalidateQueries();
    }
  }

  const ok = result?.rows.filter((r) => r.status !== 'error').length ?? 0;
  const bad = result?.errors ?? 0;
  const total = ok + bad;

  return (
    <Card title={`Import ${kit.title.toLowerCase()}`}>
      <div className="flex flex-col gap-4 text-sm">
        <p className="text-text-muted">
          The first row needs headings: {kit.headings}{' '}
          <button type="button" className="font-semibold text-brand underline" onClick={template}>
            <Download aria-hidden className="mr-1 inline h-3.5 w-3.5" />
            Download a template
          </button>
        </p>
        <div className="grid gap-3 sm:grid-cols-3">
          <label className="flex flex-col gap-1">
            Spreadsheet (CSV)
            <input
              type="file"
              accept=".csv,text/csv"
              className="text-sm"
              onChange={(e) => {
                setFile(e.target.files?.[0] ?? null);
                setResult(null);
              }}
            />
          </label>
          <label className="flex flex-col gap-1">
            {kit.needsCompany ? 'Company' : 'Company (unless the file says)'}
            <select
              className="min-h-10 rounded-md border border-border bg-surface px-2"
              value={company}
              onChange={(e) => setCompany(e.target.value)}
            >
              {kit.needsCompany ? null : <option value="">Choose for each row</option>}
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </label>
          {kind === 'staff' ? (
            <label className="flex flex-col gap-1">
              Role (unless the file says)
              <select
                className="min-h-10 rounded-md border border-border bg-surface px-2"
                value={role}
                onChange={(e) => setRole(e.target.value)}
              >
                {['staff', 'supervisor', 'job_lead', 'finance', 'hr', 'company_admin'].map((r) => (
                  <option key={r} value={r}>
                    {r === 'job_lead'
                      ? 'Job lead'
                      : r === 'company_admin'
                        ? 'Company admin'
                        : r === 'hr'
                          ? 'HR'
                          : r[0]!.toUpperCase() + r.slice(1)}
                  </option>
                ))}
              </select>
            </label>
          ) : null}
        </div>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="secondary"
            disabled={!file || locked}
            loading={form.busy && !result}
            onClick={() => void send(false)}
          >
            <Upload aria-hidden className="h-4 w-4" /> Check the file
          </Button>
        </div>
        <FormMessage message={form.message} />

        {result ? (
          <section aria-label="Check results" className="flex flex-col gap-3">
            <div className="grid grid-cols-3 gap-2">
              <Tile
                label={result.saved ? 'Done' : 'Ready'}
                value={result.saved ? kit.done(result) : String(ok)}
                tone="good"
              />
              <Tile label="Need fixing" value={String(bad)} tone={bad > 0 ? 'bad' : 'muted'} />
              <Tile label="Rows" value={String(total)} tone="muted" />
            </div>
            {total > 0 ? (
              <div
                role="img"
                aria-label={`${ok} of ${total} rows ready`}
                className="flex h-2 gap-0.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
              >
                <div
                  className="h-full rounded-full bg-emerald-500"
                  style={{ width: `${(ok / total) * 100}%` }}
                />
                <div
                  className="h-full rounded-full bg-red-400"
                  style={{ width: `${(bad / total) * 100}%` }}
                />
              </div>
            ) : null}
            {result.unused_columns && result.unused_columns.length > 0 ? (
              <p className="rounded-md bg-amber-50 p-2 text-xs text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                Not used: {result.unused_columns.map((c) => `“${c}”`).join(', ')}. Rename a heading
                to one of the names above if it should come in.
              </p>
            ) : null}
            <ul className="flex max-h-96 flex-col divide-y divide-border overflow-auto rounded-md border border-border">
              {result.rows.map((r) => (
                <li key={r.row} className="flex items-start gap-2 px-3 py-2">
                  {r.status === 'error' ? (
                    <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                  ) : (
                    <CheckCircle2
                      aria-hidden
                      className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"
                    />
                  )}
                  <span className="w-12 shrink-0 text-xs text-text-muted">Row {r.row}</span>
                  <span className="flex-1">
                    <span className="font-medium">{kit.label(r) || '—'}</span>
                    <span
                      className={`block text-xs ${r.status === 'error' ? 'text-red-700 dark:text-red-300' : 'text-text-muted'}`}
                    >
                      {r.message}
                    </span>
                  </span>
                </li>
              ))}
            </ul>
            {!result.saved && ok > 0 ? (
              <Button className="self-start" loading={form.busy} onClick={() => void send(true)}>
                Import {ok} {ok === 1 ? 'row' : 'rows'}
                {bad > 0 ? ', skip the rest' : ''}
              </Button>
            ) : null}
          </section>
        ) : null}
      </div>
    </Card>
  );
}

function Tile({
  label,
  value,
  tone,
}: {
  label: string;
  value: string;
  tone: 'good' | 'bad' | 'muted';
}) {
  const color =
    tone === 'good'
      ? 'text-emerald-700 dark:text-emerald-300'
      : tone === 'bad'
        ? 'text-red-700 dark:text-red-300'
        : 'text-text';
  return (
    <div className="rounded-md border border-border p-3">
      <p className="text-xs text-text-muted">{label}</p>
      <p className={`text-xl font-semibold ${color}`}>{value}</p>
    </div>
  );
}
