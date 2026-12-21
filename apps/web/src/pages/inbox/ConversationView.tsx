import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson, useAssignable } from '../../lib/jobs';
import {
  emailDocument,
  statusLabel,
  who,
  type ConversationDetail,
  type ConversationStatus,
  type InboxMessage,
} from '../../lib/inbox';
import { FormMessage } from '../auth/AuthLayout';

const selectClass = 'min-h-10 rounded-md border border-border bg-surface px-2 text-sm';

/** One email thread: read, reply, give to someone, make a job. */
export function ConversationView({ id }: { id: string }) {
  const queryClient = useQueryClient();
  const me = useMe();
  const action = useSubmit();
  const key = ['conversation', id];
  const query = useQuery({
    queryKey: key,
    queryFn: async () =>
      (await getJson<{ data: ConversationDetail }>(`inbox/conversations/${id}`)).data,
    refetchInterval: 30_000,
  });
  const c = query.data;
  const people = useAssignable(c?.can.assign && c.company_id ? c.company_id : undefined);
  const companies = me.data?.workspace?.companies ?? [];

  if (!c)
    return (
      <p className="text-sm text-text-muted">
        {query.error ? 'This email doesn’t exist or you can’t see it.' : 'Loading…'}
      </p>
    );

  async function refresh() {
    await queryClient.invalidateQueries({ queryKey: key });
    await queryClient.invalidateQueries({ queryKey: ['inbox'] });
  }

  async function patch(body: { status?: ConversationStatus; assignee_id?: string | null }) {
    const ok = await action.run(async () =>
      unwrap(
        await api.PATCH('/inbox/conversations/{conversation}', {
          params: { path: { conversation: id } },
          body: body as never,
        }),
      ),
    );
    if (ok) await refresh();
  }

  async function makeJob(companyId?: string) {
    const ok = await action.run(async () =>
      unwrap(
        await api.POST('/inbox/conversations/{conversation}/job', {
          params: { path: { conversation: id } },
          body: (companyId ? { company_id: companyId } : {}) as never,
        }),
      ),
    );
    if (ok) await refresh();
  }

  const myId = me.data?.user.id;
  const lastId = c.messages.at(-1)?.id ?? null;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-col gap-1">
        <Link to="/inbox" className="text-sm underline lg:hidden">
          All emails
        </Link>
        <h2 className="text-xl font-bold">{c.subject}</h2>
        <p className="text-sm text-text-muted">
          {who(c.contact)} {c.contact.email && c.contact.name ? `<${c.contact.email}>` : ''} ·{' '}
          {c.mailbox?.name}
        </p>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        {c.can.reply ? (
          <select
            aria-label="Status"
            className={selectClass}
            value={c.status}
            onChange={(e) => void patch({ status: e.currentTarget.value as ConversationStatus })}
          >
            {(Object.keys(statusLabel) as ConversationStatus[]).map((s) => (
              <option key={s} value={s}>
                {statusLabel[s]}
              </option>
            ))}
          </select>
        ) : null}
        {c.can.assign && people.data ? (
          <select
            aria-label="Whose email"
            className={selectClass}
            value={c.assignee?.id ?? ''}
            onChange={(e) => void patch({ assignee_id: e.currentTarget.value || null })}
          >
            <option value="">Nobody yet</option>
            {people.data.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        ) : c.can.reply && !c.assignee && myId ? (
          <Button variant="secondary" onClick={() => void patch({ assignee_id: myId })}>
            I’ll take it
          </Button>
        ) : (
          <span className="text-sm text-text-muted">
            {c.assignee ? `With ${c.assignee.name}` : 'Nobody yet'}
          </span>
        )}
        {c.job ? (
          <Link
            to={`/jobs/${c.job.id}`}
            className="rounded-md border border-border px-3 py-2 text-sm"
          >
            {c.job.reference} · {c.job.status_name}
          </Link>
        ) : c.can.reply ? (
          c.company_id ? (
            <Button variant="secondary" onClick={() => void makeJob()}>
              Make a job
            </Button>
          ) : (
            <select
              aria-label="Make a job in"
              className={selectClass}
              value=""
              onChange={(e) => e.currentTarget.value && void makeJob(e.currentTarget.value)}
            >
              <option value="">Make a job in…</option>
              {companies.map((co) => (
                <option key={co.id} value={co.id}>
                  {co.name}
                </option>
              ))}
            </select>
          )
        ) : null}
      </div>
      <FormMessage message={action.message} />
      {c.mailbox?.problem ? <FormMessage message={c.mailbox.problem} /> : null}

      <ol className="flex flex-col gap-3">
        {c.messages.map((m) => (
          <li key={m.id}>
            <MessageCard message={m} />
          </li>
        ))}
      </ol>

      {c.can.reply ? <ReplyBox conversation={c} lastId={lastId} onSent={refresh} /> : null}
    </div>
  );
}

