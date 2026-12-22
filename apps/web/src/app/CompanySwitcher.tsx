import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Check, ChevronsUpDown, ExternalLink, Search } from 'lucide-react';
import { t } from '@uwh/i18n';
import { api, unwrap } from '../lib/api';
import { CompanyMark } from '../lib/branding';
import { useBranding, useCompanies, type Company } from '../lib/branding-context';

const RECENT_KEY = 'uwh.recentCompanies';

function readRecent(): string[] {
  try {
    const value: unknown = JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]');
    return Array.isArray(value) ? value.filter((v): v is string => typeof v === 'string') : [];
  } catch {
    return [];
  }
}

function remember(id: string) {
  try {
    localStorage.setItem(
      RECENT_KEY,
      JSON.stringify([id, ...readRecent().filter((r) => r !== id)].slice(0, 5)),
    );
  } catch {
    // Private browsing: recent companies just aren't remembered.
  }
}

/** Has its own web address, so switching opens a new address. */
function ownAddress(company: Company): string | null {
  return (
    company.addresses?.find((a) => a.is_primary && a.kind === 'custom' && a.status === 'active')
      ?.host ?? null
  );
}

/**
 * The company you're working in, and a list to switch to another one: logos,
 * most recent first, search when there are many, arrow keys to move. A company
 * with its own web address opens there, already signed in (ADR-0018).
 */
export function CompanySwitcher({ compact = false }: { compact?: boolean }) {
  const companies = useCompanies();
  const { company, setActiveCompany } = useBranding();
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [cursor, setCursor] = useState(0);
  const [busy, setBusy] = useState<string>();
  const rootRef = useRef<HTMLDivElement>(null);
  const active = useMemo(
    () => (companies.data?.data ?? []).filter((c) => !c.archived),
    [companies.data],
  );

  const ordered = useMemo(() => {
    const recent = readRecent();
    const rank = (c: Company) => {
      const i = recent.indexOf(c.id);
      return i === -1 ? 99 : i;
    };
    const q = query.trim().toLowerCase();
    return [...active]
      .filter((c) => !q || c.name.toLowerCase().includes(q))
      .sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name));
  }, [active, query]);

  useEffect(() => {
    if (!open) return;
    function onClick(event: MouseEvent) {
      if (!rootRef.current?.contains(event.target as Node)) setOpen(false);
    }
    document.addEventListener('mousedown', onClick);
    return () => {
      document.removeEventListener('mousedown', onClick);
    };
  }, [open]);

  const name = company?.name ?? t('app.name');
  if (active.length < 2) {
    return (
      <div
        className={`flex items-center gap-2 px-1 pt-1 font-bold text-white ${compact ? 'justify-center' : ''}`}
      >
        <CompanyMark company={company} />
        {compact ? null : <span className="truncate">{name}</span>}
      </div>
    );
  }

  async function choose(target: Company) {
    setBusy(target.id);
    try {
      const result = unwrap(
        await api.POST('/auth/switch-company', { body: { company_id: target.id } }),
      ) as unknown as { url: string | null };
      remember(target.id);
      if (result.url) {
        window.location.assign(result.url);
        return;
      }
      setActiveCompany(target);
      setOpen(false);
      setQuery('');
    } finally {
      setBusy(undefined);
    }
  }

  function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') setOpen(false);
    else if (event.key === 'ArrowDown') {
      event.preventDefault();
      setCursor((c) => Math.min(c + 1, ordered.length - 1));
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setCursor((c) => Math.max(c - 1, 0));
    } else if (event.key === 'Enter' && ordered[cursor]) {
      event.preventDefault();
      void choose(ordered[cursor]);
    }
  }

  return (
    <div ref={rootRef} className="relative" onKeyDown={onKey}>
      <button
        type="button"
        aria-haspopup="listbox"
        aria-expanded={open}
        title={compact ? `${name} · switch company` : undefined}
        onClick={() => {
          setOpen((o) => !o);
          setCursor(0);
        }}
        className={`flex w-full items-center gap-2 rounded-md p-1 text-left font-bold text-white hover:bg-white/10 ${compact ? 'justify-center' : ''}`}
      >
        <CompanyMark company={company} />
        {compact ? null : (
          <>
            <span className="min-w-0 flex-1">
              <span className="block truncate">{name}</span>
              <span className="block text-xs font-normal text-slate-400">Switch company</span>
            </span>
            <ChevronsUpDown aria-hidden className="h-4 w-4 text-slate-400" />
          </>
        )}
      </button>
      {open ? (
        <div className="absolute inset-x-0 top-full z-40 mt-2 min-w-56 rounded-lg border border-border bg-surface p-2 text-text shadow-xl">
          {active.length > 5 ? (
            <label className="mb-2 flex items-center gap-2 rounded-md border border-border px-2">
              <Search aria-hidden className="h-4 w-4 text-text-muted" />
              <input
                autoFocus
                value={query}
                onChange={(e) => {
                  setQuery(e.currentTarget.value);
                  setCursor(0);
                }}
                placeholder="Find a company"
                aria-label="Find a company"
                className="min-h-9 flex-1 bg-transparent text-sm outline-none"
              />
            </label>
          ) : null}
          <p className="px-2 pb-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
            Your companies
          </p>
          <ul
            role="listbox"
            aria-label="Companies"
            className="flex max-h-80 flex-col overflow-auto"
          >
            {ordered.map((c, i) => {
              const current = c.id === company?.id;
              const address = ownAddress(c);
              return (
                <li key={c.id} role="option" aria-selected={current}>
                  <button
                    type="button"
                    onClick={() => void choose(c)}
                    onMouseEnter={() => setCursor(i)}
                    disabled={busy !== undefined}
                    className={`flex w-full items-center gap-3 rounded-md px-2 py-2 text-left text-sm ${i === cursor ? 'bg-slate-100' : ''}`}
                  >
                    <span
                      className="rounded-md p-0.5"
                      style={{
                        boxShadow: c.brand_color ? `inset 0 0 0 2px ${c.brand_color}` : undefined,
                      }}
                    >
                      <CompanyMark company={c} size={28} />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold">{c.name}</span>
                      {address ? (
                        <span className="flex items-center gap-1 text-xs text-text-muted">
                          <ExternalLink aria-hidden className="h-3 w-3" /> Opens {address}
                        </span>
                      ) : null}
                    </span>
                    {busy === c.id ? (
                      <span className="text-xs text-text-muted">Opening…</span>
                    ) : current ? (
                      <Check aria-label="Current company" className="h-4 w-4 text-brand" />
                    ) : null}
                  </button>
                </li>
              );
            })}
            {ordered.length === 0 ? (
              <li className="px-2 py-3 text-sm text-text-muted">No company matches that.</li>
            ) : null}
          </ul>
        </div>
      ) : null}
    </div>
  );
}
