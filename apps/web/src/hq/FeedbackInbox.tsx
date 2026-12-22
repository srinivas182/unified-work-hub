import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '../components/ui';
import { hq } from './client';
import { useHqCan } from './hooks';

interface HqFeedback {
  id: string;
  kind: 'idea' | 'issue';
  title: string;
  details: string | null;
  page: string | null;
  votes: number;
  status: string;
  reply: string | null;
  workspace: string | null;
  updated_at: string | null;
}

const statuses = {
  new: 'New',
  planned: 'Planned',
  working: 'Being worked on',
  done: 'Done',
  declined: 'Not planned',
} as const;

/** Ideas and issues from every workspace, most votes first (ADR-0033). Answers go back to the workspace. */
export function FeedbackInboxPage() {
  const [kind, setKind] = useState<'idea' | 'issue'>('idea');
  const canAnswer = useHqCan('features.manage');
  const queryClient = useQueryClient();
  const items = useQuery({
    queryKey: ['hq-feedback', kind],
    queryFn: () => hq<{ data: HqFeedback[] }>('GET', `feedback?kind=${kind}`),
  });

  async function answer(id: string, status: string, reply: string | null) {
    await hq('PUT', `feedback/${id}`, { status, reply });
    await queryClient.invalidateQueries({ queryKey: ['hq-feedback'] });
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <h1 className="text-2xl font-bold">Ideas and issues</h1>
      <div className="flex gap-2">
        {(['idea', 'issue'] as const).map((k) => (
          <button
            key={k}
            onClick={() => setKind(k)}
            className={`rounded-md px-3 py-1.5 text-sm font-semibold ${kind === k ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {k === 'idea' ? 'Ideas' : 'Issues'}
          </button>
        ))}
      </div>
      <Card>
        <ul className="flex flex-col divide-y divide-border">
          {(items.data?.data ?? []).map((f) => (
            <li key={f.id} className="flex flex-col gap-1 py-3 text-sm">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-semibold">
                  {f.kind === 'idea' ? `▲ ${f.votes} · ` : ''}
                  {f.title}
                </span>
                {canAnswer ? (
                  <select
                    aria-label={`Status of ${f.title}`}
                    className="min-h-8 rounded-md border border-border bg-surface px-1 text-xs"
                    value={f.status}
                    onChange={(e) => void answer(f.id, e.target.value, f.reply)}
                  >
                    {Object.entries(statuses).map(([k, v]) => (
                      <option key={k} value={k}>
                        {v}
                      </option>
                    ))}
                  </select>
                ) : (
                  <span className="text-xs">
                    {statuses[f.status as keyof typeof statuses] ?? f.status}
                  </span>
                )}
              </div>
              {f.details ? (
                <p className="whitespace-pre-wrap text-text-muted">{f.details}</p>
              ) : null}
              <span className="text-xs text-text-muted">
                {f.workspace ?? 'A workspace'}
                {f.page ? ` · ${f.page}` : ''}
              </span>
              {canAnswer ? (
                <input
                  aria-label={`Reply to ${f.title}`}
                  defaultValue={f.reply ?? ''}
                  placeholder="Reply to the workspace (optional)"
                  className="min-h-9 rounded-md border border-border bg-surface px-2 text-xs"
                  onBlur={(e) => {
                    if (e.target.value !== (f.reply ?? ''))
                      void answer(f.id, f.status, e.target.value || null);
                  }}
                />
              ) : null}
            </li>
          ))}
          {items.data?.data.length === 0 ? (
            <li className="py-3 text-sm text-text-muted">Nothing yet.</li>
          ) : null}
        </ul>
      </Card>
    </div>
  );
}
