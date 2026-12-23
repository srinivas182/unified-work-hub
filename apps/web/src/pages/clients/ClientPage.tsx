import { ClientDocuments } from './ClientDocuments';
import { ClientIt } from '../devices/ClientIt';
import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  Briefcase,
  ChevronLeft,
  FileText,
  Globe,
  Receipt,
  Lock,
  Mail,
  MapPin,
  MessageCircle,
  Phone,
  PhoneCall,
  Plus,
  StickyNote,
  Star,
  Trash2,
  TrendingUp,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { Avatar, Button, EmptyState } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { dayLabel } from '../../lib/chat';
import {
  sinceWords,
  useClientPage,
  warmth,
  type ClientContact,
  type TimelineItem,
  type TimelineKind,
} from '../../lib/clients';
import { useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';
import { StartQuote } from '../quotes/StartQuote';

const kinds: Record<TimelineKind, { icon: LucideIcon; label: string; tone: string }> = {
  email: { icon: Mail, label: 'Email', tone: 'bg-sky-100 text-sky-700' },
  whatsapp: { icon: MessageCircle, label: 'WhatsApp', tone: 'bg-green-100 text-green-700' },
  job: { icon: Briefcase, label: 'Job', tone: 'bg-violet-100 text-violet-700' },
  note: { icon: StickyNote, label: 'Note', tone: 'bg-amber-100 text-amber-700' },
  call: { icon: PhoneCall, label: 'Call', tone: 'bg-teal-100 text-teal-700' },
  visit: { icon: MapPin, label: 'Visit', tone: 'bg-rose-100 text-rose-700' },
  meeting: { icon: Users, label: 'Meeting', tone: 'bg-indigo-100 text-indigo-700' },
  deal: { icon: TrendingUp, label: 'Deal', tone: 'bg-emerald-100 text-emerald-700' },
  quote: { icon: FileText, label: 'Quote', tone: 'bg-orange-100 text-orange-700' },
  invoice: { icon: Receipt, label: 'Invoice', tone: 'bg-indigo-100 text-indigo-700' },
};

const filters = [
  { key: 'all', label: 'Everything' },
  { key: 'messages', label: 'Messages', kinds: ['email', 'whatsapp'] },
  { key: 'jobs', label: 'Jobs, deals and quotes', kinds: ['job', 'deal', 'quote', 'invoice'] },
  { key: 'logged', label: 'Notes, calls and visits', kinds: ['note', 'call', 'visit', 'meeting'] },
] as const;

/**
 * One page per client (Sprint 21B): who they are, the people there, and
 * everything that happened with them on one timeline. Log a call, visit or
 * note in one line.
 */
export function ClientPage() {
  const { clientId } = useParams();
  const page = useClientPage(clientId);
  const companies = useCompanies();
  const queryClient = useQueryClient();
  const [filter, setFilter] = useState<(typeof filters)[number]['key']>('all');
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['client', clientId] });

  if (page.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!page.data) {
    return (
      <EmptyState title="Client not found" message="They may not be shared with your company." />
    );
  }
  const { client, contacts, timeline, stats } = page.data;
  const shown = timeline.filter((t) => {
    const f = filters.find((x) => x.key === filter);
    return !f || !('kinds' in f) || (f.kinds as readonly string[]).includes(t.kind);
  });
  const heat = warmth(stats.last_contact_at);
  const primary = contacts.find((c) => c.is_primary);
  const email = primary?.email ?? client.emails[0];
  const phone = primary?.phone ?? client.phones[0];

  async function toggleShared() {
    await api.PUT('/clients/{client}', {
      params: { path: { client: client.id } },
      body: { ...client, shared: !client.shared } as never,
    });
    await refresh();
  }

  return (
    <div className="mx-auto flex max-w-6xl flex-col gap-5">
      <Link
        to="/clients"
        className="flex items-center gap-1 text-sm text-text-muted hover:underline"
      >
        <ChevronLeft aria-hidden className="h-4 w-4" /> Clients
      </Link>

      <header className="flex flex-wrap items-start gap-4 rounded-lg border border-border bg-surface p-5 shadow-sm">
        <span className="scale-150 p-2">
          <Avatar name={client.name} />
        </span>
        <div className="min-w-0 flex-1">
          <h1 className="text-2xl font-bold">{client.name}</h1>
          <p className="text-sm text-text-muted">
            {client.home_company_id
              ? `Usually served by ${names[client.home_company_id] ?? ''}`
              : 'Served by the group'}
            {primary
              ? ` · Main contact: ${primary.name}${primary.role ? ` (${primary.role})` : ''}`
              : ''}
          </p>
          <div className="mt-3 flex flex-wrap gap-2">
            {email ? (
              <a
                href={`mailto:${email}`}
                className="inline-flex min-h-9 items-center gap-1 rounded-full border border-border px-3 text-sm hover:border-brand"
              >
                <Mail aria-hidden className="h-4 w-4" /> Email
              </a>
            ) : null}
            {phone ? (
              <>
                <a
                  href={`tel:${phone}`}
                  className="inline-flex min-h-9 items-center gap-1 rounded-full border border-border px-3 text-sm hover:border-brand"
                >
                  <Phone aria-hidden className="h-4 w-4" /> Call
                </a>
                <a
                  href={`https://wa.me/${phone.replace(/\D/g, '')}`}
                  target="_blank"
                  rel="noreferrer noopener"
                  className="inline-flex min-h-9 items-center gap-1 rounded-full border border-border px-3 text-sm hover:border-brand"
                >
                  <MessageCircle aria-hidden className="h-4 w-4" /> WhatsApp
                </a>
              </>
            ) : null}
            <StartQuote
              companyId={client.home_company_id ?? client.company_ids[0]}
              clientId={client.id}
            />
            <Link
              to={`/jobs?new=1&client=${client.id}`}
              className="inline-flex min-h-9 items-center gap-1 rounded-full bg-brand px-3 text-sm font-semibold text-brand-contrast"
            >
              <Plus aria-hidden className="h-4 w-4" /> New job
            </Link>
          </div>
        </div>
        <button
          type="button"
          disabled={!page.data.can_manage}
          onClick={() => void toggleShared()}
          aria-pressed={client.shared}
          className="flex items-center gap-2 rounded-md border border-border px-3 py-2 text-sm disabled:opacity-70"
          title={page.data.can_manage ? 'Change who sees this client' : undefined}
        >
          {client.shared ? (
            <Globe aria-hidden className="h-4 w-4 text-brand" />
          ) : (
            <Lock aria-hidden className="h-4 w-4" />
          )}
          {client.shared ? 'Shared with the group' : 'Only companies that serve them'}
        </button>
      </header>

      <section aria-label="At a glance" className="grid gap-3 sm:grid-cols-4">
        <Tile label="Open jobs" value={String(stats.open_jobs)} hint={`${stats.jobs} in all`} />
        <Tile label="Open conversations" value={String(stats.open_conversations)} />
        <Tile
          label="Last contact"
          value={sinceWords(stats.last_contact_at)}
          hint={
            heat === 'warm'
              ? 'Warm'
              : heat === 'cooling'
                ? 'Cooling: get in touch soon'
                : 'Cold: time to call'
          }
          tone={heat}
        />
        <Tile label="Quotes and invoices" value="Soon" hint="Arriving with Sprint 22" />
      </section>

      <div className="grid gap-5 lg:grid-cols-[1fr_320px]">
        <section aria-label="Timeline" className="flex flex-col gap-3">
          <LogBox clientId={client.id} onLogged={refresh} />
          <div role="tablist" aria-label="Show" className="flex flex-wrap gap-1">
            {filters.map((f) => (
              <button
                key={f.key}
                role="tab"
                type="button"
                aria-selected={filter === f.key}
                onClick={() => setFilter(f.key)}
                className={`min-h-9 rounded-full border px-3 text-sm ${filter === f.key ? 'border-brand bg-brand text-brand-contrast' : 'border-border bg-surface'}`}
              >
                {f.label}
              </button>
            ))}
          </div>
          {shown.length === 0 ? (
            <EmptyState
              title="Nothing here yet"
              message="Emails, WhatsApps, jobs and what people log appear here."
            />
          ) : (
            <Timeline items={shown} clientId={client.id} names={names} onChange={refresh} />
          )}
        </section>
        <Contacts
          clientId={client.id}
          contacts={contacts}
          canManage={page.data.can_manage}
          onChange={refresh}
        />
      </div>
    </div>
  );
}

