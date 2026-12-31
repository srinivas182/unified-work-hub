import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { subjectLabel, toMinor, type ApprovalSummary, type SubjectType } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { ApprovalRow } from './ApprovalsPage';

/** Approvals on a job, and asking for one (a quote, a purchase…). */
export function JobApprovals({
  jobId,
  companyId,
  jobTitle,
  canAsk,
  tucked = false,
  start = false,
}: {
  jobId: string;
  companyId: string;
  jobTitle: string;
  canAsk: boolean;
  tucked?: boolean;
  start?: boolean;
}) {
  const queryClient = useQueryClient();
  const [asking, setAsking] = useState(start && canAsk);
  const form = useSubmit();
  const list = useQuery({
    queryKey: ['approvals', 'job', jobId],
    queryFn: () => getJson<{ data: ApprovalSummary[] }>(`approvals?show=all&job_id=${jobId}`),
  });

  async function ask(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const amount = toMinor(String(data.get('amount') ?? ''));
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/approvals', {
          body: {
            company_id: companyId,
            job_id: jobId,
            subject_type: String(data.get('subject_type')) as SubjectType,
            title: String(data.get('title')),
            amount,
            details: String(data.get('details') ?? '') || null,
          } as never,
        }),
      ),
    );
    if (ok) {
      setAsking(false);
      void queryClient.invalidateQueries({ queryKey: ['approvals'] });
      void queryClient.invalidateQueries({ queryKey: ['job', jobId] });
    }
  }

  if (tucked && (list.data?.data.length ?? 0) === 0 && !asking) return null;
  return (
    <Card title="Approvals">
      <div className="flex flex-col gap-3 text-sm">
        {list.data?.data.length === 0 && !asking ? (
          <p className="text-text-muted">No approvals on this job.</p>
        ) : null}
        <ul className="flex flex-col gap-2">
          {list.data?.data.map((a) => (
            <ApprovalRow key={a.id} a={a} />
          ))}
        </ul>
        {asking ? (
          <form onSubmit={(e) => void ask(e)} className="flex flex-col gap-3">
            <div className="flex flex-col gap-1.5">
              <label htmlFor="subject_type" className="text-sm font-semibold">
                What needs approval?
              </label>
              <select
                id="subject_type"
                name="subject_type"
                defaultValue="quote"
                className="min-h-11 rounded-md border border-border bg-surface px-3"
              >
                {Object.entries(subjectLabel)
                  .filter(([k]) => k !== 'timesheet' && k !== 'payroll')
                  .map(([k, v]) => (
                    <option key={k} value={k}>
                      {v}
                    </option>
                  ))}
              </select>
            </div>
            <Field
              label="Title"
              name="title"
              required
              defaultValue={`Quote: ${jobTitle}`}
              error={form.fieldErrors.title}
            />
            <Field
              label="Amount (rand)"
              name="amount"
              inputMode="decimal"
              placeholder="185 000"
              hint="Leave empty if there’s no amount."
              error={form.fieldErrors.amount}
            />
            <div className="flex flex-col gap-1.5">
              <label htmlFor="details" className="text-sm font-semibold">
                Details for the approver
              </label>
              <textarea
                id="details"
                name="details"
                rows={3}
                className="rounded-md border border-border bg-surface p-2"
              />
            </div>
            <FormMessage message={form.message} />
            <div className="flex gap-2">
              <Button type="submit" loading={form.busy}>
                Ask for approval
              </Button>
              <Button type="button" variant="ghost" onClick={() => setAsking(false)}>
                Cancel
              </Button>
            </div>
          </form>
        ) : canAsk ? (
          <Button variant="secondary" onClick={() => setAsking(true)}>
            Ask for approval
          </Button>
        ) : null}
      </div>
    </Card>
  );
}
