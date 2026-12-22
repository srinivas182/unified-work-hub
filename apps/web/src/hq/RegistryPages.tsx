import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../components/ui';
import { field, useSubmit } from '../lib/forms';
import { FormMessage } from '../pages/auth/AuthLayout';
import { hq } from './client';
import { useHqCan } from './hooks';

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

/** Module registry (from manifests) and the templates; industry packs open in the studio. */
export function RegistryPage() {
  const queryClient = useQueryClient();
  const canManage = useHqCan('registry.manage');
  const form = useSubmit();
  const modules = useQuery({
    queryKey: ['hq-modules'],
    queryFn: () => hq<{ data: ModuleInfo[] }>('GET', 'modules'),
  });
  const templates = useQuery({
    queryKey: ['hq-templates'],
    queryFn: () => hq<{ data: Template[] }>('GET', 'templates'),
  });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Modules and templates</h1>
      <Card title="Modules">
        <ul className="flex flex-col divide-y divide-border">
          {(modules.data?.data ?? []).map((m) => (
            <li key={m.key} className="py-2 text-sm">
              <span className="font-semibold">{m.name}</span>{' '}
              <span className="text-xs text-text-muted">
                {m.key} v{m.version} · {m.core ? 'core' : 'optional'} · runs on{' '}
                {m.roles.join(' and ')}
              </span>
              <span className="block text-xs text-text-muted">
                {m.description} {m.permissions} permissions, {m.audit_events} audit events.
              </span>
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
                {t.kind}
                {t.industry ? ` · ${t.industry}` : ''} · v{t.version} · {t.status}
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

/** What HQ staff did. */
export function HqAuditPage() {
  const events = useQuery({
    queryKey: ['hq-audit'],
    queryFn: () => hq<{ data: HqEvent[] }>('GET', 'audit-events'),
  });
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-bold">HQ audit log</h1>
      <Card title="Latest">
        <ul className="flex flex-col divide-y divide-border">
          {(events.data?.data ?? []).map((e) => (
            <li key={e.id} className="py-2 text-sm">
              <span className="font-semibold">{e.staff_name ?? 'System'}</span>{' '}
              <span className="font-mono text-xs">{e.action}</span>
              <span className="block text-xs text-text-muted">
                {new Date(e.occurred_at).toLocaleString('en-ZA')} · {e.subject_type ?? ''}{' '}
                {e.subject_id ?? ''} · {e.ip ?? ''}
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
