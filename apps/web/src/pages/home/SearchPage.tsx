import { Link, useSearchParams } from 'react-router';
import { Search as SearchIcon } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { Card, EmptyState } from '../../components/ui';
import { getJson } from '../../lib/jobs';
import type { SearchResults } from '../../lib/home';

/** Results from the search box: jobs, messages and documents you can see. */
export function SearchPage() {
  const [params] = useSearchParams();
  const term = (params.get('q') ?? '').trim();
  const results = useQuery({
    queryKey: ['search', term],
    queryFn: () => getJson<SearchResults>(`search?${new URLSearchParams({ q: term })}`),
    enabled: term.length >= 2,
  });
  const r = results.data;
  const none = r && r.jobs.length + r.conversations.length + r.documents.length === 0;

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Search{term ? `: “${term}”` : ''}</h1>
      {term.length < 2 ? (
        <p className="text-sm text-text-muted">Type at least two letters in the search box.</p>
      ) : null}
      {none ? (
        <EmptyState
          icon={SearchIcon}
          title="Nothing found"
          message="Try a job number (like EKA-42), a client’s name or a word from the title."
        />
      ) : null}
      {r && r.jobs.length > 0 ? (
        <Card title="Jobs">
          <ul className="flex flex-col gap-1 text-sm">
            {r.jobs.map((j) => (
              <li key={j.id}>
                <Link className="font-semibold hover:underline" to={`/jobs/${j.id}`}>
                  {j.reference} · {j.title}
                </Link>{' '}
                <span className="text-text-muted">{j.status_name}</span>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
      {r && r.conversations.length > 0 ? (
        <Card title="Messages">
          <ul className="flex flex-col gap-1 text-sm">
            {r.conversations.map((c) => (
              <li key={c.id}>
                <Link className="font-semibold hover:underline" to={`/inbox/${c.id}`}>
                  {c.subject}
                </Link>{' '}
                <span className="text-text-muted">
                  {c.channel === 'whatsapp' ? 'WhatsApp' : 'Email'} · {c.contact}
                </span>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
      {r && r.documents.length > 0 ? (
        <Card title="Documents">
          <ul className="flex flex-col gap-1 text-sm">
            {r.documents.map((d) => (
              <li key={d.id}>
                {d.job_id ? (
                  <Link className="font-semibold hover:underline" to={`/jobs/${d.job_id}`}>
                    {d.title}
                  </Link>
                ) : (
                  <span className="font-semibold">{d.title}</span>
                )}{' '}
                <span className="text-text-muted">{d.status.replaceAll('_', ' ')}</span>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
    </div>
  );
}

/** The search box in the frame. */
export function SearchBox({ onSearch }: { onSearch: (term: string) => void }) {
  return (
    <form
      role="search"
      onSubmit={(e) => {
        e.preventDefault();
        const term = String(new FormData(e.currentTarget).get('q') ?? '').trim();
        if (term.length >= 2) onSearch(term);
      }}
    >
      <label htmlFor="global-search" className="sr-only">
        Search jobs, messages and documents
      </label>
      <input
        id="global-search"
        name="q"
        type="search"
        placeholder="Search jobs, messages, documents"
        className="min-h-10 w-full rounded-md border border-white/10 bg-white/5 px-3 text-sm text-white placeholder:text-slate-400"
      />
    </form>
  );
}
