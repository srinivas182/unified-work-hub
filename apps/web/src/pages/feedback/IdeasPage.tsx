import { useState } from 'react';
import { Lightbulb as LightbulbIcon } from 'lucide-react';
import { useLocation } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';
import { statusName, type FeedbackItem } from '../../lib/feedback';

/** The group's ideas (vote on them) and issues (yours, or all for group admins). */
export function IdeasPage() {
  const [kind, setKind] = useState<'idea' | 'issue'>('idea');
  const queryClient = useQueryClient();
  const list = useQuery({
    queryKey: ['feedback', kind],
    queryFn: () => getJson<{ data: FeedbackItem[]; can_manage: boolean }>(`feedback?kind=${kind}`),
  });
  const reload = () => void queryClient.invalidateQueries({ queryKey: ['feedback'] });

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Ideas and issues</h1>
        <p className="text-sm text-text-muted">
          Everyone in the group can suggest ideas and vote. Issues you report are seen by you and
          the group admins. The Unified Work Hub team reads every one.
        </p>
      </div>
      <div role="tablist" className="flex gap-2">
        {(['idea', 'issue'] as const).map((k) => (
          <button
            key={k}
            role="tab"
            aria-selected={kind === k}
            onClick={() => setKind(k)}
            className={`rounded-md px-3 py-1.5 text-sm font-semibold ${kind === k ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {k === 'idea' ? 'Ideas' : list.data?.can_manage ? 'Issues' : 'My issues'}
          </button>
        ))}
      </div>
      <FeedbackForm kind={kind} onDone={reload} />
      {list.data?.data.length === 0 ? (
        <EmptyState
          icon={LightbulbIcon}
          title="Nothing yet"
          message={kind === 'idea' ? 'Be the first to suggest something.' : 'No issues reported.'}
        />
      ) : null}
      <ul className="flex flex-col gap-2">
        {list.data?.data.map((i) => (
          <Item key={i.id} item={i} canManage={!!list.data?.can_manage} onChanged={reload} />
        ))}
      </ul>
    </div>
  );
}

function Item({
  item,
  canManage,
  onChanged,
}: {
  item: FeedbackItem;
  canManage: boolean;
  onChanged: () => void;
}) {
  const form = useSubmit();
  async function vote() {
    if (
      await form.run(async () =>
        unwrap(await api.POST('/feedback/{item}/vote', { params: { path: { item: item.id } } })),
      )
    )
      onChanged();
  }
  async function answer(status: FeedbackItem['status']) {
    if (
      await form.run(async () =>
        unwrap(
          await api.PUT('/feedback/{item}', {
            params: { path: { item: item.id } },
            body: { status } as never,
          }),
        ),
      )
    )
      onChanged();
  }
  return (
    <li className="flex gap-3 rounded-md border border-border bg-surface p-3 text-sm">
      {item.kind === 'idea' ? (
        <button
          type="button"
          aria-pressed={item.voted}
          aria-label={`${item.voted ? 'Take back your vote for' : 'Vote for'} ${item.title}`}
          onClick={() => void vote()}
          className={`flex h-14 w-12 shrink-0 flex-col items-center justify-center rounded-md border font-semibold ${item.voted ? 'border-brand text-brand' : 'border-border'}`}
        >
          <span aria-hidden>▲</span>
          {item.votes}
        </button>
      ) : null}
      <div className="flex flex-1 flex-col gap-1">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <span className="font-semibold">{item.title}</span>
          <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold">
            {statusName[item.status]}
          </span>
        </div>
        {item.details ? <p className="whitespace-pre-wrap">{item.details}</p> : null}
        <span className="text-xs text-text-muted">
          {item.by ?? 'Someone'}
          {item.page ? ` · on ${item.page}` : ''}
          {item.created_at ? ` · ${new Date(item.created_at).toLocaleDateString('en-ZA')}` : ''}
        </span>
        {item.reply ? <p className="rounded-md bg-slate-50 p-2">Reply: {item.reply}</p> : null}
        {canManage ? (
          <label className="flex items-center gap-2 text-xs">
            Status
            <select
              aria-label={`Status of ${item.title}`}
              className="min-h-8 rounded-md border border-border bg-surface px-1"
              value={item.status}
              onChange={(e) => void answer(e.target.value as FeedbackItem['status'])}
            >
              {Object.entries(statusName).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <FormMessage message={form.message} />
      </div>
    </li>
  );
}

/** "Suggest an idea" / "Report an issue": also opened from the guide on any page. */
export function FeedbackForm({
  kind,
  onDone,
  page,
}: {
  kind: 'idea' | 'issue';
  onDone: () => void;
  page?: string;
}) {
  const location = useLocation();
  const form = useSubmit();
  const [title, setTitle] = useState('');
  const [details, setDetails] = useState('');
  const [sent, setSent] = useState(false);

  async function send() {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/feedback', {
          body: {
            kind,
            title,
            details: details || null,
            page: page ?? location.pathname,
          } as never,
        }),
      ),
    );
    if (ok) {
      setTitle('');
      setDetails('');
      setSent(true);
      onDone();
    }
  }

  return (
    <Card title={kind === 'idea' ? 'Suggest an idea' : 'Report an issue'}>
      <div className="flex flex-col gap-2 text-sm">
        <input
          aria-label={kind === 'idea' ? 'Your idea' : 'What went wrong?'}
          className="min-h-10 rounded-md border border-border bg-surface px-2"
          value={title}
          onChange={(e) => {
            setTitle(e.target.value);
            setSent(false);
          }}
          placeholder={
            kind === 'idea'
              ? 'For example: let me attach a voice note to a job'
              : 'For example: the board doesn’t load on my phone'
          }
        />
        <textarea
          aria-label="More detail (optional)"
          rows={2}
          className="rounded-md border border-border bg-surface p-2"
          value={details}
          onChange={(e) => setDetails(e.target.value)}
          placeholder={
            kind === 'idea' ? 'What would it help you do?' : 'What did you do, and what happened?'
          }
        />
        {sent ? (
          <p role="status" className="text-success">
            Thank you. {kind === 'idea' ? 'Your idea is on the board.' : 'We’ll look at it.'}
          </p>
        ) : null}
        <FormMessage message={form.message ?? form.fieldErrors.title} />
        <Button
          className="self-start"
          disabled={title.trim().length < 4}
          loading={form.busy}
          onClick={() => void send()}
        >
          {kind === 'idea' ? 'Suggest it' : 'Report it'}
        </Button>
      </div>
    </Card>
  );
}
