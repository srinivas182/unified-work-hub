import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Lock } from 'lucide-react';
import { useMe } from '../../lib/api';
import { useRates, type Rates } from '../../lib/costing';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { parseRand } from '../../lib/purchasing';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const shown = (m: number | null) => (m === null ? '' : (m / 100).toFixed(2).replace(/\.00$/, ''));

/** Hourly cost and bill rates (Sprint 24C). Close to pay, so only people who manage rates see this page. */
export function RatesPage() {
  const me = useMe();
  const ids = companiesWhere(me.data, 'time.rates.manage');
  const companies = memberCompanies(me.data).filter((c) => ids.includes(c.id));
  const [companyId, setCompanyId] = useState<string>();
  const company = companyId ?? companies[0]?.id;
  const rates = useRates(company);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [saved, setSaved] = useState<string | null>(null);
  const r = rates.data;

  async function save(
    userId: string | null,
    field: 'cost_rate_minor' | 'bill_rate_minor',
    text: string,
    current: { cost_rate_minor: number | null; bill_rate_minor: number | null },
    who: string,
  ) {
    const value = text.trim() === '' ? null : parseRand(text);
    if (value === null && text.trim() !== '') {
      setSaved(`“${text}” isn’t an amount. Type it like 450 or 450.50.`);
      return;
    }
    if (value === current[field]) return;
    const res = await act.run(() =>
      sendJson<{ data: Rates }>('PUT', 'time/rates', {
        company_id: company,
        user_id: userId,
        cost_rate_minor: current.cost_rate_minor,
        bill_rate_minor: current.bill_rate_minor,
        [field]: value,
      }),
    );
    if (res) {
      queryClient.setQueryData(['time-rates', company], res.data);
      setSaved(
        `Saved ${field === 'cost_rate_minor' ? 'cost' : 'bill'} rate for ${who}. New hours use it; hours already logged keep their rate.`,
      );
    }
  }

  const cell = (
    userId: string | null,
    row: { cost_rate_minor: number | null; bill_rate_minor: number | null },
    field: 'cost_rate_minor' | 'bill_rate_minor',
    who: string,
    placeholder: string,
  ) => (
    <td className="px-2 py-1.5">
      <div className="flex items-center rounded-md border border-border bg-background focus-within:border-brand">
        <span className="pl-2 text-sm text-text-muted">R</span>
        <input
          key={`${field}-${row[field]}`}
          aria-label={`${field === 'cost_rate_minor' ? 'Cost' : 'Bill'} rate per hour for ${who}`}
          defaultValue={shown(row[field])}
          placeholder={placeholder}
          inputMode="decimal"
          onBlur={(e) => void save(userId, field, e.currentTarget.value, row, who)}
          onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()}
          className="h-10 w-28 bg-transparent px-1.5 tabular-nums focus:outline-none"
        />
        <span className="pr-2 text-xs text-text-muted">/h</span>
      </div>
    </td>
  );

  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <Link to="/time" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Timesheet
      </Link>
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Hourly rates</h1>
          <p className="flex items-center gap-1.5 text-sm text-text-muted">
            <Lock aria-hidden className="h-3.5 w-3.5" /> Only people who manage rates can see this
            page. Others see job costs, never rates.
          </p>
        </div>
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
      </header>
      {saved ? (
        <p role="status" className="text-sm">
          {saved}
        </p>
      ) : null}
      <FormMessage message={act.message} />
      {!company ? (
        <p className="text-sm text-text-muted">You can’t manage rates in any company.</p>
      ) : !r ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : (
        <div
          role="region"
          aria-label="Rates"
          tabIndex={0}
          className="overflow-x-auto rounded-xl border border-border bg-surface shadow-sm"
        >
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-border text-left text-xs text-text-muted">
                <th scope="col" className="px-4 py-3 font-medium">
                  Who
                </th>
                <th scope="col" className="px-2 py-3 font-medium">
                  What an hour costs us
                </th>
                <th scope="col" className="px-2 py-3 font-medium">
                  What we charge clients
                </th>
              </tr>
            </thead>
            <tbody>
              <tr className="border-b border-border bg-background/60">
                <th scope="row" className="px-4 py-2 text-left font-semibold">
                  Everyone (default)
                  <span className="block text-xs font-normal text-text-muted">
                    Used when a person has no rate of their own
                  </span>
                </th>
                {cell(null, r.default, 'cost_rate_minor', 'Everyone', 'e.g. 250')}
                {cell(null, r.default, 'bill_rate_minor', 'Everyone', 'e.g. 450')}
              </tr>
              {r.people.map((p) => (
                <tr key={p.user.id} className="border-b border-border/60">
                  <th scope="row" className="px-4 py-2 text-left font-medium">
                    {p.user.name}
                  </th>
                  {cell(
                    p.user.id,
                    p,
                    'cost_rate_minor',
                    p.user.name,
                    r.default.cost_rate_minor !== null
                      ? `${shown(r.default.cost_rate_minor)} (default)`
                      : '',
                  )}
                  {cell(
                    p.user.id,
                    p,
                    'bill_rate_minor',
                    p.user.name,
                    r.default.bill_rate_minor !== null
                      ? `${shown(r.default.bill_rate_minor)} (default)`
                      : '',
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
