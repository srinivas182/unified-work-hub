import { Link, useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { BookOpen, Sparkles } from 'lucide-react';
import { Button } from '../../components/ui';
import { articleLink, useTicketArticles, type Article } from '../../lib/articles';
import type { TicketDetail } from '../../lib/desk';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * Help articles on a ticket (Sprint 25C): while it's open, published articles
 * that may answer it (send one to the client in a tap); once fixed, turn the
 * fix into an article draft for a person to check.
 */
export function TicketArticles({ jobId, canReply }: { jobId: string; canReply: boolean }) {
  const state = useTicketArticles(jobId);
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const act = useSubmit();
  const s = state.data;
  if (!s) return null;

  async function draft() {
    const r = await act.run(() =>
      sendJson<{ data: { article: Article } }>('POST', `desk/tickets/${jobId}/article`),
    );
    if (r) navigate(`/desk/articles/${r.data.article.id}`);
  }
  async function send(id: string, title: string) {
    const r = await act.run(() =>
      sendJson<{ data: TicketDetail }>('POST', `desk/tickets/${jobId}/reply`, {
        body: `This guide should help: ${title}\n${articleLink(s!.company_id, id)}`,
      }),
    );
    if (r) {
      queryClient.setQueryData(['desk-ticket', jobId], r.data);
      void queryClient.invalidateQueries({ queryKey: ['desk-ticket', jobId] });
    }
  }

  if (s.fixed) {
    return (
      <div className="flex flex-col gap-1">
        <div className="flex flex-wrap items-center gap-2">
          {s.drafted_id ? (
            <Link
              to={`/desk/articles/${s.drafted_id}`}
              className="inline-flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 text-sm font-semibold"
            >
              <BookOpen aria-hidden className="h-4 w-4" /> Open its help article
            </Link>
          ) : (
            <>
              <Button
                type="button"
                variant="secondary"
                onClick={() => void draft()}
                loading={act.busy}
              >
                <Sparkles aria-hidden className="h-4 w-4" /> Turn this fix into a help article
              </Button>
              <span className="text-xs text-text-muted">
                The AI drafts it without names or numbers; you check it before clients see it.
              </span>
            </>
          )}
        </div>
        <FormMessage message={act.message} />
      </div>
    );
  }
  if (s.articles.length === 0) return null;
  return (
    <div className="flex flex-col gap-1.5 rounded-lg bg-background p-3">
      <p className="flex items-center gap-1.5 text-sm font-semibold">
        <BookOpen aria-hidden className="h-4 w-4 text-brand" /> Articles that may answer this
      </p>
      <ul className="flex flex-col gap-1">
        {s.articles.map((a) => (
          <li key={a.id} className="flex flex-wrap items-center gap-2 text-sm">
            <Link to={`/desk/articles/${a.id}`} className="min-w-0 flex-1 truncate underline">
              {a.title}
            </Link>
            {canReply ? (
              <button
                type="button"
                onClick={() => void send(a.id, a.title)}
                disabled={act.busy}
                className="min-h-8 text-xs font-semibold text-brand underline"
              >
                Send it to the client
              </button>
            ) : null}
          </li>
        ))}
      </ul>
      <FormMessage message={act.message} />
    </div>
  );
}
