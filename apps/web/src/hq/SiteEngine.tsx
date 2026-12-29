import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bot, CalendarClock, ListPlus, Sparkles, X } from 'lucide-react';
import { Button, Card } from '../components/ui';
import { FormMessage } from '../pages/auth/AuthLayout';
import { useSubmit } from '../lib/forms';
import { hq } from './client';

/**
 * HQ → Website → Content engine (Sprint 55D, ADR-0156). Every morning the AI drafts the day's
 * pages and blog posts from the topic queue; they wait for a person to check and approve.
 */

export interface EngineState {
  settings: { enabled: boolean; pages_per_day: number; blogs_per_day: number; guidance: string };
  available: boolean;
  topics: {
    id: string;
    kind: 'page' | 'blog';
    topic: string;
    keyword: string | null;
    source: string;
  }[];
}

export function ContentEngine() {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const form = useSubmit();
  const [open, setOpen] = useState(false);
  const [topic, setTopic] = useState('');
  const [kind, setKind] = useState<'blog' | 'page'>('blog');
  const engine = useQuery({
    queryKey: ['hq-site-engine'],
    queryFn: () => hq<{ data: EngineState }>('GET', 'site-engine'),
  });
  const state = engine.data?.data;
  if (!state) return null;
  const s = state.settings;
  const set = (data: EngineState) => queryClient.setQueryData(['hq-site-engine'], { data });
  const save = (over: Partial<EngineState['settings']>) =>
    form.run(async () =>
      set((await hq<{ data: EngineState }>('PUT', 'site-engine', { ...s, ...over })).data),
    );
  const blogs = state.topics.filter((t) => t.kind === 'blog').length;
  const pages = state.topics.length - blogs;
  const perWeek = (s.pages_per_day + s.blogs_per_day) * 7;

  return (
    <Card>
      <div className="flex flex-wrap items-start gap-4">
        <span className="grid h-11 w-11 place-items-center rounded-xl bg-gradient-to-br from-violet-500 to-indigo-600 text-white">
          <Sparkles aria-hidden className="h-5 w-5" />
        </span>
        <div className="min-w-56 flex-1">
          <h2 className="text-lg font-bold">Content engine</h2>
          <p className="text-sm text-text-muted">
            {s.enabled
              ? `Every morning at 05:30 it drafts ${s.pages_per_day} pages and ${s.blogs_per_day} blog posts for you to check. About ${perWeek} a week, never published without a person.`
              : 'Switched off until launch. Nothing is drafted each morning; you can still draft one now to try it.'}
          </p>
          {!state.available ? (
            <p className="mt-1 text-sm font-semibold text-amber-700">
              Add the AI key under Platform keys → AI to start drafting.
            </p>
          ) : null}
        </div>
        <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-semibold">
          <input
            type="checkbox"
            role="switch"
            checked={s.enabled}
            onChange={(e) => void save({ enabled: e.target.checked })}
            className="h-5 w-9 accent-emerald-600"
          />
          {s.enabled ? 'On' : 'Off'}
        </label>
        <Button type="button" variant="secondary" onClick={() => setOpen(!open)}>
          {open ? 'Close' : 'Settings and topics'}
        </Button>
      </div>
      <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {[
          ['Pages a day', s.pages_per_day],
          ['Blog posts a day', s.blogs_per_day],
          ['Blog topics waiting', blogs],
          ['Page topics waiting', pages],
        ].map(([l, v]) => (
          <div key={l} className="rounded-lg bg-background p-3">
            <dt className="text-xs text-text-muted">{l}</dt>
            <dd className="text-xl font-bold tabular-nums">{v}</dd>
          </div>
        ))}
      </dl>
      <FormMessage message={form.message} />
      <div className="mt-3 flex flex-wrap gap-2">
        {(['blog', 'page'] as const).map((k) => (
          <Button
            key={k}
            type="button"
            variant="secondary"
            disabled={form.busy || !state.available}
            onClick={() =>
              void form.run(async () => {
                const made = await hq<{ data: { id: string } }>('POST', 'site-engine/draft-now', {
                  kind: k,
                });
                await queryClient.invalidateQueries({ queryKey: ['hq-site-pages'] });
                await queryClient.invalidateQueries({ queryKey: ['hq-site-engine'] });
                void navigate(`/website/${made.data.id}`);
              })
            }
          >
            <Bot aria-hidden className="h-4 w-4" /> Draft a {k === 'blog' ? 'blog post' : 'page'}{' '}
            now
          </Button>
        ))}
      </div>
      {open ? (
        <div className="mt-4 grid gap-4 border-t border-border pt-4 lg:grid-cols-2">
          <div className="flex flex-col gap-3">
            <h3 className="flex items-center gap-2 font-semibold">
              <CalendarClock aria-hidden className="h-4 w-4" /> Each morning
            </h3>
            {(
              [
                ['pages_per_day', 'Pages a day'],
                ['blogs_per_day', 'Blog posts a day'],
              ] as const
            ).map(([k, l]) => (
              <label key={k} className="flex items-center justify-between gap-3 text-sm">
                {l}
                <input
                  type="number"
                  min={0}
                  max={10}
                  value={s[k]}
                  onChange={(e) => void save({ [k]: Number(e.target.value) })}
                  className="w-20 rounded-md border border-border px-2 py-1.5 text-right"
                />
              </label>
            ))}
            <label className="flex flex-col gap-1 text-sm">
              Guidance for the writer
              <textarea
                defaultValue={s.guidance}
                rows={4}
                maxLength={2000}
                placeholder="For example: use examples from Gauteng and KZN trades; mention that clients join free."
                onBlur={(e) => {
                  if (e.target.value !== s.guidance) void save({ guidance: e.target.value });
                }}
                className="rounded-md border border-border px-3 py-2"
              />
            </label>
            <p className="text-xs text-text-muted">
              Two good posts a day that you checked beat ten you didn&apos;t. Search engines reward
              pages that help people, not volume. Add a real example from your own work before you
              approve.
            </p>
          </div>
          <div className="flex flex-col gap-3">
            <h3 className="flex items-center gap-2 font-semibold">
              <ListPlus aria-hidden className="h-4 w-4" /> Topic queue
            </h3>
            <form
              className="flex flex-wrap gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                if (topic.trim().length < 5) return;
                void form.run(async () => {
                  set(
                    (
                      await hq<{ data: EngineState }>('POST', 'site-engine/topics', {
                        kind,
                        topic: topic.trim(),
                      })
                    ).data,
                  );
                  setTopic('');
                });
              }}
            >
              <select
                aria-label="Kind"
                value={kind}
                onChange={(e) => setKind(e.target.value as 'blog' | 'page')}
                className="rounded-md border border-border px-2"
              >
                <option value="blog">Blog</option>
                <option value="page">Page</option>
              </select>
              <input
                aria-label="New topic"
                value={topic}
                onChange={(e) => setTopic(e.target.value)}
                placeholder="A question your clients ask"
                className="min-w-48 flex-1 rounded-md border border-border px-3 py-2 text-sm"
              />
              <Button type="submit" disabled={form.busy}>
                Add
              </Button>
            </form>
            <ul className="max-h-72 divide-y divide-border overflow-y-auto rounded-lg border border-border">
              {state.topics.map((t) => (
                <li key={t.id} className="flex items-center gap-2 px-3 py-2 text-sm">
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs font-semibold ${t.kind === 'blog' ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700'}`}
                  >
                    {t.kind === 'blog' ? 'Blog' : 'Page'}
                  </span>
                  <span className="flex-1">{t.topic}</span>
                  {t.source === 'ai' ? (
                    <span className="text-xs text-violet-700">suggested</span>
                  ) : null}
                  <button
                    type="button"
                    aria-label={`Remove ${t.topic}`}
                    onClick={() =>
                      void form.run(async () =>
                        set(
                          (await hq<{ data: EngineState }>('DELETE', `site-engine/topics/${t.id}`))
                            .data,
                        ),
                      )
                    }
                    className="grid h-8 w-8 place-items-center rounded-md hover:bg-background"
                  >
                    <X aria-hidden className="h-4 w-4" />
                  </button>
                </li>
              ))}
            </ul>
          </div>
        </div>
      ) : null}
    </Card>
  );
}
