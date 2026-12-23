import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { CornerDownLeft, Plus, Search, Sparkles, type LucideIcon } from 'lucide-react';
import { useMe } from '../lib/api';
import { can } from '../lib/permissions';
import { moduleOn } from '../lib/modules';
import { allNavItems } from './navigation';

interface Action {
  id: string;
  label: string;
  hint: string;
  icon: LucideIcon;
  run: () => void;
}

/**
 * The quick bar (Sprint 20A): go anywhere, create something, search, or ask
 * the guide, by typing a few letters. Arrow keys move, Enter goes.
 */
export function QuickBar({ onClose }: { onClose: () => void }) {
  const me = useMe();
  const navigate = useNavigate();
  const [q, setQ] = useState('');
  const [active, setActive] = useState(0);
  const input = useRef<HTMLInputElement>(null);

  useEffect(() => {
    input.current?.focus();
  }, []);

  const actions = useMemo<Action[]>(() => {
    const go = (to: string) => () => {
      navigate(to);
      onClose();
    };
    const term = q.trim().toLowerCase();
    const create: Action[] = [
      { id: 'new-job', label: 'New job', hint: 'Create', icon: Plus, run: go('/jobs?new=1') },
      {
        id: 'new-workflow',
        label: 'New workflow: describe it in your words',
        hint: 'Create',
        icon: Sparkles,
        run: go('/workflows?describe=1'),
      },
    ];
    const places: Action[] = allNavItems
      .filter(
        (i) =>
          (!i.permission || can(me.data, i.permission)) &&
          (!i.module || moduleOn(me.data, i.module)),
      )
      .map((i) => ({ id: i.to, label: i.label, hint: 'Go to', icon: i.icon, run: go(i.to), k: i }))
      .filter(({ k }) => !term || `${k.label} ${k.keywords ?? ''}`.toLowerCase().includes(term))
      .map(({ k: _k, ...a }) => a);
    const matching = [
      ...create.filter((a) => !term || a.label.toLowerCase().includes(term)),
      ...places,
    ];
    if (term.length >= 2) {
      matching.push(
        {
          id: 'search',
          label: `Search for “${q.trim()}”`,
          hint: 'Jobs, messages, documents',
          icon: Search,
          run: go(`/search?${new URLSearchParams({ q: q.trim() })}`),
        },
        {
          id: 'ask',
          label: `Ask the guide: “${q.trim()}”`,
          hint: 'Help',
          icon: Sparkles,
          run: () => {
            onClose();
            window.dispatchEvent(new CustomEvent('uwh-guide', { detail: { query: q.trim() } }));
          },
        },
      );
    }
    return matching.slice(0, 12);
  }, [q, me.data, navigate, onClose]);

  return (
    <div
      className="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4 pt-[12vh]"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-label="Quick bar"
        className="w-full max-w-xl overflow-hidden rounded-xl border border-border bg-surface shadow-2xl"
      >
        <div className="flex items-center gap-3 border-b border-border px-4">
          <Search aria-hidden className="h-5 w-5 text-text-muted" />
          <input
            ref={input}
            value={q}
            onChange={(e) => {
              setQ(e.currentTarget.value);
              setActive(0);
            }}
            onKeyDown={(e) => {
              if (e.key === 'Escape') onClose();
              if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive((a) => Math.min(a + 1, actions.length - 1));
              }
              if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive((a) => Math.max(a - 1, 0));
              }
              if (e.key === 'Enter') actions[active]?.run();
            }}
            role="combobox"
            aria-expanded="true"
            aria-controls="quickbar-list"
            aria-activedescendant={actions[active] ? `qb-${actions[active].id}` : undefined}
            aria-label="Go to, create or search"
            placeholder="Go to, create or search…"
            className="min-h-14 flex-1 bg-transparent text-base outline-none"
          />
          <kbd className="rounded border border-border px-1.5 text-xs text-text-muted">Esc</kbd>
        </div>
        <ul id="quickbar-list" role="listbox" className="max-h-[60vh] overflow-y-auto p-2">
          {actions.map((a, i) => (
            <li
              key={a.id}
              id={`qb-${a.id}`}
              role="option"
              aria-selected={i === active}
              onMouseEnter={() => setActive(i)}
              onClick={a.run}
              className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-3 text-sm ${i === active ? 'bg-brand/10' : ''}`}
            >
              <span className="flex h-8 w-8 items-center justify-center rounded-md bg-background">
                <a.icon aria-hidden className="h-4 w-4 text-brand" />
              </span>
              <span className="flex-1 font-medium">{a.label}</span>
              <span className="text-xs text-text-muted">{a.hint}</span>
              {i === active ? (
                <CornerDownLeft aria-hidden className="h-4 w-4 text-text-muted" />
              ) : null}
            </li>
          ))}
          {actions.length === 0 ? (
            <li className="px-3 py-6 text-center text-sm text-text-muted">
              Nothing matches. Type at least two letters to search.
            </li>
          ) : null}
        </ul>
      </div>
    </div>
  );
}