function Tile({
  label,
  value,
  hint,
  tone,
}: {
  label: string;
  value: string;
  hint?: string;
  tone?: 'warm' | 'cooling' | 'cold';
}) {
  const toneClass =
    tone === 'warm'
      ? 'text-success'
      : tone === 'cooling'
        ? 'text-warning'
        : tone === 'cold'
          ? 'text-danger'
          : '';
  return (
    <div className="rounded-lg border border-border bg-surface p-4 shadow-sm">
      <p className="text-xs font-semibold uppercase tracking-wide text-text-muted">{label}</p>
      <p className={`text-2xl font-bold ${toneClass}`}>{value}</p>
      {hint ? <p className="text-xs text-text-muted">{hint}</p> : null}
    </div>
  );
}

function LogBox({ clientId, onLogged }: { clientId: string; onLogged: () => Promise<unknown> }) {
  const [kind, setKind] = useState<'note' | 'call' | 'visit' | 'meeting'>('call');
  const [body, setBody] = useState('');
  const form = useSubmit();
  const prompts = {
    note: 'Write a note…',
    call: 'What did you talk about?',
    visit: 'What happened on the visit?',
    meeting: 'What was agreed?',
  };

  async function submit(e: FormEvent) {
    e.preventDefault();
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/clients/{client}/activities', {
          params: { path: { client: clientId } },
          body: { kind, body } as never,
        }),
      ),
    );
    if (ok) {
      setBody('');
      await onLogged();
    }
  }

  return (
    <form
      onSubmit={(e) => void submit(e)}
      className="rounded-lg border border-border bg-surface p-3 shadow-sm"
    >
      <div className="mb-2 flex flex-wrap gap-1" role="radiogroup" aria-label="What happened">
        {(['call', 'visit', 'meeting', 'note'] as const).map((k) => {
          const K = kinds[k];
          return (
            <button
              key={k}
              type="button"
              role="radio"
              aria-checked={kind === k}
              onClick={() => setKind(k)}
              className={`inline-flex min-h-9 items-center gap-1 rounded-full border px-3 text-sm ${kind === k ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
            >
              <K.icon aria-hidden className="h-4 w-4" /> {K.label}
            </button>
          );
        })}
      </div>
      <label className="sr-only" htmlFor="log-body">
        Details
      </label>
      <textarea
        id="log-body"
        value={body}
        onChange={(e) => setBody(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) void submit(e);
        }}
        rows={2}
        placeholder={prompts[kind]}
        className="w-full rounded-md border border-border bg-background p-2 text-sm"
      />
      <FormMessage message={form.message ?? form.fieldErrors.body} />
      <div className="mt-2 flex items-center justify-between">
        <span className="text-xs text-text-muted">Ctrl+Enter to save</span>
        <Button type="submit" loading={form.busy} disabled={body.trim().length < 2}>
          Save
        </Button>
      </div>
    </form>
  );
}

function Timeline({
  items,
  clientId,
  names,
  onChange,
}: {
  items: TimelineItem[];
  clientId: string;
  names: Record<string, string>;
  onChange: () => Promise<unknown>;
}) {
  const days: { day: string; items: TimelineItem[] }[] = [];
  for (const item of items) {
    const day = dayLabel(item.at);
    const last = days[days.length - 1];
    if (last && last.day === day) last.items.push(item);
    else days.push({ day, items: [item] });
  }

  async function remove(item: TimelineItem) {
    if (!window.confirm('Remove this entry?')) return;
    await api.DELETE('/clients/{client}/activities/{activity}', {
      params: { path: { client: clientId, activity: item.id } },
    });
    await onChange();
  }

  return (
    <ol className="flex flex-col gap-4">
      {days.map((d) => (
        <li key={d.day}>
          <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
            {d.day}
          </p>
          <ol className="relative flex flex-col gap-2 border-l-2 border-border pl-5">
            {d.items.map((item) => {
              const K = kinds[item.kind] ?? kinds.note;
              const body = (
                <>
                  <span
                    className={`absolute -left-[13px] flex h-6 w-6 items-center justify-center rounded-full ${K.tone}`}
                  >
                    <K.icon aria-hidden className="h-3.5 w-3.5" />
                  </span>
                  <span className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{item.title}</span>
                    {item.status ? (
                      <span className="rounded-full bg-background px-2 text-xs">{item.status}</span>
                    ) : null}
                    {item.company_id && names[item.company_id] ? (
                      <span className="text-xs text-text-muted">{names[item.company_id]}</span>
                    ) : null}
                    <span className="ml-auto text-xs text-text-muted">
                      {new Date(item.at).toLocaleTimeString([], {
                        hour: '2-digit',
                        minute: '2-digit',
                      })}
                    </span>
                  </span>
                  {item.detail ? (
                    <span className="mt-0.5 block whitespace-pre-line text-sm text-text-muted">
                      {item.detail}
                    </span>
                  ) : null}
                </>
              );
              return (
                <li
                  key={`${item.kind}-${item.id}`}
                  className="relative rounded-md border border-border bg-surface p-3 text-sm"
                >
                  <span className="sr-only">{K.label}: </span>
                  {item.link ? (
                    <Link to={item.link} className="block hover:underline">
                      {body}
                    </Link>
                  ) : (
                    body
                  )}
                  {item.mine ? (
                    <button
                      type="button"
                      onClick={() => void remove(item)}
                      aria-label="Remove this entry"
                      className="absolute right-2 bottom-2 rounded p-1 text-text-muted hover:bg-background"
                    >
                      <Trash2 aria-hidden className="h-3.5 w-3.5" />
                    </button>
                  ) : null}
                </li>
              );
            })}
          </ol>
        </li>
      ))}
    </ol>
  );
}

function Contacts({
  clientId,
  contacts,
  canManage,
  onChange,
}: {
  clientId: string;
  contacts: ClientContact[];
  canManage: boolean;
  onChange: () => Promise<unknown>;
}) {
  const [adding, setAdding] = useState(false);
  const form = useSubmit();

  async function add(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const value = (k: string) => String(data.get(k) ?? '').trim() || null;
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/clients/{client}/contacts', {
          params: { path: { client: clientId } },
          body: {
            name: value('name'),
            role: value('role'),
            email: value('email'),
            phone: value('phone'),
            is_primary: data.get('is_primary') === 'on',
          } as never,
        }),
      ),
    );
    if (ok) {
      setAdding(false);
      await onChange();
    }
  }

  async function makeMain(c: ClientContact) {
    await api.PUT('/clients/{client}/contacts/{contact}', {
      params: { path: { client: clientId, contact: c.id } },
      body: { ...c, is_primary: true } as never,
    });
    await onChange();
  }

  return (
    <aside aria-label="People" className="flex flex-col gap-3">
      <ClientIt clientId={clientId} />
      <ClientDocuments clientId={clientId} />
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-semibold">People</h2>
        {canManage ? (
          <Button type="button" variant="secondary" onClick={() => setAdding((a) => !a)}>
            <Plus aria-hidden className="h-4 w-4" /> Add
          </Button>
        ) : null}
      </div>
      {adding ? (
        <form
          onSubmit={(e) => void add(e)}
          className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-3 text-sm"
        >
          {[
            ['name', 'Name'],
            ['role', 'Role (optional)'],
            ['email', 'Email (optional)'],
            ['phone', 'Cell number (optional)'],
          ].map(([key, label]) => (
            <label key={key} className="flex flex-col gap-1">
              <span className="font-semibold">{label}</span>
              <input
                name={key}
                required={key === 'name'}
                className="min-h-10 rounded-md border border-border bg-background px-2"
              />
              {form.fieldErrors[key ?? ''] ? (
                <span className="text-xs text-danger">{form.fieldErrors[key ?? '']}</span>
              ) : null}
            </label>
          ))}
          <label className="flex items-center gap-2">
            <input type="checkbox" name="is_primary" /> Main contact
          </label>
          <FormMessage message={form.message} />
          <Button type="submit" loading={form.busy}>
            Save
          </Button>
        </form>
      ) : null}
      {contacts.length === 0 && !adding ? (
        <p className="rounded-lg border border-dashed border-border p-4 text-sm text-text-muted">
          No people yet. Add who you deal with, so everyone knows who to call.
        </p>
      ) : null}
      {contacts.map((c) => (
        <article
          key={c.id}
          className="flex gap-3 rounded-lg border border-border bg-surface p-3 text-sm shadow-sm"
        >
          <Avatar name={c.name} />
          <div className="min-w-0 flex-1">
            <p className="flex items-center gap-1 font-semibold">
              {c.name}
              {c.is_primary ? (
                <Star aria-label="Main contact" className="h-4 w-4 fill-amber-400 text-amber-500" />
              ) : null}
            </p>
            {c.role ? <p className="text-text-muted">{c.role}</p> : null}
            <p className="mt-1 flex flex-wrap gap-2">
              {c.phone ? (
                <a href={`tel:${c.phone}`} className="text-brand underline">
                  {c.phone}
                </a>
              ) : null}
              {c.email ? (
                <a href={`mailto:${c.email}`} className="truncate text-brand underline">
                  {c.email}
                </a>
              ) : null}
            </p>
            {canManage && !c.is_primary ? (
              <button
                type="button"
                onClick={() => void makeMain(c)}
                className="mt-1 text-xs text-text-muted underline"
              >
                Make main contact
              </button>
            ) : null}
          </div>
        </article>
      ))}
    </aside>
  );
}
