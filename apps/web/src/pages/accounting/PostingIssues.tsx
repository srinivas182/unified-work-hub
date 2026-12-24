import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import { Link } from 'react-router';
import { Button } from '../../components/ui';
import { sourceLink, usePostingIssues } from '../../lib/accounting';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * Anything that couldn't post by itself shows at the top of the books with
 * the reason and Try again, so nobody has to remember to check (Sprint 32C).
 */
export function PostingIssues({
  companyId,
  canManage,
  posted,
}: {
  companyId: string;
  canManage: boolean;
  posted: number | null;
}) {
  const queryClient = useQueryClient();
  const issues = usePostingIssues(companyId);
  const form = useSubmit();
  const list = issues.data ?? [];
  async function retry() {
    const r = await form.run(() =>
      sendJson<{ data: { posted: number; issues: number } }>('POST', 'accounting/catch-up', {
        company_id: companyId,
      }),
    );
    if (r) {
      await queryClient.invalidateQueries({ queryKey: ['accounting-issues', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['accounting-journals', companyId] });
      void queryClient.invalidateQueries({ queryKey: ['accounting-tb', companyId] });
    }
  }
  return (
    <>
      {posted !== null ? (
        <p
          role="status"
          className="flex items-center gap-2 rounded-md bg-green-50 px-3 py-2 text-sm text-success"
        >
          <CheckCircle2 aria-hidden className="h-4 w-4" />
          {posted === 0
            ? 'The books are set up. Invoices, payments and supplier invoices will post here as they happen.'
            : `The books are set up, and ${posted} invoice${posted === 1 ? '' : 's'}, payment${posted === 1 ? '' : 's'} and supplier invoice${posted === 1 ? '' : 's'} since the start date are already in.`}
        </p>
      ) : null}
      {list.length > 0 ? (
        <section
          aria-label="Couldn’t post"
          className="flex flex-col gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm"
        >
          <p className="flex items-center gap-2 font-semibold">
            <AlertTriangle aria-hidden className="h-4 w-4 text-warning" />
            {list.length === 1
              ? '1 thing couldn’t post to the books'
              : `${list.length} things couldn’t post to the books`}
          </p>
          <ul className="flex flex-col gap-1">
            {list.map((i) => {
              const href = sourceLink(i.source_type, i.source_id);
              return (
                <li key={i.id}>
                  {href ? (
                    <Link to={href} className="font-medium underline">
                      {i.label}
                    </Link>
                  ) : (
                    <span className="font-medium">{i.label}</span>
                  )}
                  : {i.problem}
                </li>
              );
            })}
          </ul>
          {canManage ? (
            <div>
              <Button variant="secondary" onClick={() => void retry()} loading={form.busy}>
                Try again
              </Button>
            </div>
          ) : null}
          <FormMessage message={form.message} />
        </section>
      ) : null}
    </>
  );
}
