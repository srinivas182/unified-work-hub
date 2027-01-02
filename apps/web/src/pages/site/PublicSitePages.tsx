import { useState } from 'react';
import { useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, XCircle } from 'lucide-react';
import { rand } from '../../lib/costing';
import { getJson } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';

interface VariationPage {
  company: { name: string; color: string };
  job: string | null;
  number: number;
  title: string;
  description: string | null;
  amount_minor: number;
  extra_days: number;
  status: 'sent' | 'approved' | 'declined' | 'draft';
  photos: string[];
  decided_by: string | null;
  note: string | null;
  approved_so_far_minor: number;
}

/** The client approves or declines a variation from a WhatsApp or email link (Sprint 27B). */
export function PublicVariationPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const page = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['variation', token],
    retry: false,
    queryFn: async () => (await getJson<{ data: VariationPage }>(`variation-links/${token}`)).data,
  });
  const [name, setName] = useState('');
  const [declining, setDeclining] = useState(false);
  const [note, setNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const v = page.data;
  async function decide(approve: boolean) {
    setBusy(true);
    setError(null);
    try {
      await sendJson('POST', `variation-links/${token}/decide`, {
        decision: approve ? 'approve' : 'decline',
        name,
        note: approve ? null : note,
      });
      await queryClient.invalidateQueries({ queryKey: ['variation', token] });
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t go through. Try again.');
    } finally {
      setBusy(false);
    }
  }
  if (page.isError) return <Gone />;
  if (!v) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  const input = 'min-h-12 w-full rounded-lg border border-border bg-white px-3 text-base';
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <header style={{ borderColor: v.company.color }} className="border-t-4 pt-3">
        <p className="text-sm font-semibold text-text-muted">{v.company.name}</p>
        <h1 className="text-xl font-bold">
          Variation {v.number}: {v.title}
        </h1>
        {v.job ? <p className="text-sm text-text-muted">{v.job}</p> : null}
      </header>
      {v.photos.length ? (
        <div className="flex gap-2 overflow-x-auto">
          {v.photos.map((p) => (
            <img key={p} src={p} alt="" className="h-40 rounded-lg object-cover" />
          ))}
        </div>
      ) : null}
      {v.description ? <p className="text-sm">{v.description}</p> : null}
      <div className="rounded-xl border border-border bg-surface p-4">
        <p className="text-3xl font-bold">{rand(v.amount_minor)}</p>
        <p className="text-sm text-text-muted">
          excl. VAT
          {v.extra_days
            ? ` · adds ${v.extra_days} ${v.extra_days === 1 ? 'day' : 'days'} to the work`
            : ''}
        </p>
        {v.approved_so_far_minor ? (
          <p className="mt-2 text-xs text-text-muted">
            Variations you’ve approved so far: {rand(v.approved_so_far_minor)}
          </p>
        ) : null}
      </div>
      {v.status === 'approved' || v.status === 'declined' ? (
        <div
          className={`flex items-center gap-2 rounded-xl p-4 ${v.status === 'approved' ? 'bg-emerald-50 text-emerald-950' : 'bg-red-50 text-red-950'}`}
        >
          {v.status === 'approved' ? (
            <CheckCircle2 aria-hidden className="h-6 w-6" />
          ) : (
            <XCircle aria-hidden className="h-6 w-6" />
          )}
          <span>
            {v.status === 'approved' ? 'Approved' : 'Declined'} by {v.decided_by}.{' '}
            {v.status === 'approved' ? 'Thank you, we’ll go ahead.' : 'We’ll be in touch.'}
          </span>
        </div>
      ) : (
        <div className="flex flex-col gap-2">
          <label className="text-sm font-medium">
            Your name
            <input
              value={name}
              onChange={(e) => setName(e.target.value)}
              autoComplete="name"
              className={input}
            />
          </label>
          {declining ? (
            <label className="text-sm font-medium">
              Why not? (so we can change it)
              <input value={note} onChange={(e) => setNote(e.target.value)} className={input} />
            </label>
          ) : null}
          {error ? (
            <p role="alert" className="text-sm font-semibold text-danger">
              {error}
            </p>
          ) : null}
          {!declining ? (
            <button
              type="button"
              disabled={busy || name.trim().length < 2}
              onClick={() => void decide(true)}
              className="min-h-14 rounded-xl bg-emerald-600 text-lg font-bold text-white disabled:opacity-50"
            >
              Approve {rand(v.amount_minor)}
            </button>
          ) : null}
          <button
            type="button"
            disabled={busy || (declining && (name.trim().length < 2 || note.trim().length < 3))}
            onClick={() => (declining ? void decide(false) : setDeclining(true))}
            className="min-h-12 rounded-xl border border-border text-base font-semibold disabled:opacity-50"
          >
            {declining ? 'Send “No”' : 'Decline'}
          </button>
        </div>
      )}
    </main>
  );
}

