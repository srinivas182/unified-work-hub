import { createElement, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import {
  categoryLabel,
  formatDue,
  priorityLabel,
  splitMentions,
  useAssignable,
  useJobTypes,
  type JobDetail,
  type Priority,
} from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { useLiveChannel } from '../../lib/realtime';
import { useCan } from '../../lib/permissions';
import { JobApprovals } from '../approvals/JobApprovals';
import { JobVisits } from '../calendar/JobVisits';
import { JobTimeTarget } from '../targets/JobTimeTarget';
import { JobWorkflowRuns } from '../workflows/JobWorkflowRuns';
import { JobFields } from './JobFields';
import { JobLinks } from './JobLinks';
import { JobTime } from '../time/JobTime';
import { JobCost } from '../time/JobCost';
import { JobParts } from '../stock/JobParts';
import { JobKeyDates } from './JobKeyDates';
import { JobSite } from '../site/JobSite';
import { JobRepair } from '../property/JobRepair';
import { JobStops } from '../delivery/JobStops';
import { FieldVisits } from '../field/FieldVisits';
import { JobDevices } from '../devices/JobDevices';
import { moduleOn } from '../../lib/modules';
import { companiesWhere } from '../../lib/permissions';
import { JobDriveFiles } from './JobDriveFiles';
import { TicketPanel } from '../desk/TicketPanel';
import {
  Archive,
  ArrowRightLeft,
  BadgeCheck,
  CalendarPlus,
  ChevronDown,
  ChevronRight,
  CircleCheck,
  Eye,
  EyeOff,
  FileText,
  Flag,
  GanttChart,
  ListPlus,
  Mail,
  MapPin,
  MessageSquare,
  PenLine,
  Share2,
  UserRound,
  type LucideIcon,
} from 'lucide-react';
import { JobChecklist } from './JobChecklist';
import { JobDocuments } from '../documents/JobDocuments';
import { LoadError, Loading } from '../../components/PageState';

const selectClass = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

const when = (iso: unknown) =>
  new Date(String(iso)).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' });

const activityText: Record<string, (d: Record<string, unknown>) => string> = {
  created: () => 'created it',
  status: (d) => `moved it to ${String(d.to ?? '')}`,
  owner: (d) => (d.to ? `gave it to ${String(d.to)}` : 'took the owner off'),
  updated: (d) =>
    `changed ${(d.fields as string[] | undefined)?.map((f) => f.replace('_at', '').replace('_', ' ')).join(', ') ?? 'details'}`,
  comment: () => 'commented',
  attachment: (d) => `added ${String(d.name ?? 'a file')}`,
  shared: (d) => `shared it with ${String(d.name ?? d.invited ?? 'a guest')}`,
  unshared: (d) => `stopped sharing it with ${String(d.name ?? 'a guest')}`,
  archived: () => 'archived it',
  email_received: (d) => `got a new email: ${String(d.subject ?? '')}`,
  whatsapp_received: (d) => `got a new WhatsApp: ${String(d.subject ?? '')}`,
  visit_booked: (d) => `booked a site visit for ${when(d.starts_at)}`,
  visit_moved: (d) => `moved the site visit to ${when(d.starts_at)}`,
  visit_cancelled: () => 'cancelled the site visit',
  meeting_booked: (d) => `booked a meeting for ${when(d.starts_at)}`,
  meeting_moved: (d) => `moved the meeting to ${when(d.starts_at)}`,
  meeting_cancelled: () => 'cancelled the meeting',
  document_sent: (d) => `sent “${String(d.title ?? '')}” for signing`,
  document_signed: (d) => `got “${String(d.title ?? '')}” signed by everyone`,
  approval_requested: (d) =>
    `asked for approval: ${String(d.title ?? '')}${d.amount ? ` (${String(d.amount)})` : ''}`,
  approval_approved: (d) =>
    `${String(d.title ?? '')} was approved by ${String(d.by ?? 'someone')}${d.channel === 'whatsapp' ? ' on WhatsApp' : d.channel === 'email' ? ' from email' : ''}`,
  approval_rejected: (d) =>
    `${String(d.title ?? '')} was not approved by ${String(d.by ?? 'someone')}`,
  approval_escalated: (d) =>
    `${String(d.title ?? '')} waited too long for approval, so more people were asked`,
  time_target_escalated: (d) =>
    `escalated it (over its time target): told ${Array.isArray(d.to) ? (d.to as string[]).join(', ') : 'the next people'}`,
  restored: () => 'restored it',
  work_order_sent: (d) =>
    `sent a work order to ${String(d.company ?? 'another company')} (${String(d.reference ?? '')})`,
  work_order_done: (d) =>
    `${String(d.company ?? 'The other company')} finished work order ${String(d.reference ?? '')}`,
  work_order_cancelled: (d) =>
    `${String(d.company ?? 'The other company')} cancelled work order ${String(d.reference ?? '')}`,
  transferred: (d) =>
    `moved it from ${String(d.from ?? 'another company')} to ${String(d.to ?? '')}${d.was ? ` (was ${String(d.was)})` : ''}: ${String(d.reason ?? '')}`,
};

/** One job: details, conversation, files, sharing and history. */
export function JobPage() {
  const { jobId = '' } = useParams();
  const me = useMe();
  const queryClient = useQueryClient();
  const action = useSubmit();
  const key = ['job', jobId];
  const job = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: key,
    queryFn: async () =>
      (
        unwrap(await api.GET('/jobs/{job}', { params: { path: { job: jobId } } })) as unknown as {
          data: JobDetail;
        }
      ).data,
  });
  const j = job.data;
  useLiveChannel(
    jobId ? `job.${jobId}` : null,
    'job.changed',
    () => void queryClient.invalidateQueries({ queryKey: key }),
  );
  const types = useJobTypes(j?.company_id);
  const canSchedule = useCan('calendar.event.view', j?.company_id);
  const canAsk = useCan('approvals.request.create', j?.company_id);
  const canSeeApprovals = useCan('approvals.request.view', j?.company_id) || canAsk;
  const canSeeDocs = useCan('documents.document.view', j?.company_id);
  const canMakeDocs = useCan('documents.document.manage', j?.company_id);
  const people = useAssignable(j?.can.assign ? j.company_id : undefined);
  const [opened, setOpened] = useState<string[]>([]);
  const [tab, setTab] = useState<'talk' | 'history'>('talk');
  const [sharing, setSharing] = useState(false);

  if (!j)
    return job.error ? (
      <LoadError
        error={job.error}
        onRetry={() => job.refetch()}
        notFound="This job doesn’t exist or you can’t see it."
      />
    ) : (
      <Loading />
    );
  const statuses = types.data?.find((t) => t.id === j.job_type_id)?.statuses ?? [
    { key: j.status, name: j.status_name, category: j.status_category },
  ];

  async function patch(body: Record<string, unknown>) {
    const result = await action.run(async () =>
      unwrap(
        await api.PATCH('/jobs/{job}', { params: { path: { job: jobId } }, body: body as never }),
      ),
    );
    if (result) {
      queryClient.setQueryData(key, (result as unknown as { data: JobDetail }).data);
      await queryClient.invalidateQueries({ queryKey: ['jobs'] });
    }
  }

  const refresh = () => void queryClient.invalidateQueries({ queryKey: key });
  const fieldVisits = moduleOn(me.data, 'field', j.company_id);
  // Sprint 57E: optional sections stay out of the way until they have something in them.
  const adds: { key: string; label: string; icon: LucideIcon; show: boolean }[] = [
    { key: 'dates', label: 'Key date', icon: CalendarPlus, show: j.can.update },
    {
      key: 'links',
      label: 'Work order to another company',
      icon: ArrowRightLeft,
      show: !!(j.can.order || j.can.transfer),
    },
    { key: 'approvals', label: 'Ask for approval', icon: BadgeCheck, show: canAsk },
    {
      key: 'visits',
      label: 'Book a visit or meeting',
      icon: MapPin,
      show: canSchedule && !fieldVisits,
    },
    { key: 'documents', label: 'Add a document', icon: FileText, show: canMakeDocs },
  ].filter((x) => x.show);
  const open = (k: string) => setOpened((o) => (o.includes(k) ? o : [...o, k]));
  const isOpen = (k: string) => opened.includes(k);

  return (
    <div className="mx-auto flex w-full flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 flex-1">
          <p className="flex items-center gap-1 text-sm text-text-muted">
            <Link to="/jobs" className="hover:underline">
              All jobs
            </Link>
            <ChevronRight aria-hidden className="h-3.5 w-3.5" />
            <span className="font-mono font-semibold text-text">{j.reference}</span>
          </p>
          {j.can.edit ? (
            // A textarea that grows with the title, so a long title wraps on a phone instead of being cut off.
            <textarea
              aria-label="Title"
              rows={1}
              maxLength={200}
              className="field-sizing-content w-full resize-none rounded-md border border-transparent bg-transparent text-2xl font-bold hover:border-border focus:border-border"
              defaultValue={j.title}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  e.currentTarget.blur();
                }
              }}
              onBlur={(e) => {
                const v = e.currentTarget.value.trim();
                if (v && v !== j.title) void patch({ title: v });
              }}
            />
          ) : (
            <h1 className="text-2xl font-bold break-words">{j.title}</h1>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          {j.can.share ? (
            <Button
              type="button"
              variant="secondary"
              onClick={() => {
                setSharing(true);
                document
                  .getElementById('job-sharing')
                  ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
              }}
            >
              <Share2 aria-hidden className="h-4 w-4" /> Share
            </Button>
          ) : null}
          {j.can.archive ? (
            <Button
              type="button"
              variant="secondary"
              onClick={() =>
                void action
                  .run(async () =>
                    unwrap(
                      await api.POST(j.archived ? '/jobs/{job}/restore' : '/jobs/{job}/archive', {
                        params: { path: { job: jobId } },
                      }),
                    ),
                  )
                  .then(refresh)
              }
            >
              <Archive aria-hidden className="h-4 w-4" /> {j.archived ? 'Restore' : 'Archive'}
            </Button>
          ) : null}
        </div>
      </div>

      <div className="grid items-start gap-6 lg:grid-cols-[1fr_20rem]">
        <div className="flex min-w-0 flex-col gap-4">
          <JobTimeTarget jobId={j.id} />
          <SummaryStrip subject="job" id={j.id} />
          <TicketPanel jobId={j.id} />
          {j.project || (j.project_jobs ?? 0) > 0 || j.can.update ? (
            <Link
              to={`/jobs/${j.project?.id ?? j.id}/timeline`}
              className="inline-flex items-center gap-1.5 self-start text-sm font-medium text-brand underline"
            >
              <GanttChart aria-hidden className="h-4 w-4" />
              {j.project
                ? `Part of ${j.project.reference}: ${j.project.title}. See the timeline`
                : (j.project_jobs ?? 0) > 0
                  ? `Project of ${j.project_jobs} jobs. See the timeline`
                  : 'Plan this as a project on a timeline'}
            </Link>
          ) : null}
          <FormMessage message={action.message} />
          {j.source?.module === 'inbox' ? (
            <Link to={`/inbox/${j.source.id}`} className="text-sm underline">
              From an email: {j.source.label}
            </Link>
          ) : null}
          {j.description ? (
            <Card title="Description">
              <p className="whitespace-pre-wrap text-sm">{j.description}</p>
            </Card>
          ) : null}
          <JobChecklist job={j} queryKey={key} />
          <JobTime job={j} />
          {moduleOn(me.data, 'site', j.company_id) ? <JobSite job={j} /> : null}
          {moduleOn(me.data, 'property', j.company_id) ? <JobRepair job={j} /> : null}
          {fieldVisits ? <FieldVisits job={j} /> : null}
          {moduleOn(me.data, 'delivery', j.company_id) ? <JobStops job={j} /> : null}
          {moduleOn(me.data, 'devices', j.company_id) ? <JobDevices job={j} /> : null}
          {moduleOn(me.data, 'stock', j.company_id) ? <JobParts job={j} /> : null}
          {moduleOn(me.data, 'drives', j.company_id) ? (
            <JobDriveFiles
              jobId={j.id}
              canManage={companiesWhere(me.data, 'drives.copies.manage').includes(j.company_id)}
            />
          ) : null}
          <JobCost job={j} />
          <JobFields
            jobId={j.id}
            fields={types.data?.find((t) => t.id === j.job_type_id)?.fields ?? []}
            values={
              (j as unknown as { custom_fields?: Record<string, unknown> }).custom_fields ?? {}
            }
            canEdit={j.can.edit}
            onSaved={refresh}
          />
          {adds.length > 0 ? (
            <div role="group" aria-label="Add to this job" className="flex flex-wrap gap-2">
              {adds
                .filter((x) => !isOpen(x.key))
                .map((x) => (
                  <button
                    key={x.key}
                    type="button"
                    onClick={() => open(x.key)}
                    className="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-md border border-dashed border-border bg-surface px-3 text-sm hover:border-brand hover:text-brand"
                  >
                    {createElement(x.icon, { 'aria-hidden': true, className: 'h-4 w-4' })} {x.label}
                  </button>
                ))}
            </div>
          ) : null}
          <JobKeyDates
            key={`dates-${isOpen('dates')}`}
            job={j}
            canChange={j.can.update}
            tucked={!isOpen('dates')}
            start={isOpen('dates')}
          />
          <JobLinks
            key={`links-${isOpen('links')}`}
            job={j}
            onChanged={refresh}
            tucked={!isOpen('links')}
            start={isOpen('links')}
          />
          {canSeeApprovals ? (
            <JobApprovals
              key={`approvals-${isOpen('approvals')}`}
              jobId={j.id}
              companyId={j.company_id}
              jobTitle={j.title}
              canAsk={canAsk}
              tucked={!isOpen('approvals')}
              start={isOpen('approvals')}
            />
          ) : null}
          {canSchedule && !fieldVisits ? (
            <JobVisits
              key={`visits-${isOpen('visits')}`}
              jobId={j.id}
              companyId={j.company_id}
              tucked={!isOpen('visits')}
              start={isOpen('visits')}
            />
          ) : null}
          {canSeeDocs ? (
            <JobDocuments
              key={`documents-${isOpen('documents')}`}
              jobId={j.id}
              companyId={j.company_id}
              canManage={canMakeDocs}
              tucked={!isOpen('documents')}
              start={isOpen('documents')}
            />
          ) : null}
          <JobWorkflowRuns jobId={j.id} />
          <section className="rounded-lg border border-border bg-surface p-4 shadow-sm">
            <div
              role="tablist"
              aria-label="Activity"
              className="mb-4 flex gap-4 border-b border-border"
            >
              {(
                [
                  ['talk', 'Conversation', MessageSquare],
                  ['history', 'History', PenLine],
                ] as const
              ).map(([k, label, icon]) => (
                <button
                  key={k}
                  type="button"
                  role="tab"
                  aria-selected={tab === k}
                  onClick={() => setTab(k)}
                  className={`-mb-px inline-flex cursor-pointer items-center gap-1.5 border-b-2 pb-2 text-sm ${tab === k ? 'border-brand font-semibold' : 'border-transparent text-text-muted hover:text-text'}`}
                >
                  {createElement(icon, { 'aria-hidden': true, className: 'h-4 w-4' })} {label}
                  {k === 'talk' && j.comments.length > 0 ? (
                    <span className="rounded-full bg-background px-1.5 text-xs">
                      {j.comments.length}
                    </span>
                  ) : null}
                </button>
              ))}
            </div>
            {tab === 'talk' ? (
              <Conversation job={j} onChanged={refresh} bare />
            ) : (
              <History items={j.activity} />
            )}
          </section>
        </div>

        <aside className="flex flex-col gap-4">
          <section
            aria-labelledby="job-details"
            className="rounded-lg border border-border bg-surface p-4 shadow-sm"
          >
            <h2 id="job-details" className="mb-1 text-sm font-semibold">
              Details
            </h2>
            <dl className="divide-y divide-border text-sm">
              <Row label="Status">
                {j.can.update ? (
                  <select
                    aria-label="Status"
                    className={`${valueClass} ${statusTone[j.status_category] ?? ''}`}
                    value={j.status}
                    onChange={(e) => void patch({ status: e.currentTarget.value })}
                  >
                    {statuses.map((s) => (
                      <option key={s.key} value={s.key}>
                        {s.name === categoryLabel[s.category]
                          ? s.name
                          : `${s.name} (${categoryLabel[s.category]})`}
                      </option>
                    ))}
                  </select>
                ) : (
                  j.status_name
                )}
              </Row>
              <Row label="Owner">
                {j.can.assign && people.data ? (
                  <select
                    aria-label="Owner"
                    className={valueClass}
                    value={j.owner?.id ?? ''}
                    onChange={(e) => void patch({ owner_id: e.currentTarget.value || null })}
                  >
                    <option value="">Nobody yet</option>
                    {people.data.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name}
                      </option>
                    ))}
                  </select>
                ) : (
                  (j.owner?.name ?? 'Nobody yet')
                )}
              </Row>
              <Row label="Priority">
                {j.can.edit ? (
                  <select
                    aria-label="Priority"
                    className={`${valueClass} ${j.priority === 'urgent' || j.priority === 'high' ? 'text-danger' : ''}`}
                    value={j.priority}
                    onChange={(e) => void patch({ priority: e.currentTarget.value as Priority })}
                  >
                    {Object.entries(priorityLabel).map(([k, v]) => (
                      <option key={k} value={k}>
                        {v}
                      </option>
                    ))}
                  </select>
                ) : (
                  priorityLabel[j.priority]
                )}
              </Row>
              <Row label="Due">
                {j.can.update ? (
                  <input
                    aria-label="Due"
                    type="datetime-local"
                    className={`${valueClass} ${j.overdue ? 'text-danger' : ''}`}
                    defaultValue={j.due_at ? j.due_at.slice(0, 16) : ''}
                    onBlur={(e) => {
                      const v = e.currentTarget.value;
                      void patch({ due_at: v ? new Date(v).toISOString() : null });
                    }}
                  />
                ) : (
                  <span className={j.overdue ? 'font-semibold text-danger' : ''}>
                    {formatDue(j.due_at)}
                  </span>
                )}
              </Row>
              <Row label="Created by">
                <span className="px-2">{j.created_by?.name ?? '–'}</span>
              </Row>
              <Row label="Watching">
                <button
                  type="button"
                  className={`${valueClass} inline-flex items-center gap-1.5 text-left`}
                  onClick={() =>
                    void api
                      .PUT('/jobs/{job}/watch', {
                        params: { path: { job: jobId } },
                        body: { watching: !j.watching },
                      })
                      .then(refresh)
                  }
                >
                  {createElement(j.watching ? Eye : EyeOff, {
                    'aria-hidden': true,
                    className: 'h-4 w-4',
                  })}
                  {j.watching ? 'Yes · stop watching' : 'No · watch'}
                </button>
              </Row>
            </dl>
          </section>
          {j.can.share ? (
            <Sharing job={j} onChanged={refresh} open={sharing} setOpen={setSharing} />
          ) : null}
        </aside>
      </div>
    </div>
  );
}

