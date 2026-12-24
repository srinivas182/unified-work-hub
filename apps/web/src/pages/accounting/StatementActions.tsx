import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { BellRing, Download, Mail } from 'lucide-react';
import { Button } from '../../components/ui';
import type { AgeingRow } from '../../lib/accounting';
import { apiOrigin } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

interface StatementPreview {
  client: string;
  email: string | null;
  closing_minor: number;
}

/**
 * Send a customer their statement or remind them (Sprint 34C), from their
 * panel in Accounting → Customers.
 */
export function StatementActions({
  companyId,
  row,
  from,
  to,
  canManage,
}: {
  companyId: string;
  row: AgeingRow;
  from: string;
  to: string;
  canManage: boolean;
}) {
  const form = useSubmit();
  const [email, setEmail] = useState<string | null>(null);
  const [message, setMessage] = useState('');
  const [done, setDone] = useState<string | null>(null);
  const preview = useQuery({
    queryKey: ['statement', companyId, row.contact_id, from, to],
    queryFn: async () =>
      (
        await getJson<{ data: StatementPreview }>(
          `billing/statements/${row.contact_id}?${new URLSearchParams({ company_id: companyId, from, to }).toString()}`,
        )
      ).data,
    enabled: Boolean(row.contact_id),
  });
  const address = email ?? preview.data?.email ?? '';
  const late = row.items.filter((i) => i.days > 0 && i.kind === 'invoice');

  async function download() {
    const response = await fetch(
      `${apiOrigin}/api/v1/billing/statements/${encodeURIComponent(row.contact_id ?? '')}/pdf?${new URLSearchParams({ company_id: companyId, from, to }).toString()}`,
      {
        credentials: 'include',
      },
    );
    if (!response.ok) return;
    const url = URL.createObjectURL(await response.blob());
    const a = document.createElement('a');
    a.href = url;
    a.download = `statement-${to}.pdf`;
    a.click();
    URL.revokeObjectURL(url);
  }
  async function send() {
    const r = await form.run(() =>
      sendJson<{ data: { sent_to: string } }>(
        'POST',
        `billing/statements/${row.contact_id}/send?${new URLSearchParams({ company_id: companyId, from, to }).toString()}`,
        {
          email: address || null,
          message: message.trim() || null,
        },
      ),
    );
    if (r) setDone(`Statement sent to ${r.data.sent_to}.`);
  }
  async function remind() {
    let sent = 0;
    for (const item of late) {
      const r = await form.run(() => sendJson('POST', `billing/invoices/${item.id}/remind`));
      if (r) sent++;
    }
    if (sent > 0) setDone(`Reminder sent for ${sent} late invoice${sent === 1 ? '' : 's'}.`);
  }
  if (!row.contact_id) return null;

  return (
    <section className="flex flex-col gap-2 rounded-lg border border-border p-4">
      <h3 className="text-sm font-semibold">Statement</h3>
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" className="min-h-10" onClick={() => void download()}>
          <Download aria-hidden className="h-4 w-4" /> Download PDF
        </Button>
        {canManage && late.length > 0 ? (
          <Button
            variant="secondary"
            className="min-h-10"
            loading={form.busy}
            onClick={() => void remind()}
          >
            <BellRing aria-hidden className="h-4 w-4" /> Remind about {late.length} late invoice
            {late.length === 1 ? '' : 's'}
          </Button>
        ) : null}
      </div>
      {canManage ? (
        <div className="flex flex-col gap-2">
          <div className="flex flex-wrap items-center gap-2">
            <input
              type="email"
              value={address}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="Their email address"
              aria-label="Send the statement to"
              className="min-h-10 w-64 rounded-md border border-border bg-surface px-3 text-sm"
            />
            <Button
              className="min-h-10"
              loading={form.busy}
              disabled={!address}
              onClick={() => void send()}
            >
              <Mail aria-hidden className="h-4 w-4" /> Email the statement
            </Button>
          </div>
          <input
            value={message}
            onChange={(e) => setMessage(e.target.value)}
            maxLength={2000}
            placeholder="A note to add (optional)"
            aria-label="A note to add"
            className="min-h-10 rounded-md border border-border bg-surface px-3 text-sm"
          />
        </div>
      ) : null}
      {done ? (
        <p role="status" className="text-sm text-emerald-800">
          {done}
        </p>
      ) : null}
      <FormMessage message={form.message} />
    </section>
  );
}
