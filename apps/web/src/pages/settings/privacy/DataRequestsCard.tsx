import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../../components/ui';
import { api, unwrap } from '../../../lib/api';
import { useSubmit } from '../../../lib/forms';
import { getJson } from '../../../lib/jobs';
import { useCan } from '../../../lib/permissions';
import { shortDate, type PrivacyRequest } from '../../../lib/privacy';
import { FormMessage } from '../../auth/AuthLayout';

/**
 * Requests to delete data, for the owners (Sprint 31D). Each shows the days
 * left; approving says plainly what happens; declining needs a reason the
 * person will read.
 */
export function DataRequestsCard() {
  const allowed = useCan('identity.privacy.manage');
  const queryClient = useQueryClient();
  const requests = useQuery({
    queryKey: ['privacy-requests'],
    queryFn: async () => (await getJson<{ data: PrivacyRequest[] }>('privacy-requests')).data,
    enabled: allowed,
  });
  const list = requests.data ?? [];
  // Shown at the top of People only when there is something; owners also get an email.
  if (!allowed || list.length === 0) return null;
  const waiting = list.filter((r) => r.status === 'waiting');
  const answered = list.filter((r) => r.status !== 'waiting').slice(0, 5);

  return (
    <Card
      title={
        waiting.length > 0
          ? `Requests to delete data (${waiting.length} waiting)`
          : 'Requests to delete data'
      }
    >
      <ul className="flex flex-col gap-3">
        {waiting.map((r) => (
          <WaitingRequest
            key={r.id}
            request={r}
            onDone={() => void queryClient.invalidateQueries({ queryKey: ['privacy-requests'] })}
          />
        ))}
        {answered.map((r) => (
          <li
            key={r.id}
            className="flex items-center justify-between gap-3 text-sm text-text-muted"
          >
            <span>
              {r.person} · asked {shortDate(r.created_at)}
            </span>
            <span>
              {r.status === 'done' ? '✓ Deleted' : '✕ Declined'} {shortDate(r.decided_at)}
            </span>
          </li>
        ))}
      </ul>
    </Card>
  );
}

function daysLeft(dueOn: string | null): number {
  if (!dueOn) return 0;
  return Math.max(0, Math.ceil((new Date(dueOn).getTime() - Date.now()) / 86_400_000));
}

function WaitingRequest({ request, onDone }: { request: PrivacyRequest; onDone: () => void }) {
  const [mode, setMode] = useState<'idle' | 'approve' | 'decline'>('idle');
  const [reason, setReason] = useState('');
  const form = useSubmit();
  const left = daysLeft(request.due_on);

  async function approve() {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/privacy-requests/{privacyRequest}/approve', {
          params: { path: { privacyRequest: request.id } },
        }),
      ),
    );
    if (ok) onDone();
  }
  async function decline() {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/privacy-requests/{privacyRequest}/decline', {
          params: { path: { privacyRequest: request.id } },
          body: { reason } as never,
        }),
      ),
    );
    if (ok) onDone();
  }

  return (
    <li className="flex flex-col gap-2 rounded-md border border-border p-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="font-semibold">{request.person}</p>
        <span
          className={`rounded-full px-2.5 py-1 text-xs font-semibold ${left <= 7 ? 'bg-red-100 text-danger' : 'bg-amber-100 text-warning'}`}
        >
          <span aria-hidden>{left <= 7 ? '! ' : '⏳ '}</span>
          {left === 0 ? 'Answer today' : `${left} days left`}
        </span>
      </div>
      <p className="text-text-muted">
        Asked {shortDate(request.created_at)}
        {request.note ? ` · “${request.note}”` : ''}
      </p>
      {mode === 'approve' ? (
        <div className="flex flex-col gap-2 rounded-md bg-red-50 p-3">
          <p>
            {request.person} leaves the workspace, and their chat messages and other personal
            details are removed. Staff, leave and audit records the law makes you keep stay, and
            they’re told which. This can’t be undone.
          </p>
          <div className="flex gap-2">
            <Button variant="danger" onClick={() => void approve()} disabled={form.busy}>
              {form.busy ? 'Deleting…' : 'Delete their data'}
            </Button>
            <Button variant="ghost" onClick={() => setMode('idle')}>
              Back
            </Button>
          </div>
        </div>
      ) : mode === 'decline' ? (
        <div className="flex flex-col gap-2">
          <label className="flex flex-col gap-1.5">
            <span className="font-semibold">Why not yet? {request.person} will read this.</span>
            <textarea
              rows={2}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              placeholder="For example: we’re still paying your final salary; we’ll delete it next month."
              className="rounded-md border border-border bg-surface p-2"
            />
          </label>
          {form.fieldErrors.reason ? (
            <p role="alert" className="text-xs font-semibold text-danger">
              {form.fieldErrors.reason}
            </p>
          ) : null}
          <div className="flex gap-2">
            <Button variant="secondary" onClick={() => void decline()} disabled={form.busy}>
              Send answer
            </Button>
            <Button variant="ghost" onClick={() => setMode('idle')}>
              Back
            </Button>
          </div>
        </div>
      ) : (
        <div className="flex gap-2">
          <Button variant="danger" onClick={() => setMode('approve')}>
            Delete their data…
          </Button>
          <Button variant="ghost" onClick={() => setMode('decline')}>
            Not yet…
          </Button>
        </div>
      )}
      <FormMessage message={form.message} />
    </li>
  );
}
