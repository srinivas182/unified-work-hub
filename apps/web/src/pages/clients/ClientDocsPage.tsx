import { useState } from 'react';
import { useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Camera, CheckCircle2, Clock, FileText } from 'lucide-react';
import { docStatus, type ClientDocsPage as Page } from '../../lib/clientDocuments';
import { getJson } from '../../lib/jobs';
import { dayLabel } from '../../lib/leave';
import { sendForm } from '../../lib/quotes';

/**
 * The client's own page (Sprint 27A), made for a phone: the documents the
 * firm needs (take a photo or upload a PDF), and where their matters stand.
 * No account; the private link is the key.
 */
export function ClientDocsPage() {
  const { token = '' } = useParams();
  const page = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['client-docs-page', token],
    retry: false,
    queryFn: async () => (await getJson<{ data: Page }>(`client-docs/${token}`)).data,
  });
  const p = page.data;
  if (page.isError) {
    return (
      <main className="mx-auto max-w-lg p-6 text-center">
        <h1 className="text-xl font-bold">This link has run out</h1>
        <p className="mt-2 text-sm text-text-muted">
          Ask the firm for a new one; it works for 30 days.
        </p>
      </main>
    );
  }
  if (!p) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  const waiting = p.documents.filter((d) => d.status === 'requested' || d.status === 'rejected');
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <header style={{ borderColor: p.company.color ?? undefined }} className="border-t-4 pt-3">
        <p className="text-sm font-semibold text-text-muted">{p.company.name}</p>
        <h1 className="text-xl font-bold">Hello {p.client.split(' ')[0]}</h1>
        <p className="text-sm text-text-muted">
          {waiting.length
            ? `We need ${waiting.length === 1 ? 'one document' : `${waiting.length} documents`} from you. A clear photo is fine.`
            : 'Thank you, we have everything we asked for.'}
        </p>
      </header>
      <section aria-label="Documents" className="flex flex-col gap-2">
        {p.documents.map((d) => (
          <Upload key={d.id} token={token} doc={d} />
        ))}
      </section>
      {p.matters.length ? (
        <section
          aria-label="Your matters"
          className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4"
        >
          <h2 className="font-semibold">Where things stand</h2>
          {p.matters.map((m) => (
            <div key={m.reference} className="text-sm">
              <p className="font-medium">{m.title}</p>
              <p className="text-xs text-text-muted">
                {m.reference} · {m.status}
                {m.next_date
                  ? ` · next: ${m.next_date.label}, ${dayLabel(m.next_date.due_on)}`
                  : ''}
              </p>
            </div>
          ))}
        </section>
      ) : null}
      <p className="text-center text-xs text-text-muted">
        Your documents are kept privately by {p.company.name}, as the law (FICA) requires.
      </p>
    </main>
  );
}

function Upload({ token, doc }: { token: string; doc: Page['documents'][number] }) {
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  async function send(file: File) {
    setBusy(true);
    setError(null);
    const form = new FormData();
    form.append('file', file);
    try {
      await sendForm(`client-docs/${token}/documents/${doc.id}`, form);
      await queryClient.invalidateQueries({ queryKey: ['client-docs-page', token] });
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t send. Try again.');
    } finally {
      setBusy(false);
    }
  }
  const done = doc.status === 'accepted' || doc.status === 'received';
  const Icon =
    doc.status === 'accepted' ? CheckCircle2 : doc.status === 'received' ? Clock : FileText;
  return (
    <div
      className={`flex flex-col gap-2 rounded-xl border p-3 ${doc.status === 'rejected' ? 'border-red-300 bg-red-50' : 'border-border bg-surface'}`}
    >
      <div className="flex items-center gap-2">
        <Icon
          aria-hidden
          className={`h-5 w-5 ${doc.status === 'accepted' ? 'text-success' : 'text-text-muted'}`}
        />
        <span className="flex-1 text-sm font-medium">{doc.label}</span>
        <span
          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${docStatus[doc.status].tone}`}
        >
          {doc.status === 'received'
            ? 'Received: being checked'
            : doc.status === 'requested'
              ? 'Needed'
              : docStatus[doc.status].label}
        </span>
      </div>
      {doc.reason ? <p className="text-sm text-red-900">“{doc.reason}”</p> : null}
      {!done || doc.status === 'received' ? (
        <label
          className={`inline-flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-lg px-3 text-sm font-semibold ${done ? 'border border-border' : 'bg-brand text-white'}`}
        >
          <Camera aria-hidden className="h-4 w-4" />{' '}
          {busy ? 'Sending…' : done ? 'Send a different one' : 'Take a photo or choose a file'}
          <input
            type="file"
            accept="image/*,application/pdf"
            capture="environment"
            aria-label={`Send ${doc.label}`}
            className="sr-only"
            disabled={busy}
            onChange={(e) => e.target.files?.[0] && void send(e.target.files[0])}
          />
        </label>
      ) : null}
      {error ? (
        <p role="alert" className="text-sm font-semibold text-danger">
          {error}
        </p>
      ) : null}
    </div>
  );
}
