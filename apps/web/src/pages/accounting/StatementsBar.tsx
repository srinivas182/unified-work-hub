import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarClock, Mails } from 'lucide-react';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/** Statements for everyone who owes, now or each month (Sprint 34C). */
export function StatementsBar({
  companyId,
  asAt,
  canManage,
}: {
  companyId: string;
  asAt: string;
  canManage: boolean;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [result, setResult] = useState<{ sent: number; skipped: string[] } | null>(null);
  const schedule = useQuery({
    queryKey: ['statement-schedule', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: { day: number | null } }>(
          `billing/statements/schedule?company_id=${companyId}`,
        )
      ).data,
  });
  async function sendAll() {
    const r = await form.run(() =>
      sendJson<{ data: { sent: number; skipped: string[] } }>(
        'POST',
        'billing/statements/send-all',
        { company_id: companyId, as_at: asAt },
      ),
    );
    if (r) setResult(r.data);
  }
  async function setDay(day: string) {
    const r = await form.run(() =>
      sendJson<{ data: { day: number | null } }>('PUT', 'billing/statements/schedule', {
        company_id: companyId,
        day: day === '' ? null : Number(day),
      }),
    );
    if (r) queryClient.setQueryData(['statement-schedule', companyId], r.data);
  }
  if (!canManage) return null;

  return (
    <div className="flex flex-col gap-1 rounded-md bg-background px-3 py-2 text-sm">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
        <button
          type="button"
          onClick={() => void sendAll()}
          disabled={form.busy}
          className="inline-flex items-center gap-1 font-semibold text-brand underline"
        >
          <Mails aria-hidden className="h-4 w-4" /> Email statements to everyone who owes
        </button>
        <label className="ml-auto inline-flex items-center gap-2">
          <CalendarClock aria-hidden className="h-4 w-4 text-text-muted" />
          Each month, by themselves:
          <select
            aria-label="Send statements each month on"
            value={schedule.data?.day ?? ''}
            onChange={(e) => void setDay(e.target.value)}
            className="min-h-9 rounded-md border border-border bg-surface px-2"
          >
            <option value="">Off</option>
            {[1, 2, 3, 5, 7, 10, 15, 20, 25, 28].map((d) => (
              <option key={d} value={d}>
                on the {d}
                {d === 1 ? 'st' : d === 2 ? 'nd' : d === 3 ? 'rd' : 'th'}
              </option>
            ))}
          </select>
        </label>
      </div>
      {result ? (
        <p role="status" className="text-emerald-800">
          {result.sent} statement{result.sent === 1 ? '' : 's'} sent.
          {result.skipped.length > 0
            ? ` No email address for ${result.skipped.join(', ')}; open them to add one.`
            : ''}
        </p>
      ) : null}
      <FormMessage message={form.message} />
    </div>
  );
}
