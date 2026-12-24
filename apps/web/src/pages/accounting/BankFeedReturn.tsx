import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { CheckCircle2, CircleAlert } from 'lucide-react';
import { Card } from '../../components/ui';
import { sendJson } from '../../lib/quotes';

type Problem = { detail?: string };

/** Where the bank sign-in comes back to (Sprint 33C): finishes linking the feed. */
export function BankFeedReturn() {
  const [params] = useSearchParams();
  const [result, setResult] = useState<{ added: number; auto_matched: number } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const started = useRef(false);
  const code = params.get('code');
  const state = params.get('state');
  const denied = params.get('error');

  useEffect(() => {
    if (started.current || !code || !state) return;
    started.current = true;
    sendJson<{ data: { added: number; auto_matched: number } }>(
      'POST',
      'accounting/bank-feed/complete',
      { code, state },
    )
      .then((r) => setResult(r.data))
      .catch((e: Problem) =>
        setError(e.detail ?? 'Something went wrong. Start again from Accounting → Bank.'),
      );
  }, [code, state]);

  const message = denied
    ? 'The bank sign-in was cancelled. Nothing was connected.'
    : !code || !state
      ? 'This page finishes connecting a bank feed. Start from Accounting → Bank.'
      : error;

  return (
    <div className="mx-auto mt-10 max-w-lg">
      <Card title="Bank feed">
        {result ? (
          <p role="status" className="flex items-start gap-2 text-sm">
            <CheckCircle2 aria-hidden className="h-5 w-5 shrink-0 text-emerald-700" />
            Connected. {result.added} transaction{result.added === 1 ? '' : 's'} came in,{' '}
            {result.auto_matched} matched by themselves. New ones arrive every few hours.
          </p>
        ) : message ? (
          <p role="alert" className="flex items-start gap-2 text-sm">
            <CircleAlert aria-hidden className="h-5 w-5 shrink-0 text-amber-700" /> {message}
          </p>
        ) : (
          <p className="text-sm text-text-muted">Connecting to your bank…</p>
        )}
        <Link
          to="/accounting"
          className="mt-4 inline-block text-sm font-semibold text-brand underline"
        >
          Back to Accounting
        </Link>
      </Card>
    </div>
  );
}
