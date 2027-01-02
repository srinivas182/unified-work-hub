import { useState, type FormEvent } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Button } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { subjectLabel, type SubjectType } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

interface QuickInfo {
  title: string;
  subject_type: SubjectType;
  amount_text: string;
  details: string | null;
  requested_by: string | null;
  approver: string | null;
  step_name: string | null;
  step: number;
  steps_total: number;
  requested_at: string;
}

/** Behind the email link: approve or reject without signing in. */
export function QuickApprovePage() {
  const { token = '' } = useParams();
  const form = useSubmit();
  const [done, setDone] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState(false);
  const info = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['approve', token],
    queryFn: async () => (await getJson<{ data: QuickInfo }>(`approve/${token}`)).data,
    retry: false,
  });

  async function decide(decision: 'approve' | 'reject', e?: FormEvent<HTMLFormElement>) {
    e?.preventDefault();
    const comment = e ? String(new FormData(e.currentTarget).get('comment') ?? '') : null;
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/approve/{token}', {
          params: { path: { token } },
          body: { decision, comment } as never,
        }),
      ),
    );
    if (result) setDone(decision);
  }

  const shell = (children: React.ReactNode) => (
    <main className="mx-auto flex min-h-screen max-w-xl flex-col gap-4 p-4">{children}</main>
  );
  if (info.error)
    return shell(
      <p role="alert">
        {(info.error as { detail?: string }).detail ?? 'This approval link isn’t valid.'}
      </p>,
    );
  if (!info.data) return shell(<p className="text-text-muted">Loading…</p>);
  const d = info.data;
  if (done)
    return shell(
      <p role="status" className="text-lg">
        {done === 'approve'
          ? `Approved. Thank you, ${d.approver ?? ''}.`
          : 'Rejected. We’ve let them know why.'}
      </p>,
    );

  return shell(
    <>
      <p className="text-sm text-text-muted">
        {subjectLabel[d.subject_type]} · step {d.step} of {d.steps_total}
        {d.step_name ? `: ${d.step_name}` : ''}
      </p>
      <h1 className="text-2xl font-bold">{d.title}</h1>
      {d.amount_text ? <p className="text-2xl font-semibold">{d.amount_text}</p> : null}
      <p className="text-sm">
        {d.requested_by} asked on {new Date(d.requested_at).toLocaleString('en-ZA')}.
      </p>
      {d.details ? (
        <p className="whitespace-pre-wrap rounded-md border border-border bg-surface p-3 text-sm">
          {d.details}
        </p>
      ) : null}
      <FormMessage message={form.message} />
      {rejecting ? (
        <form onSubmit={(e) => void decide('reject', e)} className="flex flex-col gap-2">
          <label htmlFor="comment" className="text-sm font-semibold">
            Why not? (they’ll see this)
          </label>
          <textarea
            id="comment"
            name="comment"
            required
            rows={3}
            className="rounded-md border border-border bg-surface p-2"
          />
          <div className="flex gap-2">
            <Button type="submit" variant="danger" loading={form.busy}>
              Reject
            </Button>
            <Button type="button" variant="ghost" onClick={() => setRejecting(false)}>
              Back
            </Button>
          </div>
        </form>
      ) : (
        <div className="flex gap-2">
          <Button onClick={() => void decide('approve')} loading={form.busy}>
            Approve
          </Button>
          <Button variant="secondary" onClick={() => setRejecting(true)}>
            Reject
          </Button>
        </div>
      )}
    </>,
  );
}