const valueClass =
  'min-h-9 w-full cursor-pointer rounded-md border border-transparent bg-transparent px-2 text-sm font-semibold hover:border-border';
const statusTone: Record<string, string> = { done: 'text-success', in_progress: 'text-brand' };

/** One line of the Details panel: the label on the left, the value (or its control) on the right. */
function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex items-center gap-2 py-1.5">
      <dt className="w-24 shrink-0 text-text-muted">{label}</dt>
      <dd className="min-w-0 flex-1">{children}</dd>
    </div>
  );
}

const historyIcon: Record<string, LucideIcon> = {
  created: PenLine,
  status: CircleCheck,
  owner: UserRound,
  updated: PenLine,
  comment: MessageSquare,
  shared: Share2,
  unshared: Share2,
  email_received: Mail,
  whatsapp_received: MessageSquare,
  approval_requested: BadgeCheck,
  approval_approved: BadgeCheck,
  approval_rejected: BadgeCheck,
  time_target_escalated: Flag,
  work_order_sent: ArrowRightLeft,
  transferred: ArrowRightLeft,
  document_sent: FileText,
  document_signed: FileText,
};
/** "site.snags.signed" → "signed the snag list": plain words for events from other modules. */
const moduleWords: Record<string, string> = {
  'key_date.added': 'added a key date',
  'key_date.done': 'marked a key date done',
  'site.snags.signed': 'the client signed off the snag list',
  'site.snag.fixed': 'fixed a snag',
  'site.snag.added': 'added a snag',
  'site.variation.approved': 'a variation was approved',
  'site.variation.sent': 'sent a variation to the client',
  'site.log.added': 'added to the site log',
  'compliance.check.failed': 'a safety check failed',
};
function plainType(type: string): string {
  if (moduleWords[type]) return moduleWords[type];
  const parts = type.replaceAll('_', ' ').split('.');
  const verb = parts.length > 1 ? parts.pop() : '';
  return `${verb} ${parts.slice(-1)[0] ?? ''}`.trim();
}

