import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  BookOpen,
  CheckCircle2,
  Headset,
  Search,
  Send,
  ThumbsDown,
  ThumbsUp,
} from 'lucide-react';
import { ArticleBody } from '../../components/ArticleBody';
import type { ArticleHit } from '../../lib/articles';
import { getJson } from '../../lib/jobs';
import { ratingWords, type ClientTicket } from '../../lib/desk';
import { sendForm, sendJson } from '../../lib/quotes';
import { MessagePhotos, PhotoPicker } from '../../components/Photos';
import { checkPhotos, formWith } from '../../lib/photos';
import { HumanCheck } from '../../components/HumanCheck';

const card = 'rounded-xl bg-white p-4 shadow-sm sm:p-6';
const input = 'min-h-11 rounded-md border border-slate-300 bg-white px-3 font-normal';
const button =
  'inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-semibold disabled:opacity-50';

function Shell({ children }: { children: ReactNode }) {
  return (
    <main className="min-h-dvh bg-slate-100 px-3 py-6 text-slate-900 sm:py-10">
      <div className="mx-auto flex max-w-2xl flex-col gap-4">{children}</div>
    </main>
  );
}

function problem(e: unknown): string {
  return (e as { detail?: string } | undefined)?.detail ?? 'That didn’t work. Try again.';
}

