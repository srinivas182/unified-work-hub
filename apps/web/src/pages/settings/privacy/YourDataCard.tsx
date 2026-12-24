import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../../../components/ui';
import { api, unwrap } from '../../../lib/api';
import { useSubmit } from '../../../lib/forms';
import { getJson } from '../../../lib/jobs';
import { shortDate, type MyPrivacy, type PrivacyRequest } from '../../../lib/privacy';
import { FormMessage } from '../../auth/AuthLayout';

/**
 * Your data (Sprint 31D): download a copy yourself, at once, and ask for it to
 * be deleted. Plain words about what happens and what the law makes us keep.
 */
export function YourDataCard() {
  const queryClient = useQueryClient();
  const copy = useSubmit();
  const remove = useSubmit();
  const [asking, setAsking] = useState(false);
  const mine = useQuery({
    queryKey: ['me-privacy'],
    queryFn: async () => (await getJson<{ data: MyPrivacy }>('me/privacy')).data,
  });
  const requests = mine.data?.requests ?? [];
  const latestCopy = requests.find((r) => r.kind === 'export');
  const deletion = requests.find((r) => r.kind === 'delete');

  async function makeCopy() {
    const made = await copy.run(async () => unwrap(await api.POST('/me/privacy/export')));
    if (made) await queryClient.invalidateQueries({ queryKey: ['me-privacy'] });
  }

  async function askToDelete(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const made = await remove.run(async () =>
      unwrap(
        await api.POST('/me/privacy/delete', {
          body: {
            note: String(data.get('note') ?? ''),
            confirm: data.get('confirm') === 'on',
          } as never,
        }),
      ),
    );
    if (made) {
      setAsking(false);
      await queryClient.invalidateQueries({ queryKey: ['me-privacy'] });
    }
  }

  return (
    <Card title="Your data">
      <div className="flex flex-col gap-5 text-sm">
        <section aria-labelledby="copy-heading" className="flex flex-col gap-2">
          <h3 id="copy-heading" className="font-semibold">
            Download a copy
          </h3>
          <p className="text-text-muted">
            Everything this workspace holds about you, in one file, right now.
            {mine.data ? ` It covers: ${mine.data.covers.join(', ').toLowerCase()}.` : ''}
          </p>
          <CopyRow request={latestCopy} days={mine.data?.export_days ?? 7} />
          <div>
            <Button variant="secondary" onClick={() => void makeCopy()} disabled={copy.busy}>
              {copy.busy ? 'Making your copy…' : latestCopy ? 'Make a new copy' : 'Make my copy'}
            </Button>
          </div>
          <FormMessage message={copy.message} />
        </section>

        <section
          aria-labelledby="delete-heading"
          className="flex flex-col gap-2 border-t border-border pt-4"
        >
          <h3 id="delete-heading" className="font-semibold">
            Delete my data
          </h3>
          <DeletionState request={deletion} />
          {deletion?.status === 'waiting' ? null : asking ? (
            <form
              onSubmit={(e) => void askToDelete(e)}
              className="flex flex-col gap-3 rounded-md border border-border p-3"
            >
              <ul className="list-disc space-y-1 pl-5 text-text-muted">
                <li>You leave this workspace and can’t sign in to it again.</li>
                <li>Your chat messages, idea notes and sign-in details here are removed.</li>
                <li>
                  Some records stay because the law says so, like staff and leave records for three
                  years. You’ll be told exactly which.
                </li>
                <li>
                  The owners have {mine.data?.answer_days ?? 30} days to answer. Download a copy
                  first if you want one.
                </li>
              </ul>
              <label className="flex flex-col gap-1.5">
                <span className="font-semibold">Anything the owners should know? (optional)</span>
                <textarea
                  name="note"
                  rows={2}
                  maxLength={1000}
                  className="rounded-md border border-border bg-surface p-2"
                />
              </label>
              <label className="flex items-start gap-2">
                <input type="checkbox" name="confirm" className="mt-1" />
                <span>
                  I understand my data in this workspace will be deleted and I can’t undo it.
                </span>
              </label>
              {remove.fieldErrors.confirm ? (
                <p role="alert" className="text-xs font-semibold text-danger">
                  {remove.fieldErrors.confirm}
                </p>
              ) : null}
              <FormMessage message={remove.message} />
              <div className="flex gap-2">
                <Button type="submit" variant="danger" disabled={remove.busy}>
                  {remove.busy ? 'Sending…' : 'Ask to delete my data'}
                </Button>
                <Button type="button" variant="ghost" onClick={() => setAsking(false)}>
                  Not now
                </Button>
              </div>
            </form>
          ) : (
            <div>
              <Button variant="ghost" onClick={() => setAsking(true)}>
                Ask to delete my data…
              </Button>
            </div>
          )}
        </section>
      </div>
    </Card>
  );
}

function CopyRow({ request, days }: { request: PrivacyRequest | undefined; days: number }) {
  if (!request) return null;
  if (request.status === 'ready' && request.download_url) {
    return (
      <p className="rounded-md bg-green-50 px-3 py-2 text-success" role="status">
        Your copy from {shortDate(request.created_at)} is ready.{' '}
        <a href={request.download_url} className="font-semibold underline">
          Download it
        </a>{' '}
        — the file is kept for {days} days, until {shortDate(request.expires_at)}.
      </p>
    );
  }
  return (
    <p className="text-text-muted">
      Your copy from {shortDate(request.created_at)} has been deleted after {days} days. Make a new
      one any time.
    </p>
  );
}

function DeletionState({ request }: { request: PrivacyRequest | undefined }) {
  if (!request) {
    return (
      <p className="text-text-muted">
        Ask the workspace’s owners to delete the personal data they hold about you.
      </p>
    );
  }
  if (request.status === 'waiting') {
    return (
      <p className="rounded-md bg-amber-50 px-3 py-2" role="status">
        <span aria-hidden>⏳ </span>You asked on {shortDate(request.created_at)}. The owners will
        answer by {shortDate(request.due_on)}. We’ll email you.
      </p>
    );
  }
  if (request.status === 'declined') {
    return (
      <div className="rounded-md bg-red-50 px-3 py-2">
        <p className="font-semibold">
          The owners said not yet, on {shortDate(request.decided_at)}.
        </p>
        <p>Their reason: {request.answer}</p>
        <p className="mt-1 text-text-muted">
          If you don’t agree, you can complain to the{' '}
          <a
            className="underline"
            href="https://inforegulator.org.za/"
            target="_blank"
            rel="noreferrer"
          >
            Information Regulator
          </a>
          , or ask again.
        </p>
      </div>
    );
  }
  return (
    <p className="text-text-muted">
      Your earlier request was done on {shortDate(request.decided_at)}.
    </p>
  );
}
