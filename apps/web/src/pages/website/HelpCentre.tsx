import { useMemo, useState } from 'react';
import { Link, useParams } from 'react-router';
import { ArrowLeft, BookOpen, Lightbulb, MapPin, Search } from 'lucide-react';
import { HELP_ARTICLES, HELP_CATEGORIES, type HelpArticle } from './helpArticles';

const find = (q: string) => {
  const words = q
    .toLowerCase()
    .split(/\s+/)
    .filter((w) => w.length > 1);
  if (words.length === 0) return [];
  return HELP_ARTICLES.map((a) => {
    const text =
      `${a.title} ${a.summary} ${a.body.map((b) => ('p' in b ? b.p : 'tip' in b ? b.tip : b.steps.join(' '))).join(' ')}`.toLowerCase();
    return {
      a,
      score: words.reduce(
        (n, w) => n + (a.title.toLowerCase().includes(w) ? 3 : 0) + (text.includes(w) ? 1 : 0),
        0,
      ),
    };
  })
    .filter((x) => x.score > 0)
    .sort((x, y) => y.score - x.score)
    .map((x) => x.a);
};

/** The help centre for people using Unified Work Hub (Sprint 51, ADR-0144). Public: /help-centre. */
export function HelpCentrePage() {
  const [q, setQ] = useState('');
  const results = useMemo(() => find(q), [q]);
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-10">
      <header className="flex flex-col gap-3 text-center">
        <BookOpen aria-hidden className="mx-auto h-10 w-10 text-brand" />
        <h1 className="text-3xl font-bold">How can we help?</h1>
        <label className="relative mx-auto w-full max-w-xl">
          <span className="sr-only">Search the help centre</span>
          <Search
            aria-hidden
            className="absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-text-muted"
          />
          <input
            type="search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="Search: import staff, approvals, WhatsApp…"
            className="min-h-12 w-full rounded-full border border-border bg-surface pl-11 pr-4 text-base shadow-sm"
          />
        </label>
      </header>
      {q.trim() ? (
        <section aria-label="Search results" className="flex flex-col gap-2">
          {results.length === 0 ? (
            <p className="text-center text-text-muted">
              Nothing found. Try other words, or WhatsApp us from the app.
            </p>
          ) : null}
          {results.map((a) => (
            <ArticleLink key={a.slug} a={a} />
          ))}
        </section>
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {HELP_CATEGORIES.map((c) => (
            <section
              key={c}
              aria-label={c}
              className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4"
            >
              <h2 className="text-lg font-semibold">{c}</h2>
              <ul className="flex flex-col gap-1">
                {HELP_ARTICLES.filter((a) => a.category === c).map((a) => (
                  <li key={a.slug}>
                    <Link
                      to={`/help-centre/${a.slug}`}
                      className="text-sm font-medium text-brand hover:underline"
                    >
                      {a.title}
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}
    </div>
  );
}

function ArticleLink({ a }: { a: HelpArticle }) {
  return (
    <Link
      to={`/help-centre/${a.slug}`}
      className="flex flex-col rounded-lg border border-border bg-surface p-3 hover:border-brand"
    >
      <span className="font-semibold">{a.title}</span>
      <span className="text-sm text-text-muted">{a.summary}</span>
    </Link>
  );
}

export function HelpCentreArticlePage() {
  const { slug } = useParams();
  const a = HELP_ARTICLES.find((x) => x.slug === slug);
  const related = a
    ? HELP_ARTICLES.filter((x) => x.category === a.category && x.slug !== a.slug).slice(0, 3)
    : [];
  if (!a) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-10">
        <p>That article isn’t here.</p>
        <Link to="/help-centre" className="text-brand underline">
          Back to the help centre
        </Link>
      </div>
    );
  }
  return (
    <article className="mx-auto flex max-w-3xl flex-col gap-5 px-4 py-10 leading-relaxed">
      <Link to="/help-centre" className="flex items-center gap-1 text-sm font-semibold text-brand">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Help centre
      </Link>
      <header className="flex flex-col gap-2">
        <p className="text-sm text-text-muted">{a.category}</p>
        <h1 className="text-3xl font-bold">{a.title}</h1>
        <p className="text-lg text-text-muted">{a.summary}</p>
        {a.where ? (
          <p className="flex items-center gap-2 self-start rounded-full bg-brand/10 px-3 py-1 text-sm font-medium text-brand">
            <MapPin aria-hidden className="h-4 w-4" /> {a.where}
          </p>
        ) : null}
      </header>
      {a.body.map((b, i) =>
        'p' in b ? (
          <p key={i}>{b.p}</p>
        ) : 'steps' in b ? (
          <ol key={i} className="flex flex-col gap-2">
            {b.steps.map((s, j) => (
              <li key={s} className="flex gap-3">
                <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-white">
                  {j + 1}
                </span>
                <span className="pt-0.5">{s}</span>
              </li>
            ))}
          </ol>
        ) : (
          <p
            key={i}
            className="flex gap-2 rounded-lg bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
          >
            <Lightbulb aria-hidden className="mt-0.5 h-5 w-5 shrink-0" /> {b.tip}
          </p>
        ),
      )}
      {related.length > 0 ? (
        <section aria-label="Related" className="flex flex-col gap-2 border-t border-border pt-4">
          <h2 className="font-semibold">Also in {a.category}</h2>
          {related.map((r) => (
            <ArticleLink key={r.slug} a={r} />
          ))}
        </section>
      ) : null}
    </article>
  );
}
