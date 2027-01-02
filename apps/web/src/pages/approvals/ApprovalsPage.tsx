import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { BadgeCheck as BadgeCheckIcon } from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import {
  sourceLink,
  statusText,
  subjectLabel,
  type ApprovalDetail,
  type ApprovalStatus,
  type ApprovalSummary,
} from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { LoadError, Loading } from '../../components/PageState';

const tabs = [
  { key: 'waiting', label: 'Waiting for me' },
  { key: 'mine', label: 'I asked' },
  { key: 'all', label: 'All' },
] as const;

const tone: Record<ApprovalStatus, string> = {
  pending: 'bg-amber-100 text-warning',
  approved: 'bg-green-100 text-success',
  rejected: 'bg-red-100 text-danger',
  cancelled: 'bg-slate-100 text-text-muted',
};
const icon: Record<ApprovalStatus, string> = {
  pending: '…',
  approved: '✓',
  rejected: '✕',
  cancelled: '–',
};

export function ApprovalStatusBadge({ status }: { status: ApprovalStatus }) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${tone[status]}`}
    >
      <span aria-hidden>{icon[status]}</span>
      {statusText[status]}
    </span>
  );
}

export function ApprovalRow({ a }: { a: ApprovalSummary }) {
  return (
    <li>
      <Link
        to={`/approvals/${a.id}`}
        className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-surface p-3 hover:border-brand"
      >
        <span className="flex flex-col">
          <span className="font-semibold">
            {a.title}{' '}
            {a.amount_text ? <span className="font-normal">· {a.amount_text}</span> : null}
          </span>
          <span className="text-xs text-text-muted">
            {subjectLabel[a.subject_type]} · asked by {a.requested_by.name ?? 'someone'} ·{' '}
            {new Date(a.created_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}
            {a.status === 'pending' && a.step_name
              ? ` · step ${a.step + 1} of ${a.steps_total}: ${a.step_name}`
              : ''}
          </span>
        </span>
        <span className="flex items-center gap-2">
          {a.waiting_for_me ? (
            <span className="rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-on-primary">
              Your turn
            </span>
          ) : null}
          <ApprovalStatusBadge status={a.status} />
        </span>
      </Link>
    </li>
  );
}

/** Approvals: what's waiting for me, what I asked for, and everything I can see. */
export function ApprovalsPage() {
  const [show, setShow] = useState<(typeof tabs)[number]['key']>('waiting');
  const list = useQuery({
    queryKey: ['approvals', show],
    queryFn: () =>
      getJson<{ data: ApprovalSummary[]; waiting_count: number }>(`approvals?show=${show}`),
  });

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Approvals</h1>
      <ModuleKpis module="approvals" />
      <div role="tablist" aria-label="Which approvals" className="flex gap-2">
        {tabs.map((t) => (
          <button
            key={t.key}
            role="tab"
            aria-selected={show === t.key}
            onClick={() => setShow(t.key)}
            className={`min-h-11 rounded-md px-3 text-sm font-semibold ${show === t.key ? 'bg-brand text-brand-contrast' : 'border border-border bg-surface'}`}
          >
            {t.label}
            {t.key === 'waiting' && list.data && show === 'waiting' && list.data.waiting_count > 0
              ? ` (${list.data.waiting_count})`
              : ''}
          </button>
        ))}
      </div>
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={BadgeCheckIcon}
          title={show === 'waiting' ? 'Nothing waiting for you' : 'No approvals yet'}
          message={
            show === 'waiting'
              ? 'When someone needs your approval, it shows here. You also get it by email, and on WhatsApp if your cell number is confirmed.'
              : 'Ask for approval from a job: quotes, purchases, expenses and more.'
          }
        />
      ) : null}
      <ul className="flex flex-col gap-2">
        {list.data?.data.map((a) => (
          <ApprovalRow key={a.id} a={a} />
        ))}
      </ul>
    </div>
  );
}

const channelText = { app: 'in the app', email: 'from email', whatsapp: 'on WhatsApp' } as const;

/** One approval: the steps, who decided what, and your answer. */
export function ApprovalDetailPage() {
  const { id = '' } = useParams();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const form = useSubmit();
  const [rejecting, setRejecting] = useState(false);
  const detail = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['approval', id],
    queryFn: async () => (await getJson<{ data: ApprovalDetail }>(`approvals/${id}`)).data,
  });
  const a = detail.data;
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['approval', id] });
    void queryClient.invalidateQueries({ queryKey: ['approvals'] });
  };

  async function decide(decision: 'approve' | 'reject', comment?: string) {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/approvals/{approval}/decide', {
          params: { path: { approval: id } },
          body: { decision, comment: comment ?? null } as never,
        }),
      ),
    );
    if (ok) {
      setRejecting(false);
      refresh();
    }
  }

  async function cancel() {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/approvals/{approval}/cancel', { params: { path: { approval: id } } }),
      ),
    );
    if (ok) refresh();
  }

  if (!a && detail.error)
    return (
      <LoadError
        error={detail.error}
        onRetry={() => detail.refetch()}
        notFound="That approval doesn’t exist or you can’t see it."
      />
    );
  if (!a) return <Loading />;

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <button className="self-start text-sm underline" onClick={() => navigate('/approvals')}>
        ← Approvals
      </button>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <p className="text-sm text-text-muted">{subjectLabel[a.subject_type]}</p>
          <h1 className="text-2xl font-bold">{a.title}</h1>
          {a.amount_text ? <p className="text-xl font-semibold">{a.amount_text}</p> : null}
        </div>
        <ApprovalStatusBadge status={a.status} />
      </div>
      <Card>
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
          <dt className="text-text-muted">Asked by</dt>
          <dd>{a.requested_by.name}</dd>
          <dt className="text-text-muted">When</dt>
          <dd>{new Date(a.created_at).toLocaleString('en-ZA')}</dd>
          {a.job ? (
            <>
              <dt className="text-text-muted">Job</dt>
              <dd>
                <Link className="underline" to={`/jobs/${a.job.id}`}>
                  {a.job.reference}: {a.job.title}
                </Link>
              </dd>
            </>
          ) : null}
        </dl>
        {a.details ? <p className="mt-3 whitespace-pre-wrap text-sm">{a.details}</p> : null}
        {sourceLink(a.source) ? (
          <Link
            className="mt-3 inline-block text-sm font-medium text-primary underline"
            to={sourceLink(a.source)!.to}
          >
            {sourceLink(a.source)!.label}
          </Link>
        ) : null}
      </Card>

      <Card title="Steps">
        <ol className="flex flex-col gap-3">
          {a.steps.map((s, i) => (
            <li key={i} className="flex gap-3">
              <span
                aria-hidden
                className={`mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold ${
                  s.state === 'approved'
                    ? 'bg-green-100 text-success'
                    : s.state === 'rejected'
                      ? 'bg-red-100 text-danger'
                      : s.state === 'waiting'
                        ? 'bg-amber-100 text-warning'
                        : 'bg-slate-100 text-text-muted'
                }`}
              >
                {s.state === 'approved' ? '✓' : s.state === 'rejected' ? '✕' : i + 1}
              </span>
              <div className="flex flex-col gap-1 text-sm">
                <span className="font-semibold">
                  {s.name}
                  <span className="font-normal text-text-muted">
                    {' '}
                    ·{' '}
                    {s.state === 'waiting'
                      ? 'waiting'
                      : s.state === 'later'
                        ? 'next'
                        : s.state === 'approved'
                          ? 'approved'
                          : 'not approved'}
                    {s.mode === 'all' && s.people.length > 1 ? ' · everyone must approve' : ''}
                  </span>
                </span>
                <ul>
                  {s.people.map((p) => (
                    <li key={p.id + String(p.escalated_to)}>
                      {p.name}
                      {p.escalated_to ? ' (brought in: it waited too long)' : ''}:{' '}
                      {p.status === 'waiting'
                        ? 'not answered yet'
                        : p.status === 'skipped'
                          ? 'not needed'
                          : `${p.status === 'approved' ? 'approved' : 'rejected'}${p.channel ? ` ${channelText[p.channel]}` : ''}`}
                      {p.comment ? <q className="ml-1 text-text-muted">{p.comment}</q> : null}
                    </li>
                  ))}
                </ul>
              </div>
            </li>
          ))}
        </ol>
      </Card>

      <FormMessage message={form.message} />
      {a.waiting_for_me && !rejecting ? (
        <div className="flex flex-wrap gap-2">
          <Button onClick={() => void decide('approve')} loading={form.busy}>
            Approve
          </Button>
          <Button variant="secondary" onClick={() => setRejecting(true)}>
            Reject
          </Button>
        </div>
      ) : null}
      {rejecting ? (
        <form
          className="flex flex-col gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            void decide('reject', String(new FormData(e.currentTarget).get('comment') ?? ''));
          }}
        >
          <label htmlFor="reject-comment" className="text-sm font-semibold">
            Why not? (they’ll see this)
          </label>
          <textarea
            id="reject-comment"
            name="comment"
            required
            rows={3}
            className="rounded-md border border-border bg-surface p-2 text-sm"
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
      ) : null}
      {a.can_cancel ? (
        <Button variant="ghost" className="self-start" onClick={() => void cancel()}>
          Cancel this request
        </Button>
      ) : null}
    </div>
  );
}
