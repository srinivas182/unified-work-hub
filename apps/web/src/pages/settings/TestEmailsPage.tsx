import { useQuery } from '@tanstack/react-query';
import { Card } from '../../components/ui';
import { getJson } from '../../lib/jobs';

interface TestEmail {
  id: string;
  to: string[];
  subject: string;
  body: string;
  links: string[];
  codes: string[];
  sent_at: string | null;
}

const when = (iso: string | null) =>
  iso
    ? new Date(iso).toLocaleString('en-ZA', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      })
    : '';

/**
 * Settings → Test emails (test servers only, 2 Jan 2027). The sample people have made-up addresses,
 * so the hub doesn't send them email; this page shows what it would have sent, with the links and
 * codes, so testers can follow invitations, password resets and signing codes. Kept 7 days.
 */
export function TestEmailsPage() {
  const list = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['test-emails'],
    queryFn: async () => (await getJson<{ data: TestEmail[] }>('test-emails')).data,
    refetchInterval: 10000,
  });
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Test emails</h1>
        <p className="text-sm text-text-muted">
          Only on the test server. Emails to the sample people’s made-up addresses aren’t sent; they
          show here instead, newest first, for 7 days.
        </p>
      </div>
      {list.isError ? (
        <p className="text-sm text-danger">Only owners and admins on a test server can see this.</p>
      ) : null}
      {list.data?.length === 0 ? (
        <p className="text-sm text-text-muted">No test emails yet.</p>
      ) : null}
      {(list.data ?? []).map((m) => (
        <Card key={m.id} title={m.subject}>
          <p className="text-xs text-text-muted">
            To {m.to.join(', ')} · {when(m.sent_at)}
          </p>
          {m.codes.length ? (
            <p className="text-sm">
              Code: <span className="font-semibold">{m.codes.join(', ')}</span>
            </p>
          ) : null}
          {m.links.length ? (
            <ul className="flex flex-col gap-1 text-sm">
              {m.links.map((l) => (
                <li key={l} style={{ overflowWrap: 'anywhere' }}>
                  <a className="text-primary underline" href={l} target="_blank" rel="noreferrer">
                    {l}
                  </a>
                </li>
              ))}
            </ul>
          ) : null}
          <details className="text-sm">
            <summary className="cursor-pointer text-text-muted">Show the email</summary>
            <div className="mt-2" style={{ whiteSpace: 'pre-wrap' }}>
              {m.body}
            </div>
          </details>
        </Card>
      ))}
    </div>
  );
}
