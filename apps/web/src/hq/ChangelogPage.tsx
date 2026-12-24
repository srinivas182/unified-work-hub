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
  const [today] = useState(() => new Date().toISOString().slice(0, 10));

  async function publish() {
    setBusy(true);
    try {
      await hq('POST', 'changelog', { title, body, published_on: today });
      setTitle('');
      setBody('');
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
