import { useState } from 'react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';
import { useHqCan } from './hooks';
import { auditWords, plain } from './words';

interface ModuleInfo {
  key: string;
  name: string;
  description: string;
  version: string;
  core: boolean;
  roles: string[];
  permissions: number;
  audit_events: number;
}
interface Template {
  id: string;
  key: string;
  name: string;
  kind: string;
  industry: string | null;
  status: string;
  version: number;
}
interface HqEvent {
  id: string;
  staff_name: string | null;
  action: string;
  subject_type: string | null;
  subject_id: string | null;
  occurred_at: string;
  ip: string | null;
}

const kindWords: Record<string, string> = {
  'industry-pack': 'Industry pack',
  workflow: 'Workflow',
  form: 'Form',
  report: 'Report',
};

/** Module registry (from manifests) and the templates; industry packs open in the studio. */
export function RegistryPage() {
  const queryClient = useQueryClient();
  const canManage = useHqCan('registry.manage');
  const form = useSubmit();
  const modules = useQuery({
    queryKey: ['hq-modules'],
    queryFn: () => hq<{ data: ModuleInfo[] }>('GET', 'modules'),
  });
  const [find, setFind] = useState('');
  const templates = useQuery({
    queryKey: ['hq-templates'],
    queryFn: () => hq<{ data: Template[] }>('GET', 'templates'),
  });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <header>
        <h1 className="text-2xl font-bold">Modules and templates</h1>
        <p className="text-sm text-text-muted">
          The parts of the product customers use. Core parts are always on; the rest each company
          can switch on in its settings.
        </p>
      </header>
      <Card title="Modules">
        <input
          type="search"
          aria-label="Search modules"
          placeholder="Search modules…"
          value={find}
          onChange={(e) => setFind(e.target.value)}
          className="mb-3 min-h-10 w-full rounded-md border border-border bg-surface px-3 text-sm sm:w-72"
        />
        <ul className="grid gap-3 sm:grid-cols-2">
          {(modules.data?.data ?? [])
            .filter((m) =>
              `${m.name} ${m.description}`.toLowerCase().includes(find.trim().toLowerCase()),
            )
            .map((m) => (
              <li key={m.key} className="rounded-lg border border-border p-3 text-sm">
                <span className="flex items-center gap-2 font-semibold">
                  {m.name}
                  <span
                    className={`rounded-full px-2 text-xs font-normal ${m.core ? 'bg-brand/10 text-brand' : 'bg-slate-100 text-text-muted'}`}
                  >
                    {m.core ? 'Always on' : 'Optional'}
                  </span>
                </span>
                <span className="mt-1 block text-text-muted">{plain(m.description)}</span>
              </li>
            ))}
        </ul>
      </Card>
      <Card title="Templates">
        {(templates.data?.data ?? []).length === 0 ? (
          <p className="text-sm text-text-muted">
            None yet. Register an industry pack, then open it in the studio.
          </p>
        ) : null}
        <ul className="flex flex-col divide-y divide-border">
          {(templates.data?.data ?? []).map((t) => (
            <li key={t.id} className="py-2 text-sm">
              {t.kind === 'industry-pack' ? (
                <Link to={`/registry/templates/${t.key}`} className="font-semibold underline">
                  {t.name}
                </Link>
              ) : (
                t.name
              )}{' '}
              <span className="text-xs text-text-muted">
                {kindWords[t.kind] ?? t.kind}
                {t.industry ? ` · ${t.industry}` : ''} ·{' '}
                {t.status === 'published' ? 'Live' : 'Draft'}
              </span>
            </li>
          ))}
        </ul>
        {canManage ? (
          <form
            className="mt-4 grid gap-3 sm:grid-cols-2"
            noValidate
            onSubmit={async (event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              const ok = await form.run(() =>
                hq('PUT', 'templates', {
                  key: field(data, 'key'),
                  name: field(data, 'name'),
                  kind: field(data, 'kind'),
                  industry: field(data, 'industry') || null,
                  status: 'draft',
                  requires_modules: [],
                }),
              );
              if (ok) await queryClient.invalidateQueries({ queryKey: ['hq-templates'] });
            }}
          >
            <div className="sm:col-span-2">
              <FormMessage message={form.message} />
            </div>
            <Field
              name="key"
              label="Key"
              hint="e.g. it-services"
              required
              error={form.fieldErrors.key}
            />
            <Field name="name" label="Name" required error={form.fieldErrors.name} />
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              Kind
              <select
                name="kind"
                className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
              >
                <option value="industry-pack">Industry pack</option>
                <option value="workflow">Workflow</option>
                <option value="form">Form</option>
                <option value="report">Report</option>
              </select>
            </label>
            <Field name="industry" label="Industry (optional)" />
            <Button type="submit" loading={form.busy} className="self-start">
              Register
            </Button>
          </form>
        ) : null}
      </Card>
    </div>
  );
}

/** What HQ staff did, in plain sentences. */
export function HqAuditPage() {
  const events = useQuery({
    queryKey: ['hq-audit'],
    queryFn: () => hq<{ data: HqEvent[] }>('GET', 'audit-events'),
  });
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <header>
        <h1 className="text-2xl font-bold">HQ audit log</h1>
        <p className="text-sm text-text-muted">Everything HQ staff did, newest first.</p>
      </header>
      <Card title="Latest">
        {(events.data?.data ?? []).length === 0 ? (
          <p className="text-sm text-text-muted">Nothing yet.</p>
        ) : null}
        <ul className="flex flex-col divide-y divide-border">
          {(events.data?.data ?? []).map((e) => (
            <li key={e.id} className="flex flex-wrap items-baseline gap-x-3 py-2 text-sm">
              <span>
                <span className="font-semibold">{e.staff_name ?? 'The system'}</span>:{' '}
                {auditWords(e.action)}
              </span>
              <span className="text-xs text-text-muted sm:ml-auto">
                {new Date(e.occurred_at).toLocaleString('en-ZA', {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                })}
                {e.ip ? ` · from ${e.ip}` : ''}
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
