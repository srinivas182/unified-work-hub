import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowDown,
  ArrowUp,
  Bot,
  CheckCircle2,
  CircleAlert,
  ExternalLink,
  FilePlus2,
  Globe,
  Layers,
  Newspaper,
  Plus,
  Trash2,
  XCircle,
} from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';
import { ContentEngine } from './SiteEngine';

/**
 * HQ → Website (Sprint 55C, ADR-0155): pages and blog posts from blocks, a live preview that
 * is exactly what visitors and search engines get, plain search checks, and publishing.
 * AI drafts (Sprint 55D) wait here for a person to approve.
 */

export interface SeoCheck {
  key: string;
  label: string;
  ok: boolean;
  hint: string;
}

export interface SitePage {
  id: string;
  kind: 'page' | 'blog';
  slug: string;
  path: string;
  url: string;
  title: string;
  description: string;
  keyword: string | null;
  status: 'draft' | 'review' | 'published' | 'rejected';
  source: 'human' | 'ai';
  review_note: string | null;
  words: number;
  seo: { score: number; checks: SeoCheck[] };
  published_at: string | null;
  updated_at: string;
  blocks?: Block[];
}

type Block = Record<string, unknown> & { type: string };

const statusStyle: Record<SitePage['status'], string> = {
  review: 'bg-amber-100 text-amber-800',
  draft: 'bg-slate-100 text-slate-700',
  published: 'bg-emerald-100 text-emerald-800',
  rejected: 'bg-rose-100 text-rose-700',
};
const statusWord: Record<SitePage['status'], string> = {
  review: 'Waiting for review',
  draft: 'Draft',
  published: 'Published',
  rejected: 'Not used',
};

function Score({ value }: { value: number }) {
  const tone = value >= 85 ? 'bg-emerald-500' : value >= 60 ? 'bg-amber-500' : 'bg-rose-500';
  return (
    <span className="inline-flex items-center gap-2" title="Search and answer readiness">
      <span className="h-2 w-20 overflow-hidden rounded-full bg-slate-200">
        <span className={`block h-full ${tone}`} style={{ width: `${value}%` }} />
      </span>
      <span className="text-xs font-semibold tabular-nums">{value}</span>
    </span>
  );
}

