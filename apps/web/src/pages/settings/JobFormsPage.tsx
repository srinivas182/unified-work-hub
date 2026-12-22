import { useState } from 'react';
import {
  AlignLeft,
  ArrowDown,
  ArrowUp,
  AtSign,
  Banknote,
  CalendarDays,
  ClipboardList as ClipboardListIcon,
  Eye,
  GripVertical,
  Hash,
  ListChecks,
  Phone,
  ToggleLeft,
  Trash2,
  Type,
  type LucideIcon,
} from 'lucide-react';
import { CustomFieldInputs } from '../../components/CustomFieldsForm';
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
    <div className="mx-auto flex max-w-6xl flex-col gap-4">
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

  const [dragging, setDragging] = useState<number | null>(null);
  const [over, setOver] = useState<number | null>(null);

  function add(t: CustomFieldType, at = fields.length) {
    setFields((all) => {
      const label = fieldTypeLabel[t];
      const field: CustomField = {
        key: keyFrom(
          label,
          all.map((x) => x.key),
        ),
        label,
        type: t,
        required: false,
        options: t === 'select' ? ['Option 1', 'Option 2'] : undefined,
      };
      return [...all.slice(0, at), field, ...all.slice(at)];
    });
  }

  function moveField(from: number, to: number) {
    setFields((all) => {
      const next = [...all];
      const [f] = next.splice(from, 1);
      next.splice(to > from ? to - 1 : to, 0, f as CustomField);
      return next;
    });
  }

  return (
    <Card title={`${type.name}${type.company_id ? '' : ' (every company)'}`}>
      <div className="grid gap-4 lg:grid-cols-[11rem_1fr_1fr]">
        <div>
          <p className="mb-2 text-xs font-semibold tracking-wide text-text-muted uppercase">
            Drag in a field
          </p>
          <div className="flex flex-wrap gap-1.5 lg:flex-col">
            {(Object.keys(fieldTypeLabel) as CustomFieldType[]).map((t) => {
              const Icon = fieldIcon[t];
              return (
                <button
                  key={t}
                  type="button"
                  draggable
                  onDragStart={(e) => e.dataTransfer.setData('text/field-type', t)}
                  onClick={() => add(t)}
                  aria-label={`Add a ${fieldTypeLabel[t].toLowerCase()} field`}
                  className="flex min-h-9 cursor-grab items-center gap-2 rounded-lg border border-border bg-surface px-2.5 text-left text-sm hover:border-brand"
                >
                  <Icon aria-hidden className="h-4 w-4 text-brand" />
                  {fieldTypeLabel[t]}
                </button>
              );
            })}
          </div>
        </div>

        <div
          className={`flex min-h-40 flex-col gap-2 rounded-xl border-2 border-dashed p-2 ${over === fields.length ? 'border-brand bg-brand/5' : 'border-border'}`}
          onDragOver={(e) => {
            e.preventDefault();
            if (dragging === null && over === null) setOver(fields.length);
          }}
          onDragLeave={() => setOver(null)}
          onDrop={(e) => {
            const t = e.dataTransfer.getData('text/field-type') as CustomFieldType;
            if (t && over !== null) add(t, over);
            else if (dragging !== null && over !== null) moveField(dragging, over);
            setDragging(null);
            setOver(null);
          }}
        >
          <p className="px-1 text-xs font-semibold tracking-wide text-text-muted uppercase">
            The form, in order
          </p>
          {fields.length === 0 ? (
            <p className="p-4 text-center text-sm text-text-muted">
              Drag a field here, or click one on the left.
            </p>
          ) : null}
          {fields.map((f, i) => (
            <div
              key={f.key}
              draggable
              onDragStart={() => setDragging(i)}
              onDragOver={(e) => {
                e.preventDefault();
                e.stopPropagation();
                if (over !== i) setOver(i);
              }}
              className={`flex flex-col gap-2 rounded-lg border bg-surface p-2 ${over === i ? 'border-t-4 border-t-brand' : 'border-border'} ${dragging === i ? 'opacity-50' : ''}`}
            >
              <div className="flex items-center gap-2">
                <GripVertical
                  aria-hidden
                  className="h-4 w-4 shrink-0 cursor-grab text-text-muted"
                />
                <input
                  aria-label="Field name"
                  className={`${input} min-w-0 flex-1`}
                  value={f.label}
                  onChange={(e) => set(i, { label: e.target.value })}
                />
                <button
                  type="button"
                  aria-label={`Move ${f.label} up`}
                  disabled={i === 0}
                  onClick={() => moveField(i, i - 1)}
                  className="p-1 disabled:opacity-30"
                >
                  <ArrowUp aria-hidden className="h-4 w-4" />
                </button>
                <button
                  type="button"
                  aria-label={`Move ${f.label} down`}
                  disabled={i === fields.length - 1}
                  onClick={() => moveField(i, i + 2)}
                  className="p-1 disabled:opacity-30"
                >
                  <ArrowDown aria-hidden className="h-4 w-4" />
                </button>
                <button
                  type="button"
                  aria-label={`Remove ${f.label}`}
                  onClick={() => setFields((all) => all.filter((_, j) => j !== i))}
                  className="p-1 text-danger"
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </button>
              </div>
              <div className="flex flex-wrap items-center gap-2 pl-6">
                <select
                  aria-label="Kind"
                  className={input}
                  value={f.type}
                  onChange={(e) =>
                    set(i, {
                      type: e.target.value as CustomFieldType,
                      options:
                        e.target.value === 'select' ? (f.options ?? ['Option 1']) : undefined,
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
              </div>
              {f.type === 'select' ? (
                <input
                  aria-label="Options"
                  className={`${input} ml-6`}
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
        </div>

        <div className="rounded-xl bg-background p-3">
          <p className="mb-2 flex items-center gap-1.5 text-xs font-semibold tracking-wide text-text-muted uppercase">
            <Eye aria-hidden className="h-3.5 w-3.5" /> What your team sees
          </p>
          <div
            className="rounded-lg border border-border bg-surface p-3"
            aria-label="Preview"
            role="group"
          >
            <p className="mb-2 font-semibold">New {type.name.toLowerCase()}</p>
            <label className="mb-2 flex flex-col gap-1 text-sm">
              <span className="font-semibold">Title</span>
              <input disabled className={input} placeholder="e.g. Wi-Fi down at reception" />
            </label>
            {fields.length > 0 ? <CustomFieldInputs fields={fields} values={{}} /> : null}
          </div>
        </div>
      </div>
      <div className="mt-3 flex flex-wrap items-center gap-2">
        <FormMessage message={form.message} />
        <Button type="button" onClick={() => void save()} loading={form.busy}>
          Save the form
        </Button>
        <p className="text-xs text-text-muted">
          The short name of a field is set when you add it and stays the same, so workflows keep
          working if you rename the label.
        </p>
      </div>
    </Card>
  );
}

const fieldIcon: Record<CustomFieldType, LucideIcon> = {
  text: Type,
  long_text: AlignLeft,
  number: Hash,
  money: Banknote,
  date: CalendarDays,
  select: ListChecks,
  checkbox: ToggleLeft,
  phone: Phone,
  email: AtSign,
};
