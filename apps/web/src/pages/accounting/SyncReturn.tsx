import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { CheckCircle2, CircleAlert } from 'lucide-react';
import { Card } from '../../components/ui';
import { sendJson } from '../../lib/quotes';

type Problem = { detail?: string };

/** Where the Xero or QuickBooks sign-in comes back to (Sprint 36A–B): finishes connecting. */
export function SyncReturn() {
  const [params] = useSearchParams();
  const [result, setResult] = useState<{ status: string; organisations: unknown[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const started = useRef(false);
  const code = params.get('code');
  const state = params.get('state');
  const denied = params.get('error');
  const realm = params.get('realmId'); // QuickBooks names the company on the way back

  useEffect(() => {
    if (started.current || !code || !state) return;
    started.current = true;
    sendJson<{ data: { status: string; organisations: unknown[] } }>(
      'POST',
      'accounting/sync/complete',
      { code, state, ...(realm ? { realm_id: realm } : {}) },
    )
      .then((r) => setResult(r.data))
      .catch((e: Problem) =>
        setError(e.detail ?? 'Something went wrong. Start again from Accounting → Set-up → Sync.'),
      );
  }, [code, state, realm]);

  const message = denied
    ? 'The sign-in was cancelled. Nothing was connected.'
    : !code || !state
      ? 'This page finishes connecting your accounting software. Start from Accounting → Set-up → Sync.'
      : error;

  return (
    <div className="mx-auto mt-10 max-w-lg">
      <Card title="Accounting software">
        {result ? (
          <p role="status" className="flex items-start gap-2 text-sm">
            <CheckCircle2 aria-hidden className="h-5 w-5 shrink-0 text-emerald-700" />
            {result.status === 'choose'
              ? 'Signed in. Next, choose which organisation this company is.'
              : result.status === 'connected'
                ? 'Reconnected. Syncing carries on where it left off.'
                : 'Signed in. Next, choose what syncs and press Start syncing.'}
          </p>
        ) : message ? (
          <p role="alert" className="flex items-start gap-2 text-sm">
            <CircleAlert aria-hidden className="h-5 w-5 shrink-0 text-amber-700" /> {message}
          </p>
        ) : (
          <p className="text-sm text-text-muted">Connecting…</p>
        )}
        <Link
          to="/accounting?tab=sync"
          className="mt-4 inline-block text-sm font-semibold text-brand underline"
        >
          {result ? 'Continue' : 'Back to Accounting'}
        </Link>
      </Card>
    </div>
  );
}
