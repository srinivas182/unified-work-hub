import { useState, type KeyboardEvent } from 'react';
import { useQuery } from '@tanstack/react-query';
import { MessageSquareQuote } from 'lucide-react';
import { api } from '../../lib/api';
import { getJson } from '../../lib/jobs';

export interface SavedReply {
  id: string;
  company_id: string | null;
  shortcut: string;
  title: string;
  body: string;
  times_used: number;
}

export function useSavedReplies() {
  return useQuery({
    queryKey: ['saved-replies'],
    queryFn: async () => (await getJson<{ data: SavedReply[] }>('inbox/saved-replies')).data,
    staleTime: 60_000,
  });
}

/** Fills {first_name}, {name}, {my_name} and {company}. */
export function fillPlaceholders(
  body: string,
  values: { name: string | null; myName: string; company: string },
): string {
  const name = values.name?.trim() || 'there';
  return body
    .replaceAll('{first_name}', name.split(/\s+/)[0] ?? name)
    .replaceAll('{name}', name)
    .replaceAll('{my_name}', values.myName)
    .replaceAll('{company}', values.company);
}

/**
 * The "/" menu in the reply box: type "/" then part of a shortcut or title,
 * arrows to move, Enter or Tab to insert.
 */
export function useSavedReplyMenu(
  body: string,
  companyId: string | null,
  insert: (reply: SavedReply, slashAt: number) => void,
  preview: (body: string) => string = (b) => b,
) {
  const replies = useSavedReplies();
  const [pick, setPick] = useState({ query: '', index: 0 });
  const slashAt = body.lastIndexOf('/');
  const query =
    slashAt >= 0 && (slashAt === 0 || /\s/.test(body[slashAt - 1] ?? ''))
      ? body.slice(slashAt + 1)
      : null;
  const open = query !== null && !/\s/.test(query);
  const q = (query ?? '').toLowerCase();
  const matches = open
    ? (replies.data ?? [])
        .filter((r) => r.company_id === null || r.company_id === companyId)
        .filter((r) => r.shortcut.includes(q) || r.title.toLowerCase().includes(q))
        .slice(0, 6)
    : [];
  // The highlighted reply goes back to the first one whenever the words change.
  const cursor = pick.query === q ? pick.index : 0;
  const setCursor = (next: (i: number) => number) => setPick({ query: q, index: next(cursor) });

  function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>): boolean {
    if (!open || matches.length === 0) return false;
    if (event.key === 'ArrowDown') setCursor((c) => (c + 1) % matches.length);
    else if (event.key === 'ArrowUp') setCursor((c) => (c - 1 + matches.length) % matches.length);
    else if (event.key === 'Enter' || event.key === 'Tab') insert(matches[cursor]!, slashAt);
    else return false;
    event.preventDefault();
    return true;
  }

  const menu =
    open && matches.length > 0 ? (
      <ul
        role="listbox"
        aria-label="Saved replies"
        className="absolute bottom-full left-0 z-20 mb-1 w-full max-w-md overflow-hidden rounded-lg border border-border bg-surface shadow-lg"
      >
        {matches.map((r, i) => (
          <li key={r.id} role="option" aria-selected={i === cursor}>
            <button
              type="button"
              onMouseDown={(e) => {
                e.preventDefault();
                insert(r, slashAt);
              }}
              className={`flex w-full items-start gap-2 px-3 py-2 text-left text-sm ${i === cursor ? 'bg-brand/10' : 'hover:bg-background'}`}
            >
              <MessageSquareQuote aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
              <span className="min-w-0 flex-1">
                <span className="font-semibold">{r.title}</span>{' '}
                <span className="text-xs text-text-muted">/{r.shortcut}</span>
                <span className="block truncate text-xs text-text-muted">{preview(r.body)}</span>
              </span>
            </button>
          </li>
        ))}
      </ul>
    ) : null;

  return { menu, onKeyDown, count: replies.data?.length ?? 0 };
}

/** Counts a use so the most used come first next time. Never blocks sending. */
export function countUse(reply: SavedReply) {
  void api
    .POST('/inbox/saved-replies/{reply}/used', { params: { path: { reply: reply.id } } })
    .catch(() => undefined);
}
