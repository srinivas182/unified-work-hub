import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Check, Copy, FileCheck2, Send, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { docStatus, useClientDocs, type ClientDoc } from '../../lib/clientDocuments';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { dayLabel } from '../../lib/leave';
import { sendJson } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * FICA documents for a client (Sprint 27A): ask in one go (emailed with a
 * private link, or copy it to WhatsApp), check what arrives, send back with a
 * reason. Accepted proof of address is asked for again after 12 months.
 */
export function ClientDocuments({ clientId }: { clientId: string }) {
  const docs = useClientDocs(clientId);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [asking, setAsking] = useState(false);
  const [picked, setPicked] = useState<string[]>(['id_document', 'proof_of_address']);
  const [link, setLink] = useState<{ url: string; sent_to: string | null } | null>(null);
  const d = docs.data;
  if (!d) return null;
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['client-docs', clientId] });
  async function ask(email: boolean) {
    const r = await act.run(() =>
      sendJson<{ data: { url: string; sent_to: string | null } }>(
        'POST',
        `clients/${clientId}/documents`,
        { company_id: d!.companies[0], kinds: picked, email },
      ),
    );
    if (r) {
      setLink(r.data);
      setAsking(false);
      refresh();
    }
  }
  const open = d.documents.filter((x) => x.status !== 'expired');
  return (
    <section
      aria-label="FICA documents"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex items-center gap-2">
        <FileCheck2 aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">FICA documents</h2>
        {d.complete ? (
          <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-900">
            All on file
          </span>
        ) : null}
      </div>
      {open.length === 0 && !asking ? (
        <p className="text-sm text-text-muted">
          Nothing asked for yet. Ask once; the client sends photos from their phone, no account
          needed.
        </p>
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {open.map((doc) => (
          <DocRow key={doc.id} doc={doc} onChange={refresh} />
        ))}
      </ul>
      {link ? (
        <div
          role="status"
          className="flex flex-wrap items-center gap-2 rounded-lg bg-emerald-50 p-2 text-sm text-emerald-950"
        >
          {link.sent_to ? `Emailed to ${link.sent_to}.` : 'Link ready.'}
          <button
            type="button"
            onClick={() => void navigator.clipboard?.writeText(link.url)}
            className="inline-flex items-center gap-1 font-semibold underline"
          >
            <Copy aria-hidden className="h-3.5 w-3.5" /> Copy the link for WhatsApp
          </button>
        </div>
      ) : null}
      {asking ? (
        <div className="flex flex-col gap-2 rounded-lg bg-background p-3 text-sm">
          {d.kinds.map((k) => (
            <label key={k.key} className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={picked.includes(k.key)}
                onChange={(e) =>
                  setPicked(
                    e.target.checked ? [...picked, k.key] : picked.filter((p) => p !== k.key),
                  )
                }
                className="h-4 w-4"
              />
              {k.label}
              {k.valid_months ? (
                <span className="text-xs text-text-muted">
                  · asked again after {k.valid_months} months
                </span>
              ) : null}
            </label>
          ))}
          <div className="flex flex-wrap gap-2 pt-1">
            {d.email ? (
              <Button
                type="button"
                onClick={() => void ask(true)}
                loading={act.busy}
                disabled={!picked.length}
              >
                <Send aria-hidden className="h-4 w-4" /> Email {d.email}
              </Button>
            ) : null}
            <Button
              type="button"
              variant="secondary"
              onClick={() => void ask(false)}
              loading={act.busy}
              disabled={!picked.length}
            >
              Just make the link
            </Button>
          </div>
        </div>
      ) : (
        <Button
          type="button"
          variant="ghost"
          onClick={() => setAsking(true)}
          className="self-start"
        >
          Ask for documents
        </Button>
      )}
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </section>
  );
}

function DocRow({ doc, onChange }: { doc: ClientDoc; onChange: () => void }) {
  const act = useSubmit();
  const [why, setWhy] = useState<string | null>(null);
  async function view() {
    const url = (await getJson<{ data: { url: string } }>(`client-documents/${doc.id}/link`)).data
      .url;
    window.open(url, '_blank', 'noopener');
  }
  async function decide(accept: boolean) {
    const ok = await act.run(() =>
      sendJson(
        'POST',
        `client-documents/${doc.id}/${accept ? 'accept' : 'reject'}`,
        accept ? {} : { reason: why },
      ),
    );
    if (ok) {
      setWhy(null);
      onChange();
    }
  }
  const s = docStatus[doc.status];
  return (
    <li className="flex flex-col gap-2 py-2 text-sm">
      <div className="flex items-start gap-2">
        <span className="min-w-0 flex-1">
          <span className="block font-medium">{doc.label}</span>
          <span className="block text-xs text-text-muted">
            {doc.status === 'accepted' && doc.expires_on
              ? `Asked for again on ${dayLabel(doc.expires_on)}`
              : doc.reason
                ? `“${doc.reason}”`
                : `Asked ${dayLabel(doc.requested_on)}`}
          </span>
        </span>
        <span className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold ${s.tone}`}>
          {s.label}
        </span>
      </div>
      {doc.file_name || doc.status === 'received' ? (
        <div className="flex flex-wrap gap-3">
          {doc.file_name ? (
            <button
              type="button"
              onClick={() => void view()}
              className="text-xs font-semibold text-brand underline"
            >
              View
            </button>
          ) : null}
          {doc.status === 'received' ? (
            <>
              <button
                type="button"
                aria-label={`Accept ${doc.label}`}
                onClick={() => void decide(true)}
                className="inline-flex items-center gap-1 text-xs font-semibold text-success underline"
              >
                <Check aria-hidden className="h-3.5 w-3.5" /> Accept
              </button>
              <button
                type="button"
                aria-label={`Send back ${doc.label}`}
                onClick={() => setWhy(why === null ? '' : null)}
                className="inline-flex items-center gap-1 text-xs font-semibold text-danger underline"
              >
                <X aria-hidden className="h-3.5 w-3.5" /> Send back
              </button>
            </>
          ) : null}
        </div>
      ) : null}
      {why !== null ? (
        <div className="flex gap-2">
          <input
            aria-label="What’s wrong"
            value={why}
            onChange={(e) => setWhy(e.target.value)}
            placeholder="e.g. Older than 3 months; please send this month’s bill"
            className="min-h-10 flex-1 rounded-md border border-border px-2"
          />
          <Button
            type="button"
            variant="secondary"
            onClick={() => void decide(false)}
            disabled={why.trim().length < 3}
          >
            Send back
          </Button>
        </div>
      ) : null}
      <FormMessage message={act.message} />
    </li>
  );
}
