import { memberCompanies } from '../../lib/permissions';
import { downloadFrom } from '../../lib/download';
import { useState } from 'react';
import { Download, ScrollText as ScrollTextIcon } from 'lucide-react';
import { useInfiniteQuery } from '@tanstack/react-query';
import { Button, Card, EmptyState } from '../../components/ui';
import { api, unwrap, useMe } from '../../lib/api';
import { companyNameOf, selectClass } from './people/shared';

interface AuditEvent {
  id: string;
  occurred_at: string;
  action: string;
  label: string;
  actor: { id: string | null; name: string | null; type: string };
  company_id: string | null;
  changes: Record<string, unknown>;
  ip: string | null;
  device: string | null;
}

interface Page {
  data: AuditEvent[];
  next_cursor: string | null;
}

/** Who did what, and when. Newest first. */
export function AuditLogPage() {
  const me = useMe();
  const companies = memberCompanies(me.data);
  const [companyId, setCompanyId] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [open, setOpen] = useState<string>();
  const [finance, setFinance] = useState(
    () => new URLSearchParams(window.location.search).get('area') === 'finance',
  );
  const [failed, setFailed] = useState(false);
  const filters = {
    ...(companyId ? { company_id: companyId } : {}),
    ...(from ? { from } : {}),
    ...(to ? { to } : {}),
    ...(finance ? { area: 'finance' as const } : {}),
  };

  const events = useInfiniteQuery({
    queryKey: ['audit-events', companyId, from, to, finance],
    initialPageParam: '',
    queryFn: async ({ pageParam }) =>
      unwrap(
        await api.GET('/audit-events', {
          params: {
            query: {
              ...filters,
              ...(pageParam ? { cursor: pageParam } : {}),
            },
          },
        }),
      ) as unknown as Page,
    getNextPageParam: (last) => last.next_cursor ?? undefined,
  });

  const rows = events.data?.pages.flatMap((p) => p.data) ?? [];
  const forbidden = events.error !== null && (events.error as { status?: number }).status === 403;

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <h1 className="text-2xl font-bold">Audit log</h1>
      <Card title="Filter">
        <div className="flex flex-wrap gap-3 text-sm">
          <select
            aria-label="Company"
            className={selectClass}
            value={companyId}
            onChange={(e) => setCompanyId(e.currentTarget.value)}
          >
            <option value="">All you can see</option>
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
          <label className="flex items-center gap-2">
            From{' '}
            <input
              type="date"
              className={selectClass}
              value={from}
              onChange={(e) => setFrom(e.currentTarget.value)}
            />
          </label>
          <label className="flex items-center gap-2">
            To{' '}
            <input
              type="date"
              className={selectClass}
              value={to}
              onChange={(e) => setTo(e.currentTarget.value)}
            />
          </label>
          <label className="flex min-h-10 items-center gap-2">
            <input
              type="checkbox"
              checked={finance}
              onChange={(e) => setFinance(e.currentTarget.checked)}
            />
            Money only (books, invoices, purchases, payroll)
          </label>
          <button
            type="button"
            onClick={async () =>
              setFailed(
                !(await downloadFrom(
                  `audit-events/export?${new URLSearchParams(filters).toString()}`,
                  finance ? 'Finance audit log.csv' : 'Audit log.csv',
                )),
              )
            }
            className="flex min-h-10 items-center gap-1.5 rounded-md border border-border px-3 hover:bg-background"
          >
            <Download aria-hidden className="h-4 w-4" /> Download for your accountant (CSV)
          </button>
          {failed ? (
            <span className="self-center text-red-700">That didn’t download. Try again.</span>
          ) : null}
        </div>
      </Card>

      <Card title="Events">
        {forbidden ? (
          <EmptyState
            icon={ScrollTextIcon}
            title="Not available"
            message="Ask an admin for access to the audit log."
          />
        ) : events.data && rows.length === 0 ? (
          <EmptyState
            icon={ScrollTextIcon}
            title="Nothing yet"
            message="Changes people make will show here."
          />
        ) : (
          <ul className="flex flex-col divide-y divide-border">
            {rows.map((e) => (
              <li key={e.id} className="py-2 text-sm">
                <button
                  type="button"
                  className="flex w-full items-start justify-between gap-3 text-left"
                  aria-expanded={open === e.id}
                  onClick={() => setOpen(open === e.id ? undefined : e.id)}
                >
                  <span>
                    <span className="font-semibold">{e.actor.name ?? 'System'}</span>{' '}
                    {e.label.charAt(0).toLowerCase() + e.label.slice(1)}
                    <span className="block text-xs text-text-muted">
                      {companyNameOf(companies, e.company_id)} ·{' '}
                      {new Date(e.occurred_at).toLocaleString('en-ZA')}
                    </span>
                  </span>
                  <span className="text-xs text-text-muted">{open === e.id ? 'Less' : 'More'}</span>
                </button>
                {open === e.id ? (
                  <dl className="mt-2 grid grid-cols-[8rem_1fr] gap-1 rounded-md bg-surface-muted p-3 text-xs">
                    <dt className="font-semibold">What</dt>
                    <dd className="font-mono">{e.action}</dd>
                    <dt className="font-semibold">IP address</dt>
                    <dd>{e.ip ?? '–'}</dd>
                    <dt className="font-semibold">Device</dt>
                    <dd className="break-all">{e.device ?? '–'}</dd>
                    <dt className="font-semibold">Details</dt>
                    <dd>
                      <pre className="whitespace-pre-wrap break-all">
                        {JSON.stringify(e.changes, null, 2)}
                      </pre>
                    </dd>
                  </dl>
                ) : null}
              </li>
            ))}
          </ul>
        )}
        {events.hasNextPage ? (
          <Button
            type="button"
            variant="ghost"
            className="mt-3"
            loading={events.isFetchingNextPage}
            onClick={() => void events.fetchNextPage()}
          >
            Show older
          </Button>
        ) : null}
      </Card>
    </div>
  );
}
