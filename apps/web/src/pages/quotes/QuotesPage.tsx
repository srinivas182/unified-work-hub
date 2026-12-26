import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link, useNavigate } from 'react-router';
import { FileText, Plus, Search, Settings2 } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money, sendJson, statusLabel, statusTone, useQuotes, type Quote } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** A company's quotes (Sprint 22A): newest change first, searchable, one click to start a new one. */
export function QuotesPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'billing.quote.view').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const [q, setQ] = useState('');
  const quotes = useQuotes(company, q);
  const navigate = useNavigate();
  const start = useSubmit();
  const canSettings = company
    ? companiesWhere(me.data, 'billing.settings.manage').includes(company)
    : false;

  async function newQuote() {
    if (!company) return;
    const made = await start.run(() =>
      sendJson<{ data: Quote }>('POST', 'billing/quotes', { company_id: company }),
    );
    if (made) navigate(`/quotes/${made.data.id}`);
  }

  if (me.data && companies.length === 0) {
    return (
      <EmptyState
        title="No quotes for you yet"
        message="Ask an admin to give you access to quotes."
        icon={FileText}
      />
    );
  }
  const rows = quotes.data?.quotes ?? [];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <FileText aria-hidden className="h-6 w-6 text-brand" /> Quotes
          </h1>
          <p className="text-sm text-text-muted">
            Write a quote on the page, the way the client will see it. VAT adds itself up.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          {canSettings ? (
            <Link
              to={`/settings/billing${company ? `?company=${company}` : ''}`}
              className="inline-flex min-h-10 items-center gap-1 rounded-md border border-border bg-surface px-3 text-sm hover:border-brand"
            >
              <Settings2 aria-hidden className="h-4 w-4" /> Details and terms
            </Link>
          ) : null}
          {quotes.data?.can_manage ? (
            <Button type="button" onClick={() => void newQuote()} loading={start.busy}>
              <Plus aria-hidden className="h-4 w-4" /> New quote
            </Button>
          ) : null}
        </div>
      </header>
      {company ? <ModuleKpis module="quotes" companyId={company} /> : null}
      <FormMessage message={start.message} />

      <label className="relative max-w-sm">
        <span className="sr-only">Search quotes</span>
        <Search
          aria-hidden
          className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-text-muted"
        />
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Number, client or title"
          className="min-h-10 w-full rounded-md border border-border bg-surface pr-2 pl-8 text-sm"
        />
      </label>

      {quotes.isLoading ? (
        <p className="text-sm text-text-muted">Loading quotes…</p>
      ) : rows.length === 0 ? (
        <EmptyState
          title={q ? 'No quotes match' : 'No quotes yet'}
          message={
            q
              ? 'Try a client’s name or a quote number.'
              : 'Start one here, or from a deal on the sales board or a client’s page.'
          }
          icon={FileText}
          action={
            !q && quotes.data?.can_manage ? (
              <Button type="button" onClick={() => void newQuote()} loading={start.busy}>
                <Plus aria-hidden className="h-4 w-4" /> New quote
              </Button>
            ) : undefined
          }
        />
      ) : (
        <ul className="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-sm">
          {rows.map((r) => (
            <li key={r.id}>
              <Link
                to={`/quotes/${r.id}`}
                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-background"
              >
                <span className="w-24 font-mono text-sm text-text-muted">{r.number}</span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">
                    {r.client_name ?? r.bill_to_name ?? 'No client yet'}
                  </span>
                  <span className="block truncate text-sm text-text-muted">
                    {r.title ?? 'Untitled'}
                  </span>
                </span>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-semibold ${statusTone[statusLabel(r.status, r.expired)] ?? ''}`}
                >
                  {statusLabel(r.status, r.expired)}
                </span>
                <span className="w-32 text-right font-semibold tabular-nums">
                  {money(r.total_minor)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
