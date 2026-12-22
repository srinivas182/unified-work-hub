import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { can } from '../../lib/permissions';
import { draftFromInboxAudio, isAudio } from '../../lib/drafts';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { countUse, fillPlaceholders, useSavedReplyMenu } from './SavedReplies';
import { useBranding } from '../../lib/branding-context';
import { useSubmit } from '../../lib/forms';
import { getJson, useAssignable } from '../../lib/jobs';
import {
  deliveryLabel,
  emailDocument,
  statusLabel,
  who,
  type ConversationDetail,
  type ConversationStatus,
  type InboxMessage,
  type WhatsAppTemplate,
} from '../../lib/inbox';
import { FormMessage } from '../auth/AuthLayout';
import { useTyping } from '../../lib/realtime';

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
          {who(c.contact)} {c.contact.name ? (c.contact.email ?? c.contact.phone ?? '') : ''} ·{' '}
          {c.channel === 'whatsapp' ? 'WhatsApp' : c.mailbox?.name}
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
            <MessageCard message={m} companyId={c.company_id ?? undefined} />
          </li>
        ))}
      </ol>

      {c.can.reply && c.channel === 'whatsapp' && windowClosed(c) ? (
        <TemplateBox conversation={c} onSent={refresh} />
      ) : c.can.reply ? (
        <ReplyBox conversation={c} lastId={lastId} onSent={refresh} />
      ) : null}
    </div>
  );
}

