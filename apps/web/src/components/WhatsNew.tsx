import { useEffect, useRef, useState } from 'react';
import { Gift, X } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { getJson } from '../lib/jobs';
import { lastSeen, markSeen, unseenCount, type ChangelogEntry } from '../lib/feedback';

/**
 * "What's new" (Sprint 30C): a gift icon with a dot when the team has shipped
 * something since you last looked; opens a short list, newest first.
 */
/** "A, B and 3 others": short enough for a line. */
function listNames(names: string[]): string {
  if (names.length <= 3)
    return names.length === 1 ? names[0]! : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
  return `${names.slice(0, 2).join(', ')} and ${names.length - 2} others`;
}

export function WhatsNew() {
  const [open, setOpen] = useState(false);
  const [seen, setSeen] = useState(lastSeen);
  // How many were new when the panel opened, so their "New" labels stay while it's open.
  const [newOnOpen, setNewOnOpen] = useState(0);
  const panel = useRef<HTMLDivElement>(null);
  const list = useQuery({
    queryKey: ['changelog'],
    queryFn: () => getJson<{ data: ChangelogEntry[] }>('changelog'),
    staleTime: 10 * 60_000,
  });
  const entries = list.data?.data ?? [];
  const fresh = unseenCount(entries, seen);

  useEffect(() => {
    if (!open) return;
    const close = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
    window.addEventListener('keydown', close);
    panel.current?.focus();
    return () => window.removeEventListener('keydown', close);
  }, [open]);

  if (entries.length === 0) return null;

  function toggle() {
    setOpen((v) => !v);
    setNewOnOpen(fresh);
    const newest = entries[0];
    if (newest) {
      markSeen(newest.id);
      setSeen(newest.id);
    }
  }

  return (
    <div className="relative">
      <button
        type="button"
        aria-label={fresh > 0 ? `What’s new (${fresh} new)` : 'What’s new'}
        aria-expanded={open}
        title="What’s new"
        onClick={toggle}
        className="relative flex h-9 w-9 items-center justify-center rounded-md hover:bg-white/10"
      >
        <Gift aria-hidden className="h-4 w-4" />
        {fresh > 0 ? (
          <span className="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-amber-400 ring-2 ring-slate-900" />
        ) : null}
      </button>
      {open ? (
        <div
          ref={panel}
          tabIndex={-1}
          role="dialog"
          aria-label="What’s new"
          className="fixed bottom-16 left-4 z-50 w-80 max-w-[90vw] rounded-lg border border-border bg-surface p-3 text-sm text-text shadow-xl"
        >
          <div className="mb-2 flex items-center justify-between">
            <h2 className="font-semibold">What’s new</h2>
            <button
              type="button"
              aria-label="Close"
              onClick={() => setOpen(false)}
              className="flex h-8 w-8 items-center justify-center rounded-md hover:bg-slate-100 dark:hover:bg-slate-800"
            >
              <X aria-hidden className="h-4 w-4" />
            </button>
          </div>
          <ul className="flex max-h-96 flex-col gap-3 overflow-y-auto">
            {entries.map((e, i) => (
              <li key={e.id} className="flex flex-col gap-0.5">
                <span className="flex items-center gap-2 font-semibold">
                  {i < newOnOpen ? (
                    <span className="rounded-full bg-amber-100 px-1.5 text-xs text-amber-800">
                      New
                    </span>
                  ) : null}
                  {e.title}
                </span>
                <span className="text-xs text-text-muted">
                  {new Date(e.published_on).toLocaleDateString('en-ZA', {
                    day: 'numeric',
                    month: 'long',
                  })}
                </span>
                <p className="whitespace-pre-wrap text-text-muted">{e.body}</p>
                {e.thanks && e.thanks.length > 0 ? (
                  <p className="text-xs text-text-muted">
                    <span aria-hidden>🙏 </span>Thanks to {listNames(e.thanks)} for asking.
                  </p>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  );
}