function MessageCard({ message: m }: { message: InboxMessage }) {
  const [showText, setShowText] = useState(false);
  const mine = m.direction === 'out';

  async function open(attachmentId: string) {
    const { url } = await getJson<{ url: string }>(`inbox/attachments/${attachmentId}/link`);
    window.location.assign(url);
  }

  return (
    <Card title={mine ? `${m.sent_by?.name ?? 'Your team'} replied` : who(m.from)}>
      <p className="mb-2 text-xs text-text-muted">
        {new Date(m.sent_at).toLocaleString('en-ZA')}
        {mine && m.delivery !== 'sent'
          ? ` · ${m.delivery === 'failed' ? 'Not sent' : 'Sending…'}`
          : ''}
      </p>
      {m.html && !showText ? (
        <iframe
          title={`Email from ${who(m.from)}`}
          sandbox="allow-popups allow-popups-to-escape-sandbox"
          srcDoc={emailDocument(m.html)}
          className="h-72 w-full rounded-md border border-border bg-white"
        />
      ) : (
        <p className="whitespace-pre-wrap text-sm">{m.text}</p>
      )}
      {m.html && m.text ? (
        <button className="mt-1 text-xs underline" onClick={() => setShowText(!showText)}>
          {showText ? 'Show formatted' : 'Show plain text'}
        </button>
      ) : null}
      {m.attachments.length > 0 ? (
        <ul className="mt-2 flex flex-wrap gap-2">
          {m.attachments.map((a) => (
            <li key={a.id}>
              <button
                className="rounded-md border border-border px-2 py-1 text-xs"
                onClick={() => void open(a.id)}
              >
                {a.name} ({Math.max(1, Math.round(a.size / 1024))} KB)
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </Card>
  );
}

function ReplyBox({
  conversation: c,
  lastId,
  onSent,
}: {
  conversation: ConversationDetail;
  lastId: string | null;
  onSent: () => Promise<void>;
}) {
  const form = useSubmit();
  const [body, setBody] = useState('');
  const [after, setAfter] = useState<ConversationStatus>('waiting');
  const collision = form.code === 'new-message';

  async function send(e: FormEvent, anyway = false) {
    e.preventDefault();
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/inbox/conversations/{conversation}/replies', {
          params: { path: { conversation: c.id } },
          body: { body, seen_message_id: lastId, send_anyway: anyway, status: after } as never,
        }),
      ),
    );
    if (ok) setBody('');
    // Either way, show what's new (on a collision, the message that just arrived).
    await onSent();
  }

  return (
    <form
      onSubmit={(e) => void send(e)}
      className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-3"
    >
      <label htmlFor="reply" className="text-sm font-semibold">
        Reply to {who(c.contact)}
      </label>
      <textarea
        id="reply"
        required
        rows={5}
        value={body}
        onChange={(e) => setBody(e.currentTarget.value)}
        className="rounded-md border border-border bg-surface p-2 text-sm"
      />
      <p className="text-xs text-text-muted">Sends from {c.mailbox?.sends_from}</p>
      <FormMessage message={form.message} />
      <div className="flex flex-wrap items-center gap-2">
        <Button type="submit" loading={form.busy} disabled={!body.trim()}>
          Send
        </Button>
        {collision ? (
          <Button type="button" variant="secondary" onClick={(e) => void send(e, true)}>
            Send anyway
          </Button>
        ) : null}
        <label className="flex items-center gap-2 text-sm">
          then mark as
          <select
            aria-label="After sending"
            className={selectClass}
            value={after}
            onChange={(e) => setAfter(e.currentTarget.value as ConversationStatus)}
          >
            <option value="waiting">Waiting for them</option>
            <option value="closed">Done</option>
            <option value="open">Still open</option>
          </select>
        </label>
      </div>
    </form>
  );
}
