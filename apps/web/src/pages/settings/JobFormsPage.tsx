import { useState } from 'react';
import { ClipboardList as ClipboardListIcon } from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import {
  fieldTypeLabel,
  useJobTypes,
  type CustomField,
  type CustomFieldType,
  type JobType,
} from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

function keyFrom(label: string, used: string[]): string {
  const base =
    label
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '_')
      .replace(/^_+|_+$/g, '')
      .replace(/^(\d)/, 'f_$1')
      .slice(0, 36) || 'field';
  let key = base;
  for (let i = 2; used.includes(key); i++) key = `${base}_${i}`;
  return key;
}

/** Job forms: the extra fields each job type asks for (site, quote amount, policy number…). */
export function JobFormsPage() {
  const companies = useCompanies();
  const [company, setCompany] = useState('');
  const companyId = company || companies.data?.data[0]?.id || '';
  const types = useJobTypes(companyId);

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Job forms</h1>
      <p className="text-sm text-text-muted">
        Add the details your team fills in for each kind of job. Fields show when a job is created
        and on the job page, and workflows can use them (for example “if the quote amount is at
        least R100 000”).
      </p>
      <label className="flex items-center gap-2 text-sm">
        <span className="font-semibold">Company</span>
        <select value={companyId} onChange={(e) => setCompany(e.target.value)} className={input}>
          {companies.data?.data.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
      </label>
      {types.data?.length === 0 ? (
        <EmptyState
          icon={ClipboardListIcon}
          title="No job types"
          message="Job types appear here once they exist."
        />
      ) : null}
      {types.data?.map((t) => (
        <TypeFields key={t.id} type={t} companyId={companyId} />
      ))}
    </div>
  );
}

function TypeFields({ type, companyId }: { type: JobType; companyId: string }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [fields, setFields] = useState<CustomField[]>(type.fields ?? []);
  const saved = new Set((type.fields ?? []).map((f) => f.key));
  // New fields take their short name from the label; saved ones keep theirs so workflows don't break.
  const set = (i: number, patch: Partial<CustomField>) =>
    setFields((all) =>
      all.map((f, j) => {
        if (j !== i) return f;
        const next = { ...f, ...patch };
        if (patch.label !== undefined && !saved.has(f.key))
          next.key = keyFrom(
            patch.label,
            all.filter((_, k) => k !== i).map((x) => x.key),
          );
        return next;
      }),
    );

  async function save() {
    const ok = await form.run(async () =>
      unwrap(
        await api.PUT('/job-types/{type}', {
          params: { path: { type: type.id } },
          body: {
            name: type.name,
            statuses: type.statuses,
            default_status: type.default_status,
            fields,
          } as never,
        }),
      ),
    );
    if (ok) void queryClient.invalidateQueries({ queryKey: ['job-types', companyId] });
  }

  return (
    <Card title={`${type.name}${type.company_id ? '' : ' (every company)'}`}>
      <div className="flex flex-col gap-2">
        {fields.length === 0 ? (
          <p className="text-sm text-text-muted">No extra fields yet.</p>
        ) : null}
        {fields.map((f, i) => (
          <div
            key={f.key}
            className="grid gap-2 rounded-md border border-border p-2 sm:grid-cols-[2fr_1fr_auto_auto]"
          >
            <input
              aria-label="Field name"
              className={input}
              value={f.label}
              onChange={(e) => set(i, { label: e.target.value })}
            />
            <select
              aria-label="Kind"
              className={input}
              value={f.type}
              onChange={(e) =>
                set(i, {
                  type: e.target.value as CustomFieldType,
                  options: e.target.value === 'select' ? (f.options ?? ['Option 1']) : undefined,
                })
              }
            >
              {Object.entries(fieldTypeLabel).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
            <label className="flex items-center gap-1 text-sm">
              <input
                type="checkbox"
                checked={f.required}
                onChange={(e) => set(i, { required: e.target.checked })}
              />{' '}
              Needed
            </label>
            <button
              type="button"
              className="text-sm underline"
              onClick={() => setFields((all) => all.filter((_, j) => j !== i))}
            >
              Remove
            </button>
            {f.type === 'select' ? (
              <input
                aria-label="Options"
                className={`${input} sm:col-span-4`}
                defaultValue={(f.options ?? []).join(', ')}
                onBlur={(e) =>
                  set(i, {
                    options: e.target.value
                      .split(',')
                      .map((o) => o.trim())
                      .filter(Boolean),
                  })
                }
                placeholder="Options, separated by commas"
              />
            ) : null}
          </div>
        ))}
        <FormMessage message={form.message} />
        <div className="flex gap-2">
          <Button
            type="button"
            variant="secondary"
            onClick={() =>
              setFields((all) => [
                ...all,
                {
                  key: keyFrom(
                    'New field',
                    all.map((x) => x.key),
                  ),
                  label: 'New field',
                  type: 'text',
                  required: false,
                },
              ])
            }
          >
            Add a field
          </Button>
          <Button type="button" onClick={() => void save()} loading={form.busy}>
            Save
          </Button>
        </div>
        <p className="text-xs text-text-muted">
          The short name of a field is set when you add it and stays the same, so workflows keep
          working if you rename the label.
        </p>
      </div>
    </Card>
  );
}
