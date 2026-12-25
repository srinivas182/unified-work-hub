import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { hq } from './client';
import { useHqCan } from './hooks';

interface Entry {
  id: string;
  title: string;
  body: string;
  published_on: string;
  thanks?: string[];
}

interface Shipped {
  id: string;
  kind: 'idea' | 'issue';
  title: string;
  workspace: string | null;
  credit: string | null;
  total_votes: number;
}

/** What's new: written here, shown in every workspace behind the gift icon (Sprint 30C). */
export function ChangelogPage() {
  const canPublish = useHqCan('features.manage');
  const queryClient = useQueryClient();
  const list = useQuery({
    queryKey: ['hq-changelog'],
    queryFn: () => hq<{ data: Entry[] }>('GET', 'changelog'),
  });
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);
  // Sprint 46B: the shipped ideas and issues this note is about, so it thanks the people behind them.
  const [picked, setPicked] = useState<string[]>([]);
  const shipped = useQuery({
    queryKey: ['hq-feedback', 'done'],
    queryFn: () => hq<{ data: Shipped[] }>('GET', 'feedback?status=done'),
    enabled: canPublish,
  });
  const done = (shipped.data?.data ?? []).slice(0, 12);
  const thanks = [
    ...new Set(
      done.filter((d) => picked.includes(d.id) && d.credit).map((d) => d.credit as string),
    ),
  ].sort();
  const [today] = useState(() => new Date().toISOString().slice(0, 10));

  async function publish() {
    setBusy(true);
    try {
      await hq('POST', 'changelog', { title, body, published_on: today, feedback_ids: picked });
      setTitle('');
      setBody('');
      setPicked([]);
      await queryClient.invalidateQueries({ queryKey: ['hq-changelog'] });
    } finally {
      setBusy(false);
    }
  }

  async function remove(id: string) {
    await hq('DELETE', `changelog/${id}`);
    await queryClient.invalidateQueries({ queryKey: ['hq-changelog'] });
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">What’s new</h1>
        <p className="text-sm text-text-muted">
          Short notes on what shipped. Every workspace sees them behind the gift icon, with a dot
          until they’ve looked. Moving an idea to Done tells its voters on its own.
        </p>
      </div>
      {canPublish ? (
        <Card title="Publish a note">
          <div className="flex flex-col gap-2 text-sm">
            <input
              aria-label="Title"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              placeholder="For example: voice notes on jobs"
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            />
            <textarea
              aria-label="What changed"
              rows={3}
              value={body}
              onChange={(e) => setBody(e.target.value)}
              placeholder="One or two plain sentences: what you can do now."
              className="rounded-md border border-border bg-surface p-2"
            />
            {done.length > 0 ? (
              <fieldset className="flex flex-col gap-1 rounded-md border border-border p-2">
                <legend className="px-1 text-xs text-text-muted">
                  What does this ship? People who chose to be named are thanked.
                </legend>
                {done.map((d) => (
                  <label key={d.id} className="flex items-center gap-2">
                    <input
                      type="checkbox"
                      checked={picked.includes(d.id)}
                      onChange={(e) =>
                        setPicked((p) =>
                          e.target.checked ? [...p, d.id] : p.filter((x) => x !== d.id),
                        )
                      }
                    />
                    <span className="min-w-0 flex-1 truncate">
                      {d.title}{' '}
                      <span className="text-xs text-text-muted">
                        · {d.kind === 'idea' ? `${d.total_votes} votes` : 'issue'}
                        {d.workspace ? ` · ${d.workspace}` : ''}
                      </span>
                    </span>
                    {d.credit ? (
                      <span className="rounded-full bg-amber-100 px-2 text-xs text-amber-900">
                        {d.credit}
                      </span>
                    ) : null}
                  </label>
                ))}
              </fieldset>
            ) : null}
            {thanks.length > 0 ? (
              <p className="text-xs text-text-muted">
                Workspaces will see: “Thanks to{' '}
                {thanks.length > 1
                  ? `${thanks.slice(0, -1).join(', ')} and ${thanks.at(-1)}`
                  : thanks[0]}{' '}
                for asking.”
              </p>
            ) : null}
            <Button
              className="self-start"
              loading={busy}
              disabled={title.trim().length < 3 || body.trim() === ''}
              onClick={() => void publish()}
            >
              Publish to every workspace
            </Button>
          </div>
        </Card>
      ) : null}
      <Card title="Published">
        <ul className="flex flex-col divide-y divide-border text-sm">
          {(list.data?.data ?? []).map((e) => (
            <li key={e.id} className="flex items-start gap-3 py-3">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{e.title}</p>
                <p className="text-xs text-text-muted">{e.published_on}</p>
                <p className="whitespace-pre-wrap text-text-muted">{e.body}</p>
                {e.thanks && e.thanks.length > 0 ? (
                  <p className="text-xs text-text-muted">Thanks to {e.thanks.join(', ')}</p>
                ) : null}
              </div>
              {canPublish ? (
                <button
                  type="button"
                  aria-label={`Remove ${e.title}`}
                  onClick={() => void remove(e.id)}
                  className="flex h-9 w-9 items-center justify-center rounded-md hover:bg-slate-100 dark:hover:bg-slate-800"
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </button>
              ) : null}
            </li>
          ))}
          {list.data?.data.length === 0 ? (
            <li className="py-3 text-text-muted">Nothing published yet.</li>
          ) : null}
        </ul>
      </Card>
    </div>
  );
}