const taskWords: Record<string, string> = {
  task_added: 'added a task',
  task_done: 'finished a task',
  task_reopened: 'opened a task again',
  task_removed: 'removed a task',
  task_changed: 'changed a task',
};

function dayLabel(iso: string): string {
  const d = new Date(iso);
  const today = new Date();
  const y = new Date(today.getTime() - 86_400_000);
  if (d.toDateString() === today.toDateString()) return 'Today';
  if (d.toDateString() === y.toDateString()) return 'Yesterday';
  return d.toLocaleDateString('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });
}

/** The job's history as a timeline by day, newest first, older entries folded (Sprint 57E). */
function History({ items }: { items: JobDetail['activity'] }) {
  const [all, setAll] = useState(false);
  if (items.length === 0) return <p className="text-sm text-text-muted">Nothing yet.</p>;
  const shown = all ? items : items.slice(0, 8);
  return (
    <div>
      <ol className="flex flex-col">
        {shown.map((a, i) => {
          const day = dayLabel(a.occurred_at);
          const head = i === 0 || dayLabel(shown[i - 1]!.occurred_at) !== day;
          const text = activityText[a.type]?.(a.data) ?? taskWords[a.type] ?? plainType(a.type);
          const taskTitle =
            a.type.startsWith('task_') && a.data.title ? ` “${String(a.data.title)}”` : '';
          return (
            <li key={`${a.occurred_at}-${i}`}>
              {head ? (
                <p className="mt-2 mb-1 text-[11px] font-semibold tracking-wider text-text-muted uppercase">
                  {day}
                </p>
              ) : null}
              <div className="flex gap-3 py-1.5">
                <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand/10 text-brand">
                  {createElement(
                    historyIcon[a.type] ?? (a.type.startsWith('task_') ? ListPlus : PenLine),
                    {
                      'aria-hidden': true,
                      className: 'h-3.5 w-3.5',
                    },
                  )}
                </span>
                <span className="min-w-0 text-sm">
                  <span className="font-semibold">{a.actor ?? 'The system'}</span> {text}
                  {taskTitle}
                  <span className="block text-xs text-text-muted">
                    {new Date(a.occurred_at).toLocaleTimeString('en-ZA', {
                      hour: '2-digit',
                      minute: '2-digit',
                    })}
                  </span>
                </span>
              </div>
            </li>
          );
        })}
      </ol>
      {items.length > 8 ? (
        <button
          type="button"
          onClick={() => setAll((x) => !x)}
          className="mt-2 inline-flex cursor-pointer items-center gap-1 text-sm font-semibold text-brand"
        >
          <ChevronDown
            aria-hidden
            className={`h-4 w-4 transition-transform ${all ? 'rotate-180' : ''}`}
          />
          {all ? 'Show fewer' : `Show ${items.length - 8} older`}
        </button>
      ) : null}
    </div>
  );
}

function Conversation({
  job,
  onChanged,
  bare = false,
}: {
  job: JobDetail;
  onChanged: () => void;
  bare?: boolean;
}) {
  const form = useSubmit();
  const [internal, setInternal] = useState(false);
  const [body, setBody] = useState('');
  const [mentionQuery, setMentionQuery] = useState<string | null>(null);
  const fileRef = useRef<HTMLInputElement>(null);
  // Staff can mention colleagues and the job's guests; guests can't look up the team.
  const people = useAssignable(job.can.internal ? job.company_id : undefined);
  const candidates =
    mentionQuery === null
      ? []
      : [...(people.data ?? []), ...job.guests]
          .filter((p) => p.name.toLowerCase().includes(mentionQuery.toLowerCase()))
          .slice(0, 6);

  function onType(value: string) {
    setBody(value);
    const match = /@([\w ]{0,30})$/.exec(value);
    setMentionQuery(match ? (match[1] ?? '') : null);
  }

  function pick(person: { id: string; name: string }) {
    setBody((b) => b.replace(/@([\w ]{0,30})$/, `@[${person.name}](${person.id}) `));
    setMentionQuery(null);
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/jobs/{job}/comments', {
            params: { path: { job: job.id } },
            body: { body, internal },
          }),
        ),
      )
    ) {
      setBody('');
      setInternal(false);
      onChanged();
    }
  }

  async function upload(file: File) {
    const data = new FormData();
    data.append('file', file);
    data.append('internal', internal ? '1' : '0');
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/jobs/{job}/attachments', {
            params: { path: { job: job.id } },
            body: data as never,
            bodySerializer: (b: unknown) => b as FormData,
          }),
        ),
      )
    )
      onChanged();
  }

  async function open(id: string) {
    const result = unwrap(
      await api.GET('/job-attachments/{attachment}/link', { params: { path: { attachment: id } } }),
    ) as unknown as { url: string };
    window.location.assign(result.url);
  }

  const Shell = bare ? 'div' : Card;
  return (
    <Shell title="Conversation">
      <ul className="mb-4 flex flex-col gap-3">
        {job.comments.map((c) => (
          <li
            key={c.id}
            className={`rounded-md p-3 text-sm ${c.internal ? 'border border-amber-300 bg-amber-50' : 'bg-surface-muted'}`}
          >
            <p className="text-xs text-text-muted">
              <span className="font-semibold text-text">{c.author.name ?? 'Someone'}</span> ·{' '}
              {c.created_at ? new Date(c.created_at).toLocaleString('en-ZA') : ''}
              {c.internal ? ' · Internal note' : ''}
              {c.edited ? ' · edited' : ''}
            </p>
            {c.deleted ? (
              <p className="italic text-text-muted">Removed</p>
            ) : (
              <p className="whitespace-pre-wrap">
                {splitMentions(c.body ?? '').map((p, i) =>
                  p.mention ? (
                    <strong key={i} className="text-brand">
                      {p.text}
                    </strong>
                  ) : (
                    <span key={i}>{p.text}</span>
                  ),
                )}
              </p>
            )}
          </li>
        ))}
      </ul>
      {job.attachments.length > 0 ? (
        <ul className="mb-4 flex flex-wrap gap-2 text-sm">
          {job.attachments.map((a) => (
            <li key={a.id}>
              <button
                type="button"
                className="rounded-md border border-border px-2 py-1 hover:bg-surface-muted"
                onClick={() => void open(a.id)}
              >
                📎 {a.name}
                {a.internal ? ' (internal)' : ''}
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {job.can.comment ? (
        <form onSubmit={onSubmit} className="flex flex-col gap-2" noValidate>
          <FormMessage message={form.message} />
          <label className="sr-only" htmlFor="comment">
            Comment
          </label>
          <textarea
            id="comment"
            rows={3}
            value={body}
            onChange={(e) => onType(e.currentTarget.value)}
            placeholder="Write an update. Type @ to mention someone."
            className="rounded-md border border-border bg-surface p-2 text-sm"
          />
          {candidates.length > 0 ? (
            <ul
              role="listbox"
              aria-label="Mention someone"
              className="rounded-md border border-border bg-surface text-sm shadow"
            >
              {candidates.map((p) => (
                <li key={p.id} role="option" aria-selected={false}>
                  <button
                    type="button"
                    className="w-full px-3 py-2 text-left hover:bg-surface-muted"
                    onClick={() => pick(p)}
                  >
                    {p.name}
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
          <div className="flex flex-wrap items-center gap-3">
            <Button type="submit" loading={form.busy} disabled={body.trim() === ''}>
              Send
            </Button>
            {job.can.internal ? (
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={internal}
                  onChange={(e) => setInternal(e.currentTarget.checked)}
                />{' '}
                Internal note (team only)
              </label>
            ) : null}
            <Button type="button" variant="ghost" onClick={() => fileRef.current?.click()}>
              Add file
            </Button>
            <input
              ref={fileRef}
              type="file"
              hidden
              onChange={(e) => {
                const f = e.currentTarget.files?.[0];
                if (f) void upload(f);
                e.currentTarget.value = '';
              }}
            />
          </div>
        </form>
      ) : null}
    </Shell>
  );
}

function Sharing({
  job,
  onChanged,
  open,
  setOpen,
}: {
  job: JobDetail;
  onChanged: () => void;
  open: boolean;
  setOpen: (v: boolean) => void;
}) {
  const form = useSubmit();
  const [link, setLink] = useState<string>();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const result = await form.run(async () =>
      unwrap(
        await api.POST('/jobs/{job}/guests', {
          params: { path: { job: job.id } },
          body: {
            email: String(data.get('email') ?? ''),
            role: String(data.get('role') ?? 'guest_client'),
          } as never,
        }),
      ),
    );
    if (result) {
      setLink((result as unknown as { link: string | null }).link ?? undefined);
      onChanged();
    }
  }

  return (
    <section id="job-sharing" className="rounded-lg border border-border bg-surface p-4 shadow-sm">
      <div className="mb-2 flex items-center justify-between">
        <h2 className="text-sm font-semibold">Shared with</h2>
        {!open ? (
          <button
            type="button"
            onClick={() => setOpen(true)}
            className="inline-flex cursor-pointer items-center gap-1 text-sm font-semibold text-brand"
          >
            <Share2 aria-hidden className="h-4 w-4" /> Share
          </button>
        ) : null}
      </div>
      {job.guests.length === 0 ? (
        <p className="mb-2 text-sm text-text-muted">
          Only your team can see this job. Share it with a client or supplier: they see this job
          only, never internal notes. Guests are free.
        </p>
      ) : null}
      <ul className="mb-3 flex flex-col gap-1 text-sm">
        {job.guests.map((g) => (
          <li key={g.id} className="flex items-center justify-between">
            {g.name}
            <button
              type="button"
              className="text-xs underline"
              onClick={() =>
                void api
                  .DELETE('/jobs/{job}/guests/{user}', {
                    params: { path: { job: job.id, user: g.id } },
                  })
                  .then(onChanged)
              }
            >
              Stop sharing
            </button>
          </li>
        ))}
      </ul>
      {open ? (
        <form onSubmit={onSubmit} className="flex flex-col gap-2" noValidate>
          <FormMessage message={form.message} />
          <Field
            name="email"
            type="email"
            label="Client or supplier email"
            required
            error={form.fieldErrors.email}
          />
          <select
            name="role"
            aria-label="They are a"
            className={selectClass}
            defaultValue="guest_client"
          >
            <option value="guest_client">Client</option>
            <option value="guest_supplier">Supplier</option>
            <option value="guest_contributor">Outside helper</option>
          </select>
          <Button type="submit" loading={form.busy}>
            Share
          </Button>
          {link ? <p className="break-all text-xs">Invitation link: {link}</p> : null}
        </form>
      ) : null}
    </section>
  );
}
