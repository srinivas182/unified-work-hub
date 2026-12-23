import { useEffect, useId, useState } from 'react';
import { getJson } from '../../lib/jobs';
import type { TimeJob } from '../../lib/time';

interface Found {
  id: string;
  reference: string;
  title: string;
  client_id?: string | null;
  status_category: string;
}

/** Type to find an open job in the company; Enter picks the first match. */
export function JobSearch({
  companyId,
  label,
  onPick,
  autoFocus,
}: {
  companyId: string;
  label: string;
  onPick: (job: TimeJob | null) => void;
  autoFocus?: boolean;
}) {
  const [q, setQ] = useState('');
  const [found, setFound] = useState<Found[]>([]);
  const [active, setActive] = useState(0);
  const list = useId();
  useEffect(() => {
    let live = true;
    const t = setTimeout(() => {
      getJson<{ data: Found[] }>(
        `jobs?company_id=${companyId}&open=1&per_page=8${q.trim() ? `&q=${encodeURIComponent(q.trim())}` : ''}`,
      )
        .then((r) => live && (setFound(r.data), setActive(0)))
        .catch(() => live && setFound([]));
    }, 200);
    return () => {
      live = false;
      clearTimeout(t);
    };
  }, [q, companyId]);
  const pick = (f: Found) =>
    onPick({
      id: f.id,
      reference: f.reference,
      title: f.title,
      client: Boolean(f.client_id),
      open: true,
    });
  return (
    <div className="relative">
      <input
        role="combobox"
        aria-label={label}
        aria-expanded={found.length > 0}
        aria-controls={list}
        aria-activedescendant={found[active] ? `${list}-${found[active].id}` : undefined}
        autoFocus={autoFocus}
        value={q}
        placeholder="Type a job number or name…"
        onChange={(e) => setQ(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === 'ArrowDown') setActive((a) => Math.min(a + 1, found.length - 1));
          else if (e.key === 'ArrowUp') setActive((a) => Math.max(a - 1, 0));
          else if (e.key === 'Enter' && found[active]) {
            e.preventDefault();
            pick(found[active]);
          } else if (e.key === 'Escape') onPick(null);
          else return;
          e.preventDefault();
        }}
        className="min-h-11 w-full rounded-md border border-border bg-background px-3"
      />
      {found.length ? (
        <ul
          id={list}
          role="listbox"
          className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-lg border border-border bg-surface py-1 shadow-lg"
        >
          {found.map((f, i) => (
            <li
              key={f.id}
              id={`${list}-${f.id}`}
              role="option"
              aria-selected={i === active}
              onMouseDown={(e) => {
                e.preventDefault();
                pick(f);
              }}
              className={`cursor-pointer px-3 py-2 text-sm ${i === active ? 'bg-brand/10' : ''}`}
            >
              <span className="font-mono text-xs text-text-muted">{f.reference}</span> {f.title}
              {f.client_id ? <span className="ml-2 text-xs text-text-muted">· client</span> : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
