import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, BookOpen, Eye, Plus, Sparkles, ThumbsUp } from 'lucide-react';
import { ArticleBody } from '../../components/ArticleBody';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import {
  useArticle,
  useArticles,
  useRepeats,
  type Article,
  type RepeatGroup,
} from '../../lib/articles';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const statusTone = {
  draft: 'bg-amber-100 text-amber-900',
  published: 'bg-emerald-100 text-emerald-900',
  archived: 'bg-slate-100 text-slate-600',
};
const statusWord = {
  draft: 'Draft: check it',
  published: 'On the help page',
  archived: 'Taken down',
};

/** Help articles (Sprint 25C): drafts to check first, then what's on the help page. */
export function ArticlesPage() {
  const me = useMe();
  const ids = [
    ...new Set([
      ...companiesWhere(me.data, 'work.job.create'),
      ...companiesWhere(me.data, 'desk.article.publish'),
    ]),
  ];
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [q, setQ] = useState('');
  const list = useArticles(company, q.trim());
  const navigate = useNavigate();
  const act = useSubmit();
  const rows = list.data?.articles ?? [];
  const drafts = rows.filter((a) => a.status === 'draft');

  async function create() {
    const r = await act.run(() =>
      sendJson<{ data: Article }>('POST', 'desk/articles', {
        company_id: company,
        title: 'New help article',
        body: '## What’s wrong\n\n## How to fix it\n1. ',
      }),
    );
    if (r) navigate(`/desk/articles/${r.data.id}`);
  }

  return (
    <div className="flex flex-col gap-4">
      <Link to="/desk" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Service desk
      </Link>
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <BookOpen aria-hidden className="h-6 w-6 text-brand" /> Help articles
          </h1>
          <p className="text-sm text-text-muted">
            Answers clients find on your help page before they ask. The AI drafts from fixed
            tickets; a person checks and publishes.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          <Button
            type="button"
            onClick={() => void create()}
            loading={act.busy}
            disabled={!company}
          >
            <Plus aria-hidden className="h-4 w-4" /> Write one
          </Button>
        </div>
      </header>
      {company ? <ModuleKpis module="desk-articles" companyId={company} /> : null}
      <FormMessage message={act.message} />
      <input
        type="search"
        aria-label="Search articles"
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder="Search articles…"
        className="min-h-11 max-w-md rounded-md border border-border bg-surface px-3"
      />
      {company && !q ? <Repeats companyId={company} /> : null}
      {drafts.length && !q ? (
        <p className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950">
          {drafts.length} {drafts.length === 1 ? 'draft waits' : 'drafts wait'} for someone to
          check. Nothing reaches clients until it’s published.
        </p>
      ) : null}
      {!list.isLoading && rows.length === 0 ? (
        <EmptyState
          title="No help articles yet"
          message="When a ticket is fixed, press “Turn this fix into a help article” on it. The AI drafts the steps without anyone’s personal details."
          icon={BookOpen}
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-surface shadow-sm">
          {rows.map((a) => (
            <li key={a.id}>
              <Link
                to={`/desk/articles/${a.id}`}
                className="flex flex-wrap items-center gap-3 px-4 py-3 hover:bg-background"
              >
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">{a.title}</span>
                  {a.client ? (
                    <span className="block text-xs font-semibold text-sky-800">
                      Only for {a.client}
                    </span>
                  ) : null}
                  {a.summary ? (
                    <span className="block truncate text-sm text-text-muted">{a.summary}</span>
                  ) : null}
                </span>
                {a.drafted_by_ai && a.status === 'draft' ? (
                  <span className="inline-flex items-center gap-1 text-xs text-violet-700">
                    <Sparkles aria-hidden className="h-3.5 w-3.5" /> Drafted by AI
                  </span>
                ) : null}
                {a.status === 'published' ? (
                  <span className="flex items-center gap-3 text-xs text-text-muted">
                    <span
                      className="inline-flex items-center gap-1"
                      aria-label={`${a.views} views`}
                    >
                      <Eye aria-hidden className="h-3.5 w-3.5" /> {a.views}
                    </span>
                    <span
                      className="inline-flex items-center gap-1"
                      aria-label={`${a.helpful_yes} found it helpful`}
                    >
                      <ThumbsUp aria-hidden className="h-3.5 w-3.5" /> {a.helpful_yes}
                    </span>
                  </span>
                ) : null}
                <span
                  className={`rounded-full px-2.5 py-1 text-xs font-semibold ${statusTone[a.status]}`}
                >
                  {statusWord[a.status]}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/** "Questions that keep coming back" (Sprint 26-0): one article answers them all. */
function Repeats({ companyId }: { companyId: string }) {
  const repeats = useRepeats(companyId);
  const navigate = useNavigate();
  const act = useSubmit();
  const groups = repeats.data ?? [];
  if (groups.length === 0) return null;
  async function draft(g: RepeatGroup) {
    const r = await act.run(() =>
      sendJson<{ data: { article: Article } }>('POST', 'desk/articles/from-tickets', {
        job_ids: g.tickets.map((t) => t.id),
      }),
    );
    if (r) navigate(`/desk/articles/${r.data.article.id}`);
  }
  return (
    <section
      aria-label="Questions that keep coming back"
      className="flex flex-col gap-2 rounded-xl border border-violet-200 bg-violet-50 p-4"
    >
      <h2 className="flex items-center gap-2 font-semibold text-violet-950">
        <Sparkles aria-hidden className="h-4 w-4" /> Questions that keep coming back
      </h2>
      <p className="text-sm text-violet-950">
        Fixed in the last 90 days, with no article yet. One article can answer them all.
      </p>
      <ul className="flex flex-col gap-2">
        {groups.map((g) => (
          <li
            key={g.tickets[0]!.id}
            className="flex flex-wrap items-center gap-3 rounded-lg bg-white px-3 py-2 shadow-sm"
          >
            <span className="min-w-0 flex-1">
              <span className="block font-medium">{g.title}</span>
              <span className="block text-xs text-text-muted">
                Asked {g.count} times: {g.tickets.map((t) => t.reference).join(', ')}
              </span>
            </span>
            <Button
              type="button"
              variant="secondary"
              onClick={() => void draft(g)}
              loading={act.busy}
            >
              Draft one article from these
            </Button>
          </li>
        ))}
      </ul>
      <FormMessage message={act.message} />
    </section>
  );
}

/** Checking and editing an article, then publishing it (or taking it down). */
export function ArticleEditor() {
  const { articleId } = useParams();
  const article = useArticle(articleId);
  const a = article.data;
  if (article.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!a) return <p className="text-sm text-text-muted">This article isn’t available.</p>;
  return <Editor key={a.id + a.updated_at} article={a} />;
}

function Editor({ article: a }: { article: Article }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [title, setTitle] = useState(a.title);
  const [summary, setSummary] = useState(a.summary ?? '');
  const [body, setBody] = useState(a.body);
  const [clientId, setClientId] = useState(a.client_id ?? '');
  const [saved, setSaved] = useState<string | null>(null);
  const clients = useQuery({
    queryKey: ['clients', 'pick'],
    queryFn: async () => (await getJson<{ data: { id: string; name: string }[] }>('clients')).data,
  });
  const changed =
    title !== a.title ||
    summary !== (a.summary ?? '') ||
    body !== a.body ||
    clientId !== (a.client_id ?? '');
  const put = (d: Article) => queryClient.setQueryData(['article', a.id], d);

  async function save() {
    const r = await act.run(() =>
      sendJson<{ data: Article }>('PUT', `desk/articles/${a.id}`, {
        title,
        summary: summary || null,
        body,
        client_id: clientId || null,
      }),
    );
    if (r) {
      put(r.data);
      setSaved('Saved.');
    }
    return Boolean(r);
  }
  async function publish(on: boolean) {
    if (changed && !(await save())) return;
    const r = await act.run(() =>
      sendJson<{ data: Article }>('POST', `desk/articles/${a.id}/publish`, { publish: on }),
    );
    if (r) {
      put(r.data);
      setSaved(on ? 'Published: it’s on your help page now.' : 'Taken down from the help page.');
      void queryClient.invalidateQueries({ queryKey: ['articles'] });
    }
  }
  const input = 'min-h-11 rounded-md border border-border bg-background px-3';

  return (
    <div className="flex flex-col gap-4">
      <Link to="/desk/articles" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Help articles
      </Link>
      {a.drafted_by_ai && a.status === 'draft' ? (
        <p className="flex items-start gap-2 rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 text-sm text-violet-950">
          <Sparkles aria-hidden className="mt-0.5 h-4 w-4 shrink-0" />
          <span>
            Drafted by AI from {a.tickets.map((t) => t.reference).join(', ') || 'a ticket'}, with
            names, emails and numbers taken out. Check every step is right and nothing is about one
            client before publishing.
          </span>
        </p>
      ) : null}
      <div className="grid gap-4 lg:grid-cols-2">
        <section
          aria-label="Edit"
          className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <label className="flex flex-col gap-1 text-sm font-medium">
            Title (how a client would ask it)
            <input
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              maxLength={200}
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            One-line summary
            <input
              value={summary}
              onChange={(e) => setSummary(e.target.value)}
              maxLength={300}
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Who sees it
            <select
              value={clientId}
              onChange={(e) => setClientId(e.target.value)}
              className={input}
            >
              <option value="">Every client (on your help page)</option>
              {(clients.data ?? []).map((c) => (
                <option key={c.id} value={c.id}>
                  Only {c.name} (on their own page)
                </option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Steps
            <textarea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              rows={14}
              className="rounded-md border border-border bg-background px-3 py-2 font-mono text-sm"
            />
          </label>
          <p className="text-xs text-text-muted">
            Start a heading with ##, steps with 1. 2. 3., bullets with -.
          </p>
          {a.tickets.length ? (
            <p className="text-xs text-text-muted">
              From{' '}
              {a.tickets.map((t, i) => (
                <span key={t.id}>
                  {i ? ', ' : ''}
                  <Link to={`/jobs/${t.id}`} className="underline">
                    {t.reference} {t.title}
                  </Link>
                </span>
              ))}
            </p>
          ) : null}
        </section>
        <section
          aria-label="Preview"
          className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <p className="text-xs font-medium tracking-wide text-text-muted uppercase">
            How clients see it
          </p>
          <h2 className="text-xl font-bold">{title}</h2>
          {summary ? <p className="text-sm text-text-muted">{summary}</p> : null}
          <ArticleBody md={body} />
        </section>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Button
          type="button"
          variant="secondary"
          onClick={() => void save()}
          loading={act.busy}
          disabled={!changed}
        >
          Save
        </Button>
        {a.can_publish ? (
          a.status === 'published' ? (
            <Button type="button" variant="ghost" onClick={() => void publish(false)}>
              Take it down
            </Button>
          ) : (
            <Button type="button" onClick={() => void publish(true)} loading={act.busy}>
              I’ve checked it: publish
            </Button>
          )
        ) : (
          <span className="text-sm text-text-muted">A supervisor or owner publishes it.</span>
        )}
        {saved ? (
          <span role="status" className="text-sm text-success">
            {saved}
          </span>
        ) : null}
      </div>
      <FormMessage message={act.message} />
    </div>
  );
}
