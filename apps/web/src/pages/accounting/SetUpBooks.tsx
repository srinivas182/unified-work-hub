import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
  Building,
  Briefcase,
  Hammer,
  Home,
  ShoppingBag,
  Truck,
  type LucideIcon,
} from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { monthNames, type BooksView } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

const icons: Record<string, LucideIcon> = {
  services: Briefcase,
  construction: Hammer,
  professional: Building,
  property: Home,
  logistics: Truck,
  trading: ShoppingBag,
};

function firstOfMonth(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
}

/** One step to start the books: pick the industry, the year end and the start date (Sprint 32A). */
export function SetUpBooks({
  companyId,
  view,
  onDone,
}: {
  companyId: string;
  view: BooksView;
  onDone?: (posted: number) => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [industry, setIndustry] = useState('services');
  const [yearEnd, setYearEnd] = useState(2);
  const [startsOn, setStartsOn] = useState(firstOfMonth);

  async function start() {
    const r = await form.run(() =>
      sendJson<{ data: { posted: number } }>('POST', 'accounting/books', {
        company_id: companyId,
        industry,
        year_end_month: yearEnd,
        starts_on: startsOn,
      }),
    );
    if (r) {
      onDone?.(r.data.posted ?? 0);
      await queryClient.invalidateQueries({ queryKey: ['accounting-books', companyId] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-accounts', companyId] });
    }
  }

  if (!view.can_manage) {
    return (
      <Card title="The books aren’t set up yet">
        <p className="text-sm text-text-muted">
          Ask a finance person or an owner to set them up. It takes a minute.
        </p>
      </Card>
    );
  }

  return (
    <Card title="Set up the books">
      <div className="flex flex-col gap-5 text-sm">
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-1 font-semibold">1. What kind of business is this?</legend>
          <p className="text-text-muted">
            We start you with the accounts businesses like yours use. Add and rename any time.
          </p>
          <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {view.industries.map((i) => {
              const Icon = icons[i.key] ?? Briefcase;
              const on = industry === i.key;
              return (
                <label
                  key={i.key}
                  className={`flex cursor-pointer gap-3 rounded-lg border p-3 ${on ? 'border-brand bg-brand/5 ring-2 ring-brand/30' : 'border-border hover:bg-background'}`}
                >
                  <input
                    type="radio"
                    name="industry"
                    value={i.key}
                    checked={on}
                    onChange={() => setIndustry(i.key)}
                    className="sr-only"
                  />
                  <Icon
                    aria-hidden
                    className={`mt-0.5 h-5 w-5 shrink-0 ${on ? 'text-brand' : 'text-text-muted'}`}
                  />
                  <span>
                    <span className="block font-semibold">{i.name}</span>
                    <span className="text-text-muted">{i.blurb}</span>
                  </span>
                </label>
              );
            })}
          </div>
        </fieldset>

        <div className="grid gap-4 sm:grid-cols-2">
          <label className="flex flex-col gap-1.5">
            <span className="font-semibold">2. When does your financial year end?</span>
            <select
              value={yearEnd}
              onChange={(e) => setYearEnd(Number(e.target.value))}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            >
              {monthNames.map((m, i) => (
                <option key={m} value={i + 1}>
                  End of {m}
                  {i === 1 ? ' (most South African companies)' : ''}
                </option>
              ))}
            </select>
            <span className="text-xs text-text-muted">
              It’s on your company registration or last tax return.
            </span>
          </label>
          <label className="flex flex-col gap-1.5">
            <span className="font-semibold">3. Keep the books here from</span>
            <input
              type="date"
              value={startsOn}
              onChange={(e) => setStartsOn(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            />
            <span className="text-xs text-text-muted">
              Usually the start of this month or your financial year. Bring in balances from before
              then later.
            </span>
          </label>
        </div>
        <FormMessage message={form.message} />
        <div>
          <Button onClick={() => void start()} loading={form.busy}>
            Set up the books
          </Button>
        </div>
      </div>
    </Card>
  );
}
