import { useRef, useState, type FormEvent } from 'react';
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
import { GanttChart } from 'lucide-react';
import { JobChecklist } from './JobChecklist';
import { JobDocuments } from '../documents/JobDocuments';

const selectClass = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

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
  visit_booked: (d) =>
    `booked a site visit for ${new Date(String(d.starts_at)).toLocaleString('en-ZA')}`,
  visit_moved: (d) =>
    `moved the site visit to ${new Date(String(d.starts_at)).toLocaleString('en-ZA')}`,
  visit_cancelled: () => 'cancelled the site visit',
  meeting_booked: (d) =>
    `booked a meeting for ${new Date(String(d.starts_at)).toLocaleString('en-ZA')}`,
  meeting_moved: (d) =>
    `moved the meeting to ${new Date(String(d.starts_at)).toLocaleString('en-ZA')}`,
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

  if (!j)
    return (
      <p className="text-sm text-text-muted">
        {job.error ? 'This job doesn’t exist or you can’t see it.' : 'Loading…'}
      </p>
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

  return (
    <div className="mx-auto grid max-w-6xl gap-6 lg:grid-cols-[1fr_20rem]">
      <div className="flex flex-col gap-4">
        <div>
          <Link to="/jobs" className="text-sm underline">
            All jobs
          </Link>
          <p className="font-mono text-xs text-text-muted">{j.reference}</p>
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
        <JobChecklist job={j} queryKey={key} />
        <JobTime job={j} />
        <JobKeyDates job={j} canChange={j.can.update} />
        {moduleOn(me.data, 'site', j.company_id) ? <JobSite job={j} /> : null}
        {moduleOn(me.data, 'property', j.company_id) ? <JobRepair job={j} /> : null}
        {moduleOn(me.data, 'field', j.company_id) ? <FieldVisits job={j} /> : null}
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
          values={(j as unknown as { custom_fields?: Record<string, unknown> }).custom_fields ?? {}}
          canEdit={j.can.edit}
          onSaved={() => void queryClient.invalidateQueries({ queryKey: key })}
        />
        <JobLinks job={j} onChanged={() => void queryClient.invalidateQueries({ queryKey: key })} />
        {j.description ? (
          <Card title="Details">
            <p className="whitespace-pre-wrap text-sm">{j.description}</p>
          </Card>
        ) : null}
        <Conversation
          job={j}
          onChanged={() => void queryClient.invalidateQueries({ queryKey: key })}
        />
        {canSeeApprovals ? (
          <JobApprovals jobId={j.id} companyId={j.company_id} jobTitle={j.title} canAsk={canAsk} />
        ) : null}
        {canSchedule && !moduleOn(me.data, 'field', j.company_id) ? (
          <JobVisits jobId={j.id} companyId={j.company_id} />
        ) : null}
        {canSeeDocs ? (
          <JobDocuments jobId={j.id} companyId={j.company_id} canManage={canMakeDocs} />
        ) : null}
        <JobWorkflowRuns jobId={j.id} />
        <Card title="History">
          <ul className="flex flex-col gap-1 text-xs text-text-muted">
            {j.activity.map((a, i) => (
              <li key={`${a.occurred_at}-${i}`}>
                <span className="font-semibold text-text">{a.actor ?? 'System'}</span>{' '}
                {(activityText[a.type] ?? (() => a.type))(a.data)} ·{' '}
                {new Date(a.occurred_at).toLocaleString('en-ZA')}
              </li>
            ))}
          </ul>
        </Card>
      </div>

      <aside className="flex flex-col gap-4">
        <Card title="Status">
          <dl className="flex flex-col gap-3 text-sm">
            <div>
              <dt className="text-xs text-text-muted">Status</dt>
              <dd>
                {j.can.update ? (
                  <select
                    aria-label="Status"
                    className={selectClass}
                    value={j.status}
                    onChange={(e) => void patch({ status: e.currentTarget.value })}
                  >
                    {statuses.map((s) => (
                      <option key={s.key} value={s.key}>
                        {s.name} ({categoryLabel[s.category]})
                      </option>
                    ))}
                  </select>
                ) : (
                  j.status_name
                )}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-text-muted">Owner</dt>
              <dd>
                {j.can.assign && people.data ? (
                  <select
                    aria-label="Owner"
                    className={selectClass}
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
              </dd>
            </div>
            <div>
              <dt className="text-xs text-text-muted">Priority</dt>
              <dd>
                {j.can.edit ? (
                  <select
                    aria-label="Priority"
                    className={selectClass}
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
              </dd>
            </div>
            <div>
              <dt className="text-xs text-text-muted">Due</dt>
              <dd className={j.overdue ? 'font-semibold text-danger' : ''}>
                {j.can.update ? (
                  <input
                    aria-label="Due"
                    type="datetime-local"
                    className={selectClass}
                    defaultValue={j.due_at ? j.due_at.slice(0, 16) : ''}
                    onBlur={(e) => {
                      const v = e.currentTarget.value;
                      void patch({ due_at: v ? new Date(v).toISOString() : null });
                    }}
                  />
                ) : (
                  formatDue(j.due_at)
                )}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-text-muted">Created by</dt>
              <dd>{j.created_by?.name ?? '–'}</dd>
            </div>
          </dl>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button
              type="button"
              variant="ghost"
              onClick={() =>
                void api
                  .PUT('/jobs/{job}/watch', {
                    params: { path: { job: jobId } },
                    body: { watching: !j.watching },
                  })
                  .then(() => queryClient.invalidateQueries({ queryKey: key }))
              }
            >
              {j.watching ? 'Stop watching' : 'Watch'}
            </Button>
            {j.can.archive ? (
              <Button
                type="button"
                variant="ghost"
                onClick={() =>
                  void action
                    .run(async () =>
                      unwrap(
                        await api.POST(j.archived ? '/jobs/{job}/restore' : '/jobs/{job}/archive', {
                          params: { path: { job: jobId } },
                        }),
                      ),
                    )
                    .then(() => queryClient.invalidateQueries({ queryKey: key }))
                }
              >
                {j.archived ? 'Restore' : 'Archive'}
              </Button>
            ) : null}
          </div>
        </Card>
        {j.can.share ? (
          <Sharing
            job={j}
            onChanged={() => void queryClient.invalidateQueries({ queryKey: key })}
          />
        ) : null}
      </aside>
    </div>
  );
}

function Conversation({ job, onChanged }: { job: JobDetail; onChanged: () => void }) {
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

  return (
    <Card title="Conversation">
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
    </Card>
  );
}

function Sharing({ job, onChanged }: { job: JobDetail; onChanged: () => void }) {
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
    <Card title="Shared with">
      {job.guests.length === 0 ? (
        <p className="mb-2 text-sm text-text-muted">Only your team can see this.</p>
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
        <p className="text-xs text-text-muted">
          Guests are free. They see this job only, never internal notes.
        </p>
        {link ? <p className="break-all text-xs">Invitation link: {link}</p> : null}
      </form>
    </Card>
  );
}
