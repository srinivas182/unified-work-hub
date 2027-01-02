import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import {
  getJson,
  priorityLabel,
  useAssignable,
  type JobDetail,
  type LinkedJob,
} from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

const input = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm font-normal';

function label(l: LinkedJob): string {
  if (l.kind === 'split') return 'Same request';
  return l.direction === 'out' ? 'Work order we sent' : 'Work order for us';
}

/**
 * Work between companies on a job: the linked jobs (same request, work orders)
 * with their progress, and actions to send a work order or move the job.
 */
/** Sprint 57E: hidden on the job while empty (`tucked`); `start` opens it straight into its form. */
export function JobLinks({
  job,
  onChanged,
  tucked = false,
  start = false,
}: {
  job: JobDetail;
  onChanged: () => void;
  tucked?: boolean;
  start?: boolean;
}) {
  const [mode, setMode] = useState<'none' | 'order' | 'transfer'>(start ? 'order' : 'none');
  const links = useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['job-links', job.id],
    queryFn: async () => (await getJson<{ data: LinkedJob[] }>(`jobs/${job.id}/links`)).data,
  });
  const canOrder = !!job.can.order;
  const canTransfer = !!job.can.transfer;
  if (!links.data?.length && !canOrder && !canTransfer) return null;
  if (tucked && !links.data?.length && mode === 'none') return null;

  return (
    <Card title="Other companies">
      <div className="flex flex-col gap-3">
        {links.data?.length ? (
          <ul className="flex flex-col gap-2">
            {links.data.map((l) => (
              <li
                key={l.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-2 text-sm"
              >
                <span className="flex flex-col">
                  <span className="text-xs text-text-muted">
                    {label(l)} · {l.company}
                  </span>
                  <span className="font-semibold">
                    {l.url ? (
                      <Link to={l.url} className="underline">
                        {l.reference}
                      </Link>
                    ) : (
                      l.reference
                    )}{' '}
                    {l.title}
                  </span>
                  <span className="text-xs text-text-muted">
                    {l.owner ? `${l.owner} · ` : 'Nobody yet · '}
                    {l.due_at
                      ? `due ${new Date(l.due_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}`
                      : 'no due date'}
                  </span>
                </span>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-semibold ${l.status_category === 'done' ? 'bg-green-100 text-success' : l.status_category === 'cancelled' ? 'bg-slate-100 text-text-muted' : 'bg-sky-50 text-text'}`}
                >
                  {l.status}
                </span>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-text-muted">Not linked to other companies’ work.</p>
        )}
        {mode === 'none' ? (
          <div className="flex flex-wrap gap-2">
            {canOrder ? (
              <Button variant="secondary" onClick={() => setMode('order')}>
                Send a work order
              </Button>
            ) : null}
            {canTransfer ? (
              <Button variant="ghost" onClick={() => setMode('transfer')}>
                Move to another company
              </Button>
            ) : null}
          </div>
        ) : mode === 'order' ? (
          <OrderForm
            job={job}
            onDone={() => {
              setMode('none');
              void links.refetch();
              onChanged();
            }}
            onCancel={() => setMode('none')}
          />
        ) : (
          <TransferForm job={job} onCancel={() => setMode('none')} />
        )}
      </div>
    </Card>
  );
}

function OtherCompany({
  job,
  value,
  onChange,
}: {
  job: JobDetail;
  value: string;
  onChange: (v: string) => void;
}) {
  const companies = useCompanies();
  const others = (companies.data?.data ?? []).filter((c) => c.id !== job.company_id);
  return (
    <label className="flex flex-col gap-1 text-sm font-semibold">
      Company
      <select
        name="company_id"
        className={input}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        required
      >
        <option value="">Choose…</option>
        {others.map((c) => (
          <option key={c.id} value={c.id}>
            {c.name}
          </option>
        ))}
      </select>
    </label>
  );
}

function OrderForm({
  job,
  onDone,
  onCancel,
}: {
  job: JobDetail;
  onDone: () => void;
  onCancel: () => void;
}) {
  const form = useSubmit();
  const [company, setCompany] = useState('');

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const due = field(data, 'due_at');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/jobs/{job}/work-orders', {
          params: { path: { job: job.id } },
          body: {
            company_id: company,
            title: field(data, 'title'),
            details: field(data, 'details') || null,
            priority: field(data, 'priority'),
            ...(due ? { due_at: new Date(due).toISOString() } : {}),
          } as never,
        }),
      ),
    );
    if (ok) onDone();
  }

  return (
    <form onSubmit={(e) => void submit(e)} className="grid gap-2 sm:grid-cols-2" noValidate>
      <p className="text-sm text-text-muted sm:col-span-2">
        The other company gets its own job for this part. You see its progress here; they don’t see
        the rest of your job.
      </p>
      <OtherCompany job={job} value={company} onChange={setCompany} />
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Priority
        <select name="priority" className={input} defaultValue="normal">
          {Object.entries(priorityLabel).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </select>
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold sm:col-span-2">
        What do you need them to do?
        <input name="title" className={input} required maxLength={200} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold sm:col-span-2">
        Details (optional)
        <textarea name="details" rows={3} className={`${input} py-2`} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Needed by (optional)
        <input name="due_at" type="datetime-local" className={input} />
      </label>
      <div className="flex items-end gap-2">
        <Button type="submit" loading={form.busy}>
          Send work order
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          Cancel
        </Button>
      </div>
      <div className="sm:col-span-2">
        <FormMessage
          message={form.message ?? form.fieldErrors.company_id ?? form.fieldErrors.title}
        />
      </div>
    </form>
  );
}

function TransferForm({ job, onCancel }: { job: JobDetail; onCancel: () => void }) {
  const form = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [company, setCompany] = useState('');
  const people = useAssignable(company || undefined);

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const owner = field(data, 'owner_id');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/jobs/{job}/transfer', {
          params: { path: { job: job.id } },
          body: {
            company_id: company,
            reason: field(data, 'reason'),
            ...(owner ? { owner_id: owner } : {}),
          } as never,
        }),
      ),
    );
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['jobs'] });
      navigate('/jobs');
    }
  }

  return (
    <form onSubmit={(e) => void submit(e)} className="grid gap-2 sm:grid-cols-2" noValidate>
      <p className="text-sm text-text-muted sm:col-span-2">
        The job moves with its conversation, files and history and gets a number in their series.
        People here who don’t work there stop seeing it.
      </p>
      <OtherCompany job={job} value={company} onChange={setCompany} />
      {people.data ? (
        <label className="flex flex-col gap-1 text-sm font-semibold">
          Give it to (optional)
          <select name="owner_id" className={input} defaultValue="">
            <option value="">Let their supervisors decide</option>
            {people.data.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
      ) : (
        <span />
      )}
      <label className="flex flex-col gap-1 text-sm font-semibold sm:col-span-2">
        Why is it moving?
        <input
          name="reason"
          className={input}
          required
          minLength={3}
          maxLength={500}
          placeholder="For example: it’s the network, not the app"
        />
      </label>
      <div className="flex gap-2 sm:col-span-2">
        <Button type="submit" loading={form.busy}>
          Move it
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          Cancel
        </Button>
      </div>
      <div className="sm:col-span-2">
        <FormMessage
          message={
            form.message ??
            form.fieldErrors.company_id ??
            form.fieldErrors.reason ??
            form.fieldErrors.owner_id
          }
        />
      </div>
    </form>
  );
}