export function WebsitePagesPage() {
  const [tab, setTab] = useState<'review' | 'draft' | 'published' | ''>('');
  const list = useQuery({
    queryKey: ['hq-site-pages', tab],
    queryFn: () =>
      hq<{ data: SitePage[]; counts: { review: number; draft: number; published: number } }>(
        'GET',
        `site-pages${tab ? `?status=${tab}` : ''}`,
      ),
  });
  const counts = list.data?.counts;
  const pages = list.data?.data ?? [];
  const avg = pages.length
    ? Math.round(pages.reduce((n, p) => n + p.seo.score, 0) / pages.length)
    : 0;
  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Website</h1>
          <p className="text-sm text-text-muted">
            Pages and blog posts on the public site, built from blocks. Search engines and AI
            assistants read them straight away. AI drafts wait here until someone approves them.
          </p>
        </div>
        <div className="flex gap-2">
          <Link
            to="/website/new?kind=page"
            className="inline-flex min-h-11 items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast"
          >
            <FilePlus2 aria-hidden className="h-4 w-4" /> New page
          </Link>
          <IndustryPagesButton />
          <Link
            to="/website/new?kind=blog"
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold"
          >
            <Newspaper aria-hidden className="h-4 w-4" /> New blog post
          </Link>
        </div>
      </div>
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {[
          [
            'Waiting for review',
            counts?.review ?? 0,
            (counts?.review ?? 0) > 0 ? 'text-amber-600' : 'text-text',
          ],
          ['Drafts', counts?.draft ?? 0, 'text-text'],
          ['Published', counts?.published ?? 0, 'text-emerald-600'],
          ['Average search score', avg, avg >= 85 ? 'text-emerald-600' : 'text-amber-600'],
        ].map(([l, v, c]) => (
          <div key={l as string} className="rounded-lg border border-border bg-surface p-3">
            <dt className="text-xs text-text-muted">{l as string}</dt>
            <dd className={`text-2xl font-bold tabular-nums ${c as string}`}>{v as number}</dd>
          </div>
        ))}
      </dl>
      <ContentEngine />
      <div role="tablist" aria-label="Show" className="flex flex-wrap gap-2">
        {(
          [
            ['', 'All'],
            ['review', 'Waiting for review'],
            ['draft', 'Drafts'],
            ['published', 'Published'],
          ] as const
        ).map(([k, l]) => (
          <button
            key={k || 'all'}
            role="tab"
            type="button"
            aria-selected={tab === k}
            onClick={() => setTab(k)}
            className={`min-h-9 rounded-full px-3 text-sm font-semibold ${tab === k ? 'bg-slate-900 text-white' : 'border border-border bg-surface'}`}
          >
            {l}
          </button>
        ))}
      </div>
      <Card>
        {pages.length === 0 ? (
          <p className="text-sm text-text-muted">
            {list.isPending ? 'Loading…' : 'Nothing here yet.'}
          </p>
        ) : (
          <ul className="divide-y divide-border">
            {pages.map((p) => (
              <li key={p.id}>
                <Link
                  to={`/website/${p.id}`}
                  className="flex flex-wrap items-center gap-3 py-3 hover:bg-background"
                >
                  {p.kind === 'blog' ? (
                    <Newspaper aria-hidden className="h-5 w-5 text-indigo-500" />
                  ) : (
                    <Globe aria-hidden className="h-5 w-5 text-emerald-600" />
                  )}
                  <div className="min-w-48 flex-1">
                    <p className="font-semibold">
                      {p.title}{' '}
                      {p.source === 'ai' ? (
                        <span className="ml-1 inline-flex items-center gap-1 rounded-full bg-violet-100 px-2 py-0.5 text-xs text-violet-700">
                          <Bot aria-hidden className="h-3 w-3" /> AI draft
                        </span>
                      ) : null}
                    </p>
                    <p className="text-xs text-text-muted">
                      {p.path} · {p.words} words
                    </p>
                  </div>
                  <Score value={p.seo.score} />
                  <span
                    className={`rounded-full px-2.5 py-1 text-xs font-semibold ${statusStyle[p.status]}`}
                  >
                    {statusWord[p.status]}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}

/** One draft page per industry from the industry packs (Sprint 55E); pages already there stay. */
function IndustryPagesButton() {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [done, setDone] = useState<string | null>(null);
  return (
    <span className="flex flex-col items-end gap-1">
      <Button
        type="button"
        variant="secondary"
        disabled={form.busy}
        onClick={() =>
          void form.run(async () => {
            const r = await hq<{ data: { created: number; skipped: number } }>(
              'POST',
              'site-pages/industries',
            );
            setDone(
              r.data.created > 0
                ? `${r.data.created} industry pages added as drafts`
                : 'Every industry already has a page',
            );
            await queryClient.invalidateQueries({ queryKey: ['hq-site-pages'] });
          })
        }
      >
        <Layers aria-hidden className="h-4 w-4" /> Industry pages
      </Button>
      {done ? <span className="text-xs text-emerald-700">{done}</span> : null}
      {form.message ? <span className="text-xs text-red-700">{form.message}</span> : null}
    </span>
  );
}

/* ------------------------------ Editor ------------------------------ */

type FieldKind = 'line' | 'text' | 'markdown';
const blockFields: Record<
  string,
  { label: string; fields: [string, string, FieldKind][]; items?: [string, string, FieldKind][] }
> = {
  hero: {
    label: 'Hero (main heading)',
    fields: [
      ['eyebrow', 'Small label above', 'line'],
      ['title', 'Heading', 'line'],
      ['accent', 'Coloured second line', 'line'],
      ['body', 'Intro', 'text'],
      ['cta_label', 'Button text', 'line'],
      ['cta_url', 'Button link', 'line'],
    ],
  },
  text: {
    label: 'Text',
    fields: [
      ['heading', 'Heading', 'line'],
      ['markdown', 'Text (Markdown: **bold**, - lists, ## headings)', 'markdown'],
    ],
  },
  features: {
    label: 'Feature cards',
    fields: [
      ['heading', 'Heading', 'line'],
      ['intro', 'Intro', 'text'],
    ],
    items: [
      ['title', 'Title', 'line'],
      ['text', 'Text', 'text'],
    ],
  },
  steps: {
    label: 'Numbered steps',
    fields: [['heading', 'Heading', 'line']],
    items: [
      ['title', 'Step', 'line'],
      ['text', 'Text', 'text'],
    ],
  },
  stats: {
    label: 'Big numbers',
    fields: [['heading', 'Heading', 'line']],
    items: [
      ['value', 'Number', 'line'],
      ['label', 'Label', 'line'],
    ],
  },
  faq: {
    label: 'Questions and answers',
    fields: [['heading', 'Heading', 'line']],
    items: [
      ['q', 'Question', 'line'],
      ['a', 'Answer', 'text'],
    ],
  },
  cta: {
    label: 'Call to action',
    fields: [
      ['title', 'Heading', 'line'],
      ['body', 'Text', 'text'],
      ['label', 'Button text', 'line'],
      ['url', 'Button link', 'line'],
    ],
  },
};
const tones = ['emerald', 'indigo', 'amber', 'rose', 'sky'];

function newBlock(type: string): Block {
  const def = blockFields[type]!;
  const b: Block = { type };
  for (const [k] of def.fields) b[k] = '';
  if (def.items) b.items = [Object.fromEntries(def.items.map(([k]) => [k, '']))];
  if (type === 'hero')
    Object.assign(b, {
      title: 'A clear promise for this page',
      cta_label: 'Start free',
      cta_url: '/sign-up',
    });
  if (type === 'cta')
    Object.assign(b, {
      title: 'Try it on your own business',
      label: 'Start free',
      url: '/sign-up',
    });
  return b;
}

const starterBlocks = (): Block[] => [
  newBlock('hero'),
  newBlock('text'),
  newBlock('faq'),
  newBlock('cta'),
];

export function WebsiteEditorPage() {
  const { id } = useParams();
  const isNew = !id || id === 'new';
  const [params] = useSearchParams();
  const loaded = useQuery({
    queryKey: ['hq-site-page', id],
    enabled: !isNew,
    queryFn: () => hq<{ data: SitePage }>('GET', `site-pages/${id}`).then((r) => r.data),
  });
  if (!isNew && !loaded.data) return <p className="text-sm text-text-muted">Loading…</p>;
  const p = loaded.data;
  const initial: Draft = p
    ? {
        kind: p.kind,
        slug: p.slug,
        title: p.title,
        description: p.description,
        keyword: p.keyword ?? '',
        blocks: p.blocks ?? [],
      }
    : {
        kind: params.get('kind') === 'blog' ? 'blog' : 'page',
        slug: '',
        title: '',
        description: '',
        keyword: '',
        blocks: starterBlocks(),
      };
  return <Editor key={id ?? 'new'} id={isNew ? null : (id ?? null)} initial={initial} page={p} />;
}

interface Draft {
  kind: 'page' | 'blog';
  slug: string;
  title: string;
  description: string;
  keyword: string;
  blocks: Block[];
}

function Editor({
  id,
  initial,
  page: loadedPage,
}: {
  id: string | null;
  initial: Draft;
  page: SitePage | undefined;
}) {
  const isNew = id === null;
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [draft, setDraft] = useState<Draft>(initial);
  const current = useQuery({
    queryKey: ['hq-site-page', id],
    enabled: false,
    initialData: loadedPage,
    queryFn: () => hq<{ data: SitePage }>('GET', `site-pages/${id}`).then((r) => r.data),
  });

  const [preview, setPreview] = useState<{ html: string; seo: SitePage['seo'] } | null>(null);
  const body = useMemo(() => JSON.stringify(draft), [draft]);
  useEffect(() => {
    if (!body) return;
    const t = window.setTimeout(() => {
      hq<{ data: { html: string; seo: SitePage['seo'] } }>('POST', 'site-pages/preview', {
        ...JSON.parse(body),
        title: JSON.parse(body).title || 'Untitled',
        description: JSON.parse(body).description || '…',
      })
        .then((r) => setPreview(r.data))
        .catch(() => undefined);
    }, 600);
    return () => window.clearTimeout(t);
  }, [body]);

  const page = current.data;
  const set = (patch: Partial<Draft>) => setDraft({ ...draft, ...patch });
  const setBlock = (i: number, b: Block) =>
    set({ blocks: draft.blocks.map((x, j) => (j === i ? b : x)) });
  const move = (i: number, d: number) => {
    const next = [...draft.blocks];
    const [b] = next.splice(i, 1);
    next.splice(i + d, 0, b!);
    set({ blocks: next });
  };

  async function save(): Promise<SitePage | undefined> {
    const payload = { ...draft, keyword: draft.keyword || null, slug: draft.slug || null };
    const r = await form.run(() =>
      isNew
        ? hq<{ data: SitePage }>('POST', 'site-pages', payload)
        : hq<{ data: SitePage }>('PUT', `site-pages/${id}`, payload),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['hq-site-pages'] });
      queryClient.setQueryData(['hq-site-page', r.data.id], r.data);
      if (isNew) navigate(`/website/${r.data.id}`, { replace: true });
      return r.data;
    }
    return undefined;
  }
  async function act(what: 'publish' | 'unpublish') {
    const saved = await save();
    if (!saved) return;
    const r = await form.run(() =>
      hq<{ data: SitePage }>('POST', `site-pages/${saved.id}/${what}`),
    );
    if (r) {
      queryClient.setQueryData(['hq-site-page', saved.id], r.data);
      await queryClient.invalidateQueries({ queryKey: ['hq-site-pages'] });
    }
  }
  async function reject() {
    const note = window.prompt('Why isn’t this draft used? (helps the next drafts)');
    if (!note || !page) return;
    const r = await form.run(() =>
      hq<{ data: SitePage }>('POST', `site-pages/${page.id}/reject`, { note }),
    );
    if (r) {
      queryClient.setQueryData(['hq-site-page', page.id], r.data);
      await queryClient.invalidateQueries({ queryKey: ['hq-site-pages'] });
    }
  }

  const seo = preview?.seo ?? page?.seo;
  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3">
        <Link to="/website" className="text-sm text-text-muted">
          ← Website
        </Link>
        <h1 className="flex-1 text-xl font-bold">
          {draft.title || (draft.kind === 'blog' ? 'New blog post' : 'New page')}
        </h1>
        {page ? (
          <span
            className={`rounded-full px-2.5 py-1 text-xs font-semibold ${statusStyle[page.status]}`}
          >
            {statusWord[page.status]}
          </span>
        ) : null}
        {page?.status === 'published' ? (
          <a
            href={page.url}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-1 text-sm font-semibold text-emerald-700"
          >
            Open <ExternalLink aria-hidden className="h-4 w-4" />
          </a>
        ) : null}
        <Button type="button" variant="secondary" loading={form.busy} onClick={() => void save()}>
          Save
        </Button>
        {page?.status === 'review' ? (
          <Button type="button" variant="ghost" onClick={() => void reject()}>
            <XCircle aria-hidden className="h-4 w-4" /> Don’t use
          </Button>
        ) : null}
        {page?.status === 'published' ? (
          <Button type="button" variant="ghost" onClick={() => void act('unpublish')}>
            Unpublish
          </Button>
        ) : (
          <Button type="button" onClick={() => void act('publish')}>
            {page?.status === 'review' ? 'Approve and publish' : 'Publish'}
          </Button>
        )}
      </div>
      <FormMessage message={form.message} />
      {page?.source === 'ai' && page.status === 'review' ? (
        <p className="rounded-md bg-violet-50 px-3 py-2 text-sm text-violet-800">
          <Bot aria-hidden className="mr-1 inline h-4 w-4" /> Drafted by AI. Check the facts, add a
          South African example from your own work, then approve.
        </p>
      ) : null}
      <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <div className="flex flex-col gap-4">
          <Card title="Search and sharing">
            <div className="grid gap-3 text-sm">
              <label className="flex flex-col gap-1 font-semibold">
                Title{' '}
                <span className="font-normal text-text-muted">
                  shown in search results ({draft.title.length}/60)
                </span>
                <input
                  value={draft.title}
                  maxLength={120}
                  onChange={(e) => set({ title: e.target.value })}
                  className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
                />
              </label>
              <label className="flex flex-col gap-1 font-semibold">
                Description{' '}
                <span className="font-normal text-text-muted">
                  the grey text under the title ({draft.description.length}/160)
                </span>
                <textarea
                  value={draft.description}
                  maxLength={200}
                  rows={2}
                  onChange={(e) => set({ description: e.target.value })}
                  className="rounded-md border border-border bg-surface p-3 font-normal"
                />
              </label>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="flex flex-col gap-1 font-semibold">
                  Main search phrase
                  <input
                    value={draft.keyword}
                    placeholder="e.g. job card app South Africa"
                    onChange={(e) => set({ keyword: e.target.value })}
                    className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
                  />
                </label>
                <label className="flex flex-col gap-1 font-semibold">
                  Web address
                  <span className="flex items-center rounded-md border border-border bg-surface pl-3 font-normal text-text-muted">
                    {draft.kind === 'blog' ? '/blog/' : '/solutions/'}
                    <input
                      value={draft.slug}
                      placeholder="from the title"
                      onChange={(e) => set({ slug: e.target.value })}
                      className="min-h-11 flex-1 bg-transparent px-1 text-text outline-none"
                    />
                  </span>
                </label>
              </div>
            </div>
          </Card>
          {seo ? (
            <Card title={`Search and AI answer readiness · ${seo.score}/100`}>
              <ul className="grid gap-2 text-sm">
                {seo.checks.map((c) => (
                  <li key={c.key} className="flex gap-2">
                    {c.ok ? (
                      <CheckCircle2
                        aria-hidden
                        className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"
                      />
                    ) : (
                      <CircleAlert aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                    )}
                    <span>
                      <span className="font-semibold">{c.label}</span>
                      {c.ok ? null : <span className="block text-text-muted">{c.hint}</span>}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
          ) : null}
          {draft.blocks.map((b, i) => {
            const def = blockFields[b.type];
            if (!def) return null;
            return (
              <Card key={i} title={`${i + 1}. ${def.label}`}>
                <div className="mb-3 flex flex-wrap items-center gap-2 text-xs">
                  <span className="text-text-muted">Colour</span>
                  {tones.map((t) => (
                    <button
                      key={t}
                      type="button"
                      aria-label={`Colour ${t}`}
                      aria-pressed={b.tone === t}
                      onClick={() => setBlock(i, { ...b, tone: t })}
                      className={`h-6 w-6 rounded-full ring-offset-2 ${b.tone === t ? 'ring-2 ring-slate-900' : ''}`}
                      style={{
                        background: {
                          emerald: '#10b981',
                          indigo: '#6366f1',
                          amber: '#f59e0b',
                          rose: '#f43f5e',
                          sky: '#0ea5e9',
                        }[t],
                      }}
                    />
                  ))}
                  <span className="flex-1" />
                  <button
                    type="button"
                    aria-label="Move up"
                    disabled={i === 0}
                    onClick={() => move(i, -1)}
                    className="rounded p-1 disabled:opacity-30"
                  >
                    <ArrowUp className="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    aria-label="Move down"
                    disabled={i === draft.blocks.length - 1}
                    onClick={() => move(i, 1)}
                    className="rounded p-1 disabled:opacity-30"
                  >
                    <ArrowDown className="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    aria-label="Remove block"
                    onClick={() => set({ blocks: draft.blocks.filter((_, j) => j !== i) })}
                    className="rounded p-1 text-rose-600"
                  >
                    <Trash2 className="h-4 w-4" />
                  </button>
                </div>
                <div className="grid gap-2 text-sm">
                  {def.fields.map(([k, label, kind]) => (
                    <Field
                      key={k}
                      label={label}
                      kind={kind}
                      value={String(b[k] ?? '')}
                      onChange={(v) => setBlock(i, { ...b, [k]: v })}
                    />
                  ))}
                  {def.items ? (
                    <div className="mt-2 flex flex-col gap-2">
                      {((b.items as Record<string, string>[] | undefined) ?? []).map((item, n) => (
                        <div key={n} className="rounded-md border border-border p-2">
                          {def.items!.map(([k, label, kind]) => (
                            <Field
                              key={k}
                              label={label}
                              kind={kind}
                              value={item[k] ?? ''}
                              onChange={(v) =>
                                setBlock(i, {
                                  ...b,
                                  items: (b.items as Record<string, string>[]).map((x, m) =>
                                    m === n ? { ...x, [k]: v } : x,
                                  ),
                                })
                              }
                            />
                          ))}
                          <button
                            type="button"
                            onClick={() =>
                              setBlock(i, {
                                ...b,
                                items: (b.items as Record<string, string>[]).filter(
                                  (_, m) => m !== n,
                                ),
                              })
                            }
                            className="mt-1 text-xs text-rose-600"
                          >
                            Remove
                          </button>
                        </div>
                      ))}
                      <button
                        type="button"
                        onClick={() =>
                          setBlock(i, {
                            ...b,
                            items: [
                              ...((b.items as Record<string, string>[]) ?? []),
                              Object.fromEntries(def.items!.map(([k]) => [k, ''])),
                            ],
                          })
                        }
                        className="inline-flex items-center gap-1 self-start text-sm font-semibold text-emerald-700"
                      >
                        <Plus aria-hidden className="h-4 w-4" /> Add
                      </button>
                    </div>
                  ) : null}
                </div>
              </Card>
            );
          })}
          <div className="flex flex-wrap gap-2">
            {Object.entries(blockFields).map(([type, def]) => (
              <button
                key={type}
                type="button"
                onClick={() => set({ blocks: [...draft.blocks, newBlock(type)] })}
                className="inline-flex min-h-9 items-center gap-1 rounded-full border border-border bg-surface px-3 text-sm font-semibold"
              >
                <Plus aria-hidden className="h-4 w-4" /> {def.label}
              </button>
            ))}
          </div>
        </div>
        <div className="xl:sticky xl:top-4 xl:self-start">
          <p className="mb-2 text-sm font-semibold">
            Preview: exactly what visitors and search engines see
          </p>
          <iframe
            title="Page preview"
            sandbox=""
            srcDoc={
              preview?.html ??
              '<p style="font-family:system-ui;padding:24px">Preparing the preview…</p>'
            }
            className="h-[78vh] w-full rounded-xl border border-border bg-white shadow-sm"
          />
        </div>
      </div>
    </div>
  );
}

function Field({
  label,
  kind,
  value,
  onChange,
}: {
  label: string;
  kind: FieldKind;
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <label className="flex flex-col gap-1">
      <span className="text-xs font-semibold text-text-muted">{label}</span>
      {kind === 'line' ? (
        <input
          value={value}
          onChange={(e) => onChange(e.target.value)}
          className="min-h-10 rounded-md border border-border bg-surface px-3"
        />
      ) : (
        <textarea
          value={value}
          rows={kind === 'markdown' ? 10 : 3}
          onChange={(e) => onChange(e.target.value)}
          className="rounded-md border border-border bg-surface p-3 font-mono text-[13px]"
        />
      )}
    </label>
  );
}