/** "Find an answer" on the help page (Sprint 25C): popular articles, search, and suggestions as the client types their problem. */
function FindAnswer({
  companyId,
  popular,
  typed,
}: {
  companyId: string;
  popular: ArticleHit[];
  typed: string;
}) {
  const [q, setQ] = useState('');
  const term = (q.trim() || typed.trim()).slice(0, 120);
  const [debounced, setDebounced] = useState('');
  useEffect(() => {
    const t = setTimeout(() => setDebounced(term), 300);
    return () => clearTimeout(t);
  }, [term]);
  const found = useQuery({
    queryKey: ['help-search', companyId, debounced],
    enabled: debounced.length >= 3,
    retry: false,
    queryFn: async () =>
      (
        await getJson<{ data: { articles: ArticleHit[] } }>(
          `help/${companyId}/articles?q=${encodeURIComponent(debounced)}`,
        )
      ).data.articles,
  });
  const searching = debounced.length >= 3;
  const list = searching ? (found.data ?? []) : popular.slice(0, 6);
  return (
    <section className={card} aria-label="Find an answer">
      <label className="relative flex items-center">
        <span className="sr-only">Search for an answer</span>
        <Search
          aria-hidden
          className="pointer-events-none absolute left-3 h-4 w-4 text-slate-400"
        />
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Search for an answer, e.g. wifi, password, printer"
          className={`${input} w-full pl-9`}
        />
      </label>
      <p className="mt-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">
        {searching
          ? q.trim()
            ? 'Answers that match'
            : 'These may answer your problem'
          : 'Popular answers'}
      </p>
      {searching && !found.isLoading && list.length === 0 ? (
        <p className="mt-1 text-sm text-slate-600">
          No answer for that yet. Tell us below and we’ll help.
        </p>
      ) : (
        <ul className="mt-1 divide-y divide-slate-100">
          {list.map((a) => (
            <li key={a.id}>
              <Link to={`/help/${companyId}/a/${a.id}`} className="flex items-start gap-2 py-2.5">
                <BookOpen aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-teal-700" />
                <span>
                  <span className="block font-medium text-slate-900">{a.title}</span>
                  {a.summary ? (
                    <span className="block text-sm text-slate-600">{a.summary}</span>
                  ) : null}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/** A help article on the public help page, with "Did this help?" (Sprint 25C). */
export function HelpArticlePage() {
  const { companyId = '', articleId = '' } = useParams();
  const page = useQuery({
    queryKey: ['help-article', companyId, articleId],
    retry: false,
    staleTime: Infinity,
    queryFn: async () =>
      (
        await getJson<{
          data: {
            company: { name: string };
            article: { title: string; summary: string | null; body: string; updated_at: string };
          };
        }>(`help/${companyId}/articles/${articleId}`)
      ).data,
  });
  const [voted, setVoted] = useState<boolean | null>(null);
  async function vote(helpful: boolean) {
    setVoted(helpful);
    try {
      await sendJson('POST', `help/${companyId}/articles/${articleId}/vote`, { helpful });
    } catch {
      /* a lost vote doesn't matter to the client */
    }
  }
  const back = (
    <Link
      to={`/help/${companyId}`}
      className="inline-flex items-center gap-1 text-sm text-slate-600"
    >
      <ArrowLeft aria-hidden className="h-4 w-4" />{' '}
      {page.data ? `${page.data.company.name} help` : 'Help'}
    </Link>
  );
  if (page.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening…</p>
      </Shell>
    );
  if (!page.data)
    return (
      <Shell>
        {back}
        <section className={card}>
          <h1 className="text-xl font-bold">This article isn’t available</h1>
          <p className="text-sm text-slate-600">
            It may have been taken down. You can still ask for help.
          </p>
        </section>
      </Shell>
    );
  const a = page.data.article;
  return (
    <Shell>
      {back}
      <article className={`${card} flex flex-col gap-3 text-slate-700`}>
        <h1 className="text-2xl font-bold text-slate-900">{a.title}</h1>
        {a.summary ? <p className="text-slate-600">{a.summary}</p> : null}
        <ArticleBody md={a.body} tone="public" />
        <p className="text-xs text-slate-400">
          Updated{' '}
          {new Date(a.updated_at).toLocaleDateString('en-ZA', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
          })}
        </p>
      </article>
      <section className={`${card} flex flex-col gap-3`} aria-label="Did this help?">
        {voted === null ? (
          <>
            <p className="font-semibold">Did this fix it?</p>
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                onClick={() => void vote(true)}
                className={`${button} bg-teal-700 text-white`}
              >
                <ThumbsUp aria-hidden className="h-4 w-4" /> Yes, sorted
              </button>
              <button
                type="button"
                onClick={() => void vote(false)}
                className={`${button} border border-slate-300 bg-white`}
              >
                <ThumbsDown aria-hidden className="h-4 w-4" /> No, I still need help
              </button>
            </div>
          </>
        ) : voted ? (
          <p role="status" className="flex items-center gap-2 font-semibold text-teal-800">
            <CheckCircle2 aria-hidden className="h-5 w-5" /> Great, glad it’s sorted. Thanks for
            telling us.
          </p>
        ) : (
          <div role="status" className="flex flex-col gap-2">
            <p className="font-semibold">Sorry it didn’t help. We’ll sort it out with you.</p>
            <Link
              to={`/help/${companyId}`}
              className={`${button} self-start bg-teal-700 text-white`}
            >
              <Headset aria-hidden className="h-4 w-4" /> Ask for help
            </Link>
          </div>
        )}
      </section>
    </Shell>
  );
}

/** The public "get help" page for a company (Sprint 25B). */
export function HelpPage() {
  const { companyId = '' } = useParams();
  const page = useQuery({
    queryKey: ['help', companyId],
    retry: false,
    queryFn: async () =>
      (
        await getJson<{ data: { company: { name: string }; articles?: ArticleHit[] } }>(
          `help/${companyId}`,
        )
      ).data,
  });
  const [f, setF] = useState({
    name: '',
    email: '',
    phone: '',
    title: '',
    details: '',
    website: '',
  });
  const [sent, setSent] = useState(false);
  const [photos, setPhotos] = useState<File[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [checkKey, setCheckKey] = useState<string>();
  const [humanToken, setHumanToken] = useState('');
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) =>
    setF({ ...f, [k]: e.target.value });
  if (page.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening…</p>
      </Shell>
    );
  if (!page.data)
    return (
      <Shell>
        <section className={card}>
          <h1 className="text-xl font-bold">This help page isn’t available</h1>
          <p className="text-sm text-slate-600">
            Check the link, or contact the company another way.
          </p>
        </section>
      </Shell>
    );
  async function submit() {
    const bad = checkPhotos(photos);
    if (bad) {
      setError(bad);
      return;
    }
    setBusy(true);
    setError(null);
    try {
      if (photos.length) {
        await sendForm(
          'help/' + companyId,
          formWith(
            {
              ...f,
              phone: f.phone || null,
              details: f.details || null,
              website: f.website || null,
              ...(humanToken ? { human_check: humanToken } : {}),
            },
            photos,
          ),
        );
      } else {
        await sendJson('POST', `help/${companyId}`, {
          ...f,
          phone: f.phone || null,
          details: f.details || null,
          website: f.website || null,
          ...(humanToken ? { human_check: humanToken } : {}),
        });
      }
      setSent(true);
    } catch (e) {
      // Sprint 54B: the server asks for the human check; show it for the next try.
      const p = e as { type?: string; site_key?: string };
      if (p.type?.endsWith('/human-check') && p.site_key) {
        setCheckKey(p.site_key);
        setHumanToken('');
      }
      setError(problem(e));
    } finally {
      setBusy(false);
    }
  }
  return (
    <Shell>
      <header className={card}>
        <p className="flex items-center gap-2 text-sm text-slate-500">
          <Headset aria-hidden className="h-4 w-4" /> Get help
        </p>
        <h1 className="text-2xl font-bold">{page.data.company.name}</h1>
        <p className="text-sm text-slate-600">
          {page.data.articles?.length
            ? 'Look for an answer first. If it’s not there, tell us what’s wrong and we’ll email you a private link to follow it.'
            : 'Tell us what’s wrong. We’ll email you a private link to follow it.'}
        </p>
      </header>
      {page.data.articles && page.data.articles.length > 0 && !sent ? (
        <FindAnswer companyId={companyId} popular={page.data.articles} typed={f.title} />
      ) : null}
      {sent ? (
        <section className={card} role="status">
          <p className="flex items-center gap-2 text-lg font-semibold text-teal-800">
            <CheckCircle2 aria-hidden className="h-6 w-6" /> Thanks, we’ve got it
          </p>
          <p className="mt-1 text-sm text-slate-600">
            Check your email for your private link. You can add photos or more details there and see
            when it’s fixed.
          </p>
        </section>
      ) : (
        <section className={`${card} grid gap-3 sm:grid-cols-2`} aria-label="Your request">
          <label className="flex flex-col gap-1 text-sm font-medium sm:col-span-2">
            What’s wrong
            <input
              value={f.title}
              onChange={set('title')}
              className={input}
              maxLength={200}
              placeholder="e.g. The reception printer keeps jamming"
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium sm:col-span-2">
            More details (optional)
            <textarea
              value={f.details}
              onChange={set('details')}
              rows={4}
              className="rounded-md border border-slate-300 bg-white px-3 py-2"
              maxLength={8000}
            />
          </label>
          <div className="flex flex-col gap-1 text-sm font-medium sm:col-span-2">
            Photos (optional): a screen, an error, the broken part
            <PhotoPicker files={photos} onChange={setPhotos} />
          </div>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Your name
            <input
              value={f.name}
              onChange={set('name')}
              className={input}
              maxLength={120}
              autoComplete="name"
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Your email
            <input
              type="email"
              value={f.email}
              onChange={set('email')}
              className={input}
              autoComplete="email"
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Cell number (optional, for WhatsApp updates)
            <input
              value={f.phone}
              onChange={set('phone')}
              className={input}
              inputMode="tel"
              autoComplete="tel"
            />
          </label>
          {/* People never see this; bots fill it in. */}
          <input
            aria-hidden
            tabIndex={-1}
            autoComplete="off"
            value={f.website}
            onChange={set('website')}
            name="website"
            className="hidden"
          />
          {error ? (
            <p role="alert" className="text-sm text-red-800 sm:col-span-2">
              {error}
            </p>
          ) : null}
          {checkKey ? (
            <div className="sm:col-span-2">
              <HumanCheck siteKey={checkKey} onToken={setHumanToken} />
            </div>
          ) : null}
          <div className="sm:col-span-2">
            <button
              type="button"
              onClick={() => void submit()}
              disabled={
                busy ||
                (Boolean(checkKey) && !humanToken) ||
                f.title.trim().length < 3 ||
                !f.email.includes('@') ||
                f.name.trim().length < 2
              }
              className={`${button} bg-teal-700 text-white`}
            >
              <Send aria-hidden className="h-4 w-4" /> Send my request
            </button>
          </div>
          <p className="text-xs text-slate-500 sm:col-span-2">
            We use your details only to answer this request.
          </p>
        </section>
      )}
    </Shell>
  );
}

/** The requester's own tickets, by their private link. */
export function ClientTicketsPage() {
  const { token = '' } = useParams();
  const home = useQuery({
    queryKey: ['client-tickets', token],
    retry: false,
    queryFn: async () =>
      (
        await getJson<{
          data: {
            company: string;
            tickets: ClientTicket[];
            articles?: { id: string; title: string; summary: string | null; body: string }[];
          };
        }>(`client-links/${token}`)
      ).data,
  });
  if (home.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening…</p>
      </Shell>
    );
  if (!home.data) return <Gone />;
  return (
    <Shell>
      <header className={card}>
        <p className="text-sm text-slate-500">Your requests</p>
        <h1 className="text-2xl font-bold">{home.data.company}</h1>
      </header>
      <section className={card} aria-label="Requests">
        <ul className="divide-y divide-slate-100">
          {home.data.tickets.map((t) => (
            <li key={t.id}>
              <Link
                to={`/help/t/${token}/${t.id}`}
                className="flex flex-wrap items-center gap-2 py-3"
              >
                <span className="font-mono text-xs text-slate-500">{t.reference}</span>
                <span className="min-w-0 flex-1 truncate font-medium">{t.title}</span>
                <span
                  className={`rounded-full px-2.5 py-1 text-xs font-semibold ${t.open ? 'bg-sky-100 text-sky-900' : 'bg-emerald-100 text-emerald-900'}`}
                >
                  {t.status}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </section>
      {home.data.articles?.length ? (
        <section className={card} aria-label="Help for you">
          <h2 className="font-semibold">Help for you</h2>
          <ul className="mt-2 flex flex-col gap-2">
            {home.data.articles.map((a) => (
              <li key={a.id}>
                <details className="rounded-lg bg-slate-50 p-3">
                  <summary className="cursor-pointer font-medium">{a.title}</summary>
                  {a.summary ? <p className="mt-1 text-sm text-slate-600">{a.summary}</p> : null}
                  <p className="mt-2 text-sm whitespace-pre-line">{a.body}</p>
                </details>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
    </Shell>
  );
}

/** One request: what's happening, the conversation, answering, and rating it once fixed. */
export function ClientTicketPage() {
  const { token = '', jobId = '' } = useParams();
  const [params, setParams] = useSearchParams();
  const queryClient = useQueryClient();
  const key = ['client-ticket', token, jobId];
  const ticket = useQuery({
    queryKey: key,
    retry: false,
    queryFn: async () =>
      (await getJson<{ data: ClientTicket }>(`client-links/${token}/tickets/${jobId}`)).data,
  });
  const [body, setBody] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const asked = useRef(false);
  const t = ticket.data;

  async function sendReply() {
    if (photos.length === 0) return run('reply', { body });
    const bad = checkPhotos(photos);
    if (bad) {
      setError(bad);
      return false;
    }
    setBusy(true);
    setError(null);
    try {
      const r = await sendForm<{ data: ClientTicket }>(
        `client-links/${token}/tickets/${jobId}/reply`,
        formWith({ body }, photos),
      );
      queryClient.setQueryData(key, r.data);
      return true;
    } catch (e) {
      setError(problem(e));
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function run(path: string, payload: unknown) {
    setBusy(true);
    setError(null);
    try {
      const r = await sendJson<{ data: ClientTicket }>(
        'POST',
        `client-links/${token}/tickets/${jobId}/${path}`,
        payload,
      );
      queryClient.setQueryData(key, r.data);
      return true;
    } catch (e) {
      setError(problem(e));
      return false;
    } finally {
      setBusy(false);
    }
  }

  // One tap from the email: ?rate=good saves the rating straight away.
  const rateParam = params.get('rate');
  useEffect(() => {
    if (
      !t ||
      asked.current ||
      !rateParam ||
      !['good', 'okay', 'bad'].includes(rateParam) ||
      !t.can_rate
    )
      return;
    asked.current = true;
    void run('rate', { rating: rateParam }).then(() => setParams({}, { replace: true }));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [t, rateParam]);

  if (ticket.isLoading)
    return (
      <Shell>
        <p className="text-sm text-slate-500">Opening…</p>
      </Shell>
    );
  if (!t) return <Gone />;
  return (
    <Shell>
      <Link
        to={`/help/t/${token}`}
        className="inline-flex items-center gap-1 text-sm text-slate-600"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> All my requests
      </Link>
      <header className={card}>
        <p className="font-mono text-xs text-slate-500">{t.reference}</p>
        <h1 className="text-xl font-bold">{t.title}</h1>
        <p
          className={`mt-2 inline-block rounded-full px-3 py-1 text-sm font-semibold ${t.open ? 'bg-sky-100 text-sky-900' : 'bg-emerald-100 text-emerald-900'}`}
        >
          {t.status}
        </p>
      </header>
      {error ? (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-900">
          {error}
        </p>
      ) : null}
      {t.can_rate ? (
        <section className={card} aria-label="How did we do?">
          <h2 className="font-semibold">{t.rating ? 'Thanks for rating us' : 'How did we do?'}</h2>
          <div className="mt-2 flex flex-wrap gap-2">
            {(['good', 'okay', 'bad'] as const).map((r) => (
              <button
                key={r}
                type="button"
                aria-pressed={t.rating === r}
                disabled={busy}
                onClick={() => void run('rate', { rating: r, comment: comment || null })}
                className={`${button} border-2 ${t.rating === r ? 'border-teal-700 bg-teal-50' : 'border-slate-200'}`}
              >
                <span aria-hidden className="text-lg">
                  {ratingWords[r].face}
                </span>{' '}
                {ratingWords[r].label}
              </button>
            ))}
          </div>
          {t.rating ? (
            <div className="mt-3 flex flex-col gap-2">
              <label className="flex flex-col gap-1 text-sm font-medium">
                {t.rating === 'bad'
                  ? 'What went wrong? Someone will get back to you.'
                  : 'Anything to add? (optional)'}
                <textarea
                  value={comment}
                  onChange={(e) => setComment(e.target.value)}
                  rows={2}
                  maxLength={1000}
                  className="rounded-md border border-slate-300 px-3 py-2"
                  placeholder={t.rating_comment ?? ''}
                />
              </label>
              <button
                type="button"
                disabled={busy || !comment.trim()}
                onClick={() =>
                  void run('rate', { rating: t.rating, comment }).then((ok) => ok && setComment(''))
                }
                className={`${button} self-start border border-slate-300`}
              >
                Send my comment
              </button>
            </div>
          ) : null}
        </section>
      ) : null}
      <section className={card} aria-label="Messages">
        <h2 className="mb-2 font-semibold">Messages</h2>
        <ol className="flex flex-col gap-2">
          {(t.messages ?? []).map((m, i) => (
            <li
              key={i}
              className={`max-w-[85%] rounded-lg px-3 py-2 text-sm ${m.from === 'client' ? 'self-end bg-teal-50' : 'self-start bg-slate-100'}`}
            >
              <p className="mb-0.5 text-xs text-slate-500">
                {m.from === 'client' ? 'You' : m.author} ·{' '}
                {new Date(m.at).toLocaleString('en-ZA', {
                  day: 'numeric',
                  month: 'short',
                  hour: '2-digit',
                  minute: '2-digit',
                })}
              </p>
              {m.body ? <p className="whitespace-pre-wrap">{m.body}</p> : null}
              <MessagePhotos photos={m.photos} />
            </li>
          ))}
        </ol>
        <label className="mt-3 flex flex-col gap-1 text-sm font-medium">
          {t.open ? 'Add something' : 'Still a problem? Tell us and we’ll open it again'}
          <textarea
            value={body}
            onChange={(e) => setBody(e.target.value)}
            rows={3}
            maxLength={8000}
            className="rounded-md border border-slate-300 px-3 py-2"
          />
        </label>
        <div className="mt-2">
          <PhotoPicker files={photos} onChange={setPhotos} />
        </div>
        <button
          type="button"
          disabled={busy || (!body.trim() && photos.length === 0)}
          onClick={() =>
            void sendReply().then((ok) => {
              if (ok) {
                setBody('');
                setPhotos([]);
              }
            })
          }
          className={`${button} mt-2 bg-teal-700 text-white`}
        >
          <Send aria-hidden className="h-4 w-4" /> Send
        </button>
      </section>
    </Shell>
  );
}

function Gone() {
  return (
    <Shell>
      <section className={card}>
        <h1 className="text-xl font-bold">This link isn’t valid any more</h1>
        <p className="text-sm text-slate-600">
          Ask for help again and we’ll email you a new private link.
        </p>
      </section>
    </Shell>
  );
}
