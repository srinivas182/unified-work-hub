import { useState } from 'react';
import { useNavigate } from 'react-router';
import { FileText } from 'lucide-react';
import { useMe } from '../../lib/api';
import { companiesWhere } from '../../lib/permissions';
import { sendJson, type Quote } from '../../lib/quotes';

/**
 * "New quote" from a deal or a client's page (Sprint 22A): starts the draft
 * with the client (and the deal's value) filled in, then opens it. Shows only
 * for people who may write quotes in that company.
 */
export function StartQuote({
  companyId,
  clientId,
  dealId,
  className,
}: {
  companyId: string | null | undefined;
  clientId?: string | null;
  dealId?: string;
  className?: string;
}) {
  const me = useMe();
  const navigate = useNavigate();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const allowed = companiesWhere(me.data, 'billing.quote.manage');
  const company =
    companyId && allowed.includes(companyId) ? companyId : dealId ? undefined : allowed[0];
  if (!company) return null;

  async function start() {
    setBusy(true);
    setError(undefined);
    try {
      const made = await sendJson<{ data: Quote }>('POST', 'billing/quotes', {
        company_id: company,
        ...(clientId ? { client_id: clientId } : {}),
        ...(dealId ? { deal_id: dealId } : {}),
      });
      navigate(`/quotes/${made.data.id}`);
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'The quote couldn’t be started.');
      setBusy(false);
    }
  }

  return (
    <>
      <button
        type="button"
        onClick={() => void start()}
        disabled={busy}
        className={
          className ??
          'inline-flex min-h-9 items-center gap-1 rounded-full border border-border px-3 text-sm hover:border-brand disabled:opacity-60'
        }
      >
        <FileText aria-hidden className="h-4 w-4" />{' '}
        {busy ? 'Starting…' : dealId ? 'Make a quote' : 'New quote'}
      </button>
      {error ? <span className="text-xs text-danger">{error}</span> : null}
    </>
  );
}
