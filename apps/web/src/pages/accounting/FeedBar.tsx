import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { RefreshCw, Rss } from 'lucide-react';
import { Link } from 'react-router';
import { ago, useBankFeed, type BankAccountView } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

/** The bank feed for one account (Sprint 33C): connect, fetch now, reconnect or disconnect. */
export function FeedBar({ account, canManage }: { account: BankAccountView; canManage: boolean }) {
  const queryClient = useQueryClient();
  const feed = useBankFeed(account.id);
  const form = useSubmit();
  const [fetched, setFetched] = useState<{ added: number; auto_matched: number } | null>(null);
  const [now] = useState(() => Date.now());
  const f = feed.data?.feed;

  async function connect() {
    const r = await form.run(() =>
      sendJson<{ data: { url: string } }>(
        'POST',
        `accounting/bank-accounts/${account.id}/feed/connect`,
        {
          redirect_uri: `${window.location.origin}/accounting/bank-feed`,
        },
      ),
    );
    if (r) window.location.assign(r.data.url);
  }
  async function sync() {
    const r = await form.run(() =>
      sendJson<{ data: { added: number; auto_matched: number } }>(
        'POST',
        `accounting/bank-accounts/${account.id}/feed/sync`,
      ),
    );
    if (r) setFetched(r.data);
    void queryClient.invalidateQueries({ queryKey: ['bank-feed', account.id] });
    void queryClient.invalidateQueries({ queryKey: ['bank-lines', account.id] });
    void queryClient.invalidateQueries({ queryKey: ['bank-accounts', account.company_id] });
  }
  async function disconnect() {
    if (
      !(await confirmAction(
        'Disconnect the bank feed? Lines already brought in stay; new ones stop coming in.',
      ))
    )
      return;
    if (
      (await form.run(() => sendJson('DELETE', `accounting/bank-accounts/${account.id}/feed`))) !==
      undefined
    ) {
      void queryClient.invalidateQueries({ queryKey: ['bank-feed', account.id] });
    }
  }
  if (!feed.data) return null;

  return (
    <div className="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-background px-3 py-2 text-sm">
      <Rss aria-hidden className="h-4 w-4 text-brand" />
      {f ? (
        f.status === 'reconnect' ? (
          <>
            <span className="font-semibold text-amber-900">
              The bank asked you to sign in again.
            </span>
            {canManage ? (
              <button
                type="button"
                className="font-semibold text-brand underline"
                onClick={() => void connect()}
              >
                Reconnect
              </button>
            ) : null}
          </>
        ) : (
          <>
            <span>
              <span className="font-semibold">Bank feed on</span> · transactions come in by
              themselves · last fetched {ago(f.last_synced_at, now)}
            </span>
            {f.last_error ? <span className="text-amber-900">{f.last_error}</span> : null}
            {fetched ? (
              <span role="status" className="text-emerald-800">
                {fetched.added === 0
                  ? 'Nothing new.'
                  : `${fetched.added} new, ${fetched.auto_matched} matched by themselves.`}
              </span>
            ) : null}
            {canManage ? (
              <span className="ml-auto flex items-center gap-3">
                <button
                  type="button"
                  className="inline-flex items-center gap-1 underline"
                  onClick={() => void sync()}
                  disabled={form.busy}
                >
                  <RefreshCw
                    aria-hidden
                    className={`h-3.5 w-3.5 ${form.busy ? 'animate-spin' : ''}`}
                  />{' '}
                  Get new transactions
                </button>
                <button
                  type="button"
                  className="text-xs text-text-muted underline"
                  onClick={() => void disconnect()}
                >
                  Turn off
                </button>
              </span>
            ) : null}
          </>
        )
      ) : feed.data.available ? (
        <>
          <span>
            Skip the downloads: connect a bank feed and transactions come in by themselves.
          </span>
          {canManage ? (
            <button
              type="button"
              className="font-semibold text-brand underline"
              onClick={() => void connect()}
            >
              Connect a bank feed
            </button>
          ) : null}
        </>
      ) : (
        <span>
          Bank feeds bring transactions in by themselves.{' '}
          <Link to="/integrations" className="font-semibold text-brand underline">
            Connect Stitch under Integrations
          </Link>
        </span>
      )}
      <FormMessage message={form.message} />
    </div>
  );
}