function MessageCard({ message: m, companyId }: { message: InboxMessage; companyId?: string }) {
  const [showText, setShowText] = useState(false);
  const me = useMe();
  const navigate = useNavigate();
  const drafting = useSubmit();
  const mayDraft = can(me.data, 'workflows.workflow.manage', companyId);

  // An owner's WhatsApp voice note ("from now on, when…") becomes a workflow draft to check.
  async function draft(attachmentId: string) {
    const result = await drafting.run(() => draftFromInboxAudio(attachmentId, { companyId }));
    if (result)
      navigate(result.builder_url, { state: { drafted: result.transcript, at: Date.now() } });
  }
  const mine = m.direction === 'out';

  async function open(attachmentId: string) {
    const { url } = await getJson<{ url: string }>(`inbox/attachments/${attachmentId}/link`);
    window.location.assign(url);
  }

  return (
    <Card title={mine ? `${m.sent_by?.name ?? 'Your team'} replied` : who(m.from)}>
      <p className="mb-2 text-xs text-text-muted">
        {new Date(m.sent_at).toLocaleString('en-ZA')}
        {mine && deliveryLabel[m.delivery] ? ` · ${deliveryLabel[m.delivery]}` : ''}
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
              {mayDraft && isAudio(a.mime) ? (
                <button
                  className="ml-1 rounded-md border border-brand px-2 py-1 text-xs"
                  disabled={drafting.busy}
                  onClick={() => void draft(a.id)}
                >
                  {drafting.busy ? 'Drafting…' : 'Make a workflow draft'}
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
      <FormMessage message={drafting.message} />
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
  const me = useMe();
  const [body, setBody] = useState('');
  const [typing, setTyping] = useState<{ name: string; at: number } | null>(null);
  const [now, setNow] = useState(0);
  const tellTyping = useTyping(c.id, (person) => {
    if (person.id !== me.data?.user.id) {
      setTyping({ name: person.name, at: Date.now() });
      setNow(Date.now());
      window.setTimeout(() => setNow(Date.now()), 5000);
    }
  });
  const someoneTyping = typing !== null && now - typing.at < 5000 ? typing.name : null;
  const [after, setAfter] = useState<ConversationStatus>('waiting');
  const collision = form.code === 'new-message';
  const { company } = useBranding();
  const fill = (text: string) =>
    fillPlaceholders(text, {
      name: c.contact.name,
      myName: me.data?.user.name ?? '',
      company: company?.name ?? '',
    });
  const saved = useSavedReplyMenu(
    body,
    c.company_id ?? null,
    (reply, slashAt) => {
      setBody(body.slice(0, slashAt) + fill(reply.body));
      countUse(reply);
    },
    fill,
  );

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
      <div className="relative">
        {saved.menu}
        <textarea
          id="reply"
          required
          rows={5}
          value={body}
          placeholder={saved.count > 0 ? 'Type / for a saved reply' : undefined}
          onKeyDown={(e) => {
            if (saved.onKeyDown(e)) return;
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && body.trim()) {
              e.preventDefault();
              void send(e as unknown as FormEvent);
            }
          }}
          onChange={(e) => {
            setBody(e.currentTarget.value);
            if (me.data) tellTyping({ id: me.data.user.id, name: me.data.user.name });
          }}
          className="w-full rounded-md border border-border bg-surface p-2 text-sm"
        />
      </div>
      {someoneTyping ? (
        <p role="status" className="text-xs font-semibold text-warning">
          {someoneTyping} is replying…
        </p>
      ) : null}
      <p className="text-xs text-text-muted">
        Sends from {c.mailbox?.sends_from} · Ctrl+Enter to send
        {saved.count > 0 ? ' · / for saved replies' : ''}
      </p>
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

function windowClosed(c: ConversationDetail): boolean {
  return !c.reply_window_closes_at || new Date(c.reply_window_closes_at).getTime() < Date.now();
}

/** WhatsApp after 24 hours: only an approved template can be sent. */
function TemplateBox({
  conversation: c,
  onSent,
}: {
  conversation: ConversationDetail;
  onSent: () => Promise<void>;
}) {
  const form = useSubmit();
  const [picked, setPicked] = useState('');
  const [values, setValues] = useState<string[]>([]);
  const templates = useQuery({
    queryKey: ['wa-templates', c.mailbox_id],
    queryFn: async () =>
      (await getJson<{ data: WhatsAppTemplate[] }>(`inbox/mailboxes/${c.mailbox_id}/templates`))
        .data,
  });
  const template = templates.data?.find((t) => `${t.name}|${t.language}` === picked);

  async function send(e: FormEvent) {
    e.preventDefault();
    if (!template) return;
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/inbox/conversations/{conversation}/template', {
          params: { path: { conversation: c.id } },
          body: {
            name: template.name,
            language: template.language,
            parameters: values.slice(0, template.variables),
          } as never,
        }),
      ),
    );
    if (ok) {
      setPicked('');
      setValues([]);
      await onSent();
    }
  }

  return (
    <form
      onSubmit={(e) => void send(e)}
      className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-3"
    >
      <p className="text-sm">
        It’s more than 24 hours since {who(c.contact)} last wrote, so WhatsApp only allows an
        approved template. When they reply, you can write freely again.
      </p>
      <select
        aria-label="Template"
        className={selectClass}
        value={picked}
        onChange={(e) => setPicked(e.currentTarget.value)}
      >
        <option value="">Choose a template…</option>
        {templates.data?.map((t) => (
          <option key={`${t.name}|${t.language}`} value={`${t.name}|${t.language}`}>
            {t.name} ({t.language})
          </option>
        ))}
      </select>
      {template ? (
        <>
          <p className="whitespace-pre-wrap rounded-md bg-background p-2 text-sm">
            {template.body}
          </p>
          {Array.from({ length: template.variables }, (_, i) => (
            <input
              key={i}
              aria-label={`Value ${i + 1}`}
              required
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
              value={values[i] ?? ''}
              onChange={(e) => {
                const next = [...values];
                next[i] = e.currentTarget.value;
                setValues(next);
              }}
            />
          ))}
        </>
      ) : null}
      <FormMessage message={form.message} />
      <Button type="submit" disabled={!template} loading={form.busy}>
        Send template
      </Button>
    </form>
  );
}