interface SnagPage {
  company: { name: string; color: string };
  job: string | null;
  signed: { by: string; at: string } | null;
  snags: {
    number: number;
    title: string;
    location: string | null;
    status: 'open' | 'fixed';
    before: string | null;
    after: string | null;
  }[];
}

/** The client checks the snag list, with before and after photos, and signs it off (Sprint 27B). */
export function PublicSnagsPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const page = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['snag-list', token],
    retry: false,
    queryFn: async () => (await getJson<{ data: SnagPage }>(`snag-links/${token}`)).data,
  });
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const p = page.data;
  async function sign() {
    setError(null);
    try {
      await sendJson('POST', `snag-links/${token}/sign`, { name });
      await queryClient.invalidateQueries({ queryKey: ['snag-list', token] });
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t go through. Try again.');
    }
  }
  if (page.isError) return <Gone />;
  if (!p) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  const open = p.snags.filter((s) => s.status === 'open').length;
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <header style={{ borderColor: p.company.color }} className="border-t-4 pt-3">
        <p className="text-sm font-semibold text-text-muted">{p.company.name}</p>
        <h1 className="text-xl font-bold">Snag list{p.job ? `: ${p.job}` : ''}</h1>
        <p className="text-sm text-text-muted">
          {open
            ? `${open} still being fixed.`
            : 'Everything on the list is fixed. Please check and sign off.'}
        </p>
      </header>
      {p.snags.map((s) => (
        <div
          key={s.number}
          className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-3"
        >
          <p className="text-sm font-semibold">
            #{s.number} {s.title}
            {s.location ? (
              <span className="font-normal text-text-muted"> · {s.location}</span>
            ) : null}
          </p>
          <div className="grid grid-cols-2 gap-2">
            {s.before ? (
              <figure>
                <img src={s.before} alt="Before" className="h-32 w-full rounded-lg object-cover" />
                <figcaption className="text-xs text-text-muted">Before</figcaption>
              </figure>
            ) : null}
            {s.after ? (
              <figure>
                <img src={s.after} alt="After" className="h-32 w-full rounded-lg object-cover" />
                <figcaption className="text-xs text-success">Fixed</figcaption>
              </figure>
            ) : null}
          </div>
        </div>
      ))}
      {p.signed ? (
        <p className="rounded-xl bg-emerald-50 p-4 text-emerald-950">
          Signed off by {p.signed.by}. Thank you.
        </p>
      ) : (
        <div className="flex flex-col gap-2">
          <label className="text-sm font-medium">
            Your name
            <input
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="min-h-12 w-full rounded-lg border border-border px-3 text-base"
            />
          </label>
          {error ? (
            <p role="alert" className="text-sm font-semibold text-danger">
              {error}
            </p>
          ) : null}
          <button
            type="button"
            disabled={open > 0 || name.trim().length < 2}
            onClick={() => void sign()}
            className="min-h-14 rounded-xl bg-emerald-600 text-lg font-bold text-white disabled:opacity-50"
          >
            Sign off the list
          </button>
        </div>
      )}
    </main>
  );
}

function Gone() {
  return (
    <main className="mx-auto max-w-lg p-6 text-center">
      <h1 className="text-xl font-bold">This link isn’t valid any more</h1>
      <p className="mt-2 text-sm text-text-muted">Ask for a new one.</p>
    </main>
  );
}
