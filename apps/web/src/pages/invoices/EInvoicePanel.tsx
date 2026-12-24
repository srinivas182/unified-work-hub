import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Circle, FileCode2 } from 'lucide-react';
import { apiOrigin } from '../../lib/api';
import { getJson } from '../../lib/jobs';

interface EInvoiceCheck {
  ready: boolean;
  standard: string;
  missing: { field: string; fix: string }[];
}

/**
 * The invoice as a structured e-invoice (Sprint 32D): ready to download in
 * the EN 16931 / Peppol structure SARS has proposed, or a short list of what's
 * missing, in plain words.
 */
export function EInvoicePanel({
  invoiceId,
  number,
  version,
}: {
  invoiceId: string;
  number: string | null;
  version: string;
}) {
  const check = useQuery({
    queryKey: ['e-invoice', invoiceId, version],
    queryFn: async () =>
      (await getJson<{ data: EInvoiceCheck }>(`billing/invoices/${invoiceId}/e-invoice`)).data,
  });
  const c = check.data;
  if (!c) return null;
  return (
    <section
      aria-label="E-invoice"
      className="mx-auto flex w-full max-w-[860px] flex-col gap-2 rounded-lg border border-border bg-surface p-4 text-sm print:hidden"
    >
      <h2 className="font-semibold">E-invoice</h2>
      <div className="flex flex-col gap-2">
        {c.ready ? (
          <>
            <p className="flex items-center gap-2 text-success">
              <CheckCircle2 aria-hidden className="h-4 w-4" /> Ready as an e-invoice ({c.standard}).
            </p>
            <p className="text-text-muted">
              For clients whose accounting systems read e-invoices, and ready for SARS’s planned
              e-invoicing.
            </p>
            <a
              href={`${apiOrigin}/api/v1/billing/invoices/${invoiceId}/e-invoice.xml`}
              download={`${number ?? 'invoice'}.xml`}
              className="inline-flex min-h-10 items-center gap-2 self-start rounded-md border border-border px-3 font-semibold hover:bg-background"
            >
              <FileCode2 aria-hidden className="h-4 w-4" /> Download e-invoice (XML)
            </a>
          </>
        ) : (
          <>
            <p className="font-semibold">Before this can go out as an e-invoice:</p>
            <ul className="flex flex-col gap-1">
              {c.missing.map((m) => (
                <li key={m.field} className="flex items-start gap-2">
                  <Circle aria-hidden className="mt-0.5 h-4 w-4 shrink-0 text-text-muted" /> {m.fix}
                </li>
              ))}
            </ul>
          </>
        )}
      </div>
    </section>
  );
}
