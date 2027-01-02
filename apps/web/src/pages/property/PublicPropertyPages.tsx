import { useState } from 'react';
import { useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Phone, XCircle } from 'lucide-react';
import { PhotoPicker } from '../../components/Photos';
import { rand } from '../../lib/costing';
import { getJson } from '../../lib/jobs';
import { phoneWords, toMinor, type InspectionReport } from '../../lib/property';
import { sendForm, sendJson } from '../../lib/quotes';
import { InspectionReportView } from './InspectionPage';

const input = 'min-h-12 w-full rounded-lg border border-border bg-white px-3 text-base';
const big = 'min-h-14 w-full rounded-xl text-lg font-bold text-white disabled:opacity-50';

function usePage<T>(key: string, path: string) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: [key, path],
    retry: false,
    queryFn: async () => (await getJson<{ data: T }>(path)).data,
  });
}

function Header({
  company,
  title,
  sub,
}: {
  company: { name: string; color: string | null };
  title: string;
  sub?: string | null;
}) {
  return (
    <header style={{ borderColor: company.color ?? undefined }} className="border-t-4 pt-3">
      <p className="text-sm font-semibold text-text-muted">{company.name}</p>
      <h1 className="text-xl font-bold">{title}</h1>
      {sub ? <p className="text-sm text-text-muted">{sub}</p> : null}
    </header>
  );
}

function Done({ ok, children }: { ok: boolean; children: React.ReactNode }) {
  return (
    <div
      className={`flex items-center gap-2 rounded-xl p-4 ${ok ? 'bg-emerald-50 text-emerald-950' : 'bg-red-50 text-red-950'}`}
    >
      {ok ? (
        <CheckCircle2 aria-hidden className="h-6 w-6 shrink-0" />
      ) : (
        <XCircle aria-hidden className="h-6 w-6 shrink-0" />
      )}
      <span>{children}</span>
    </div>
  );
}

function Gone() {
  return (
    <main className="mx-auto max-w-lg p-6 text-center">
      <h1 className="text-xl font-bold">This link isn’t valid any more</h1>
      <p className="mt-2 text-sm text-text-muted">Ask the agent for a new one.</p>
    </main>
  );
}

function errorOf(e: unknown): string {
  const p = e as { detail?: string; errors?: Record<string, string[]> };
  return Object.values(p.errors ?? {})[0]?.[0] ?? p.detail ?? 'That didn’t go through. Try again.';
}

interface ContractorPage {
  company: { name: string; color: string | null };
  job: string | null;
  reference: string | null;
  unit: string | null;
  address: string | null;
  status: string;
  contractor: string | null;
  quote_minor: number | null;
  quote_note: string | null;
  decision_note: string | null;
  tenant: { name: string; phone: string | null } | null;
  fixed_at: string | null;
  fixed_photos: string[];
}

/** The contractor quotes and, once approved, marks it fixed with a photo (Sprint 28A). */
export function PublicRepairPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const page = usePage<ContractorPage>('repair-link', `repair-links/${token}`);
  const [amount, setAmount] = useState('');
  const [note, setNote] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const p = page.data;
  async function submit(path: 'quote' | 'fixed') {
    setBusy(true);
    setError(null);
    const form = new FormData();
    if (path === 'quote') form.append('amount_minor', String(toMinor(amount)));
    if (note) form.append('note', note);
    photos.forEach((f) => form.append('photos[]', f));
    try {
      await sendForm(`repair-links/${token}/${path}`, form);
      setNote('');
      setPhotos([]);
      await queryClient.invalidateQueries({ queryKey: ['repair-link'] });
    } catch (e) {
      setError(errorOf(e));
    } finally {
      setBusy(false);
    }
  }
  if (page.isError) return <Gone />;
  if (!p) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <Header
        company={p.company}
        title={p.job ?? 'Repair'}
        sub={[p.unit, p.address].filter(Boolean).join(' · ')}
      />
      {p.status === 'asked' ? (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            void submit('quote');
          }}
          className="flex flex-col gap-3"
        >
          <label className="text-sm font-medium">
            Your price (R, including VAT if you charge it)
            <input
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              inputMode="decimal"
              className={input}
              required
            />
          </label>
          <label className="text-sm font-medium">
            What you’ll do
            <input value={note} onChange={(e) => setNote(e.target.value)} className={input} />
          </label>
          <PhotoPicker files={photos} onChange={setPhotos} />
          {error ? (
            <p role="alert" className="text-sm font-semibold text-danger">
              {error}
            </p>
          ) : null}
          <button
            type="submit"
            disabled={busy || toMinor(amount) <= 0}
            className={`${big} bg-brand`}
          >
            Send my quote
          </button>
        </form>
      ) : null}
      {p.status === 'waiting_owner' ? (
        <Done ok>
          Thanks: your quote of {rand(p.quote_minor ?? 0)} is with the owner. We’ll send you the
          go-ahead here.
        </Done>
      ) : null}
      {p.status === 'declined' ? (
        <Done ok={false}>
          The owner declined this quote{p.decision_note ? `: ${p.decision_note}` : '.'}
        </Done>
      ) : null}
      {p.status === 'approved' ? (
        <>
          <Done ok>Approved at {rand(p.quote_minor ?? 0)}: please go ahead.</Done>
          {p.tenant ? (
            <div className="rounded-xl border border-border p-4 text-sm">
              <p className="font-semibold">Tenant: {p.tenant.name}</p>
              {p.tenant.phone ? (
                <a
                  href={`tel:${p.tenant.phone}`}
                  className="mt-1 inline-flex items-center gap-1 text-brand"
                >
                  <Phone aria-hidden className="h-4 w-4" /> {phoneWords(p.tenant.phone)}
                </a>
              ) : null}
            </div>
          ) : null}
          <form
            onSubmit={(e) => {
              e.preventDefault();
              void submit('fixed');
            }}
            className="flex flex-col gap-3"
          >
            <p className="text-sm font-semibold">
              When it’s done, add a photo of the finished work
            </p>
            <PhotoPicker files={photos} onChange={setPhotos} />
            <label className="text-sm font-medium">
              Anything to add?
              <input value={note} onChange={(e) => setNote(e.target.value)} className={input} />
            </label>
            {error ? (
              <p role="alert" className="text-sm font-semibold text-danger">
                {error}
              </p>
            ) : null}
            <button
              type="submit"
              disabled={busy || photos.length === 0}
              className={`${big} bg-emerald-600`}
            >
              It’s fixed
            </button>
          </form>
        </>
      ) : null}
      {p.status === 'fixed' ? (
        <Done ok>Marked fixed. Thank you; the tenant has been told.</Done>
      ) : null}
    </main>
  );
}

interface OwnerPage {
  company: { name: string; color: string | null };
  job: string | null;
  unit: string | null;
  owner: string | null;
  limit_minor: number | null;
  contractor: string | null;
  quote_minor: number | null;
  quote_note: string | null;
  status: string;
  decided_by: string | null;
  photos: string[];
}

/** The owner approves or declines a repair over their limit with one tap (Sprint 28A). */
export function PublicOwnerPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const page = usePage<OwnerPage>('owner-link', `owner-links/${token}`);
  const [name, setName] = useState('');
  const [declining, setDeclining] = useState(false);
  const [note, setNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const p = page.data;
  async function decide(approve: boolean) {
    setBusy(true);
    setError(null);
    try {
      await sendJson('POST', `owner-links/${token}/decide`, {
        decision: approve ? 'approve' : 'decline',
        name,
        note: approve ? null : note,
      });
      await queryClient.invalidateQueries({ queryKey: ['owner-link'] });
    } catch (e) {
      setError(errorOf(e));
    } finally {
      setBusy(false);
    }
  }
  if (page.isError) return <Gone />;
  if (!p) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <Header company={p.company} title={`Repair at ${p.unit ?? 'your unit'}`} sub={p.job} />
      {p.photos.length ? (
        <div className="flex gap-2 overflow-x-auto">
          {p.photos.map((src) => (
            <img key={src} src={src} alt="" className="h-40 rounded-lg object-cover" />
          ))}
        </div>
      ) : null}
      <div className="rounded-xl border border-border bg-surface p-4">
        <p className="text-3xl font-bold">{rand(p.quote_minor ?? 0)}</p>
        <p className="text-sm text-text-muted">
          Quote from {p.contractor}
          {p.quote_note ? `: ${p.quote_note}` : ''}
        </p>
        <p className="mt-2 text-xs text-text-muted">
          You’ve let us approve repairs up to {rand(p.limit_minor ?? 0)}; this one is more, so we’re
          asking you.
        </p>
      </div>
      {p.status === 'waiting_owner' ? (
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
              Why not? (so the agent can find another way)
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
              className={`${big} bg-emerald-600`}
            >
              Approve {rand(p.quote_minor ?? 0)}
            </button>
          ) : null}
          <button
            type="button"
            disabled={busy || (declining && (name.trim().length < 2 || note.trim().length < 3))}
            onClick={() => (declining ? void decide(false) : setDeclining(true))}
            className="min-h-12 rounded-xl border border-border text-base font-semibold disabled:opacity-50"
          >
            {declining ? 'Decline' : 'Decline…'}
          </button>
        </div>
      ) : (
        <Done ok={p.status !== 'declined'}>
          {p.status === 'declined'
            ? `Declined by ${p.decided_by}. The agent will be in touch.`
            : `Approved by ${p.decided_by ?? 'you'}. Thank you; the contractor can go ahead.`}
        </Done>
      )}
    </main>
  );
}

/** The tenant reads the inspection and signs it from a link, no app or account (Sprint 28A). */
export function PublicInspectionPage() {
  const { token = '' } = useParams();
  const queryClient = useQueryClient();
  const page = usePage<InspectionReport & { company: { name: string; color: string | null } }>(
    'inspection-link',
    `inspection-links/${token}`,
  );
  const [name, setName] = useState('');
  const [comment, setComment] = useState('');
  const [agree, setAgree] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const p = page.data;
  async function sign() {
    setBusy(true);
    setError(null);
    try {
      await sendJson('POST', `inspection-links/${token}/sign`, { name, comment: comment || null });
      await queryClient.invalidateQueries({ queryKey: ['inspection-link'] });
    } catch (e) {
      setError(errorOf(e));
    } finally {
      setBusy(false);
    }
  }
  if (page.isError) return <Gone />;
  if (!p) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-4 p-4">
      <Header
        company={p.company}
        title="Please check and sign"
        sub={`${p.kind === 'ingoing' ? 'Ingoing' : 'Outgoing'} inspection of ${p.unit ?? 'your unit'}`}
      />
      <InspectionReportView report={p} />
      {p.status === 'agent_signed' ? (
        <section className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4">
          <label className="text-sm font-medium">
            Your full name
            <input
              value={name}
              onChange={(e) => setName(e.target.value)}
              autoComplete="name"
              className={input}
            />
          </label>
          <label className="text-sm font-medium">
            Anything you don’t agree with? (optional)
            <input value={comment} onChange={(e) => setComment(e.target.value)} className={input} />
          </label>
          <label className="flex items-start gap-2 text-sm">
            <input
              type="checkbox"
              checked={agree}
              onChange={(e) => setAgree(e.target.checked)}
              className="mt-1 h-5 w-5"
            />
            I’ve checked this report and agree it records the unit’s condition (with my comment
            above).
          </label>
          {error ? (
            <p role="alert" className="text-sm font-semibold text-danger">
              {error}
            </p>
          ) : null}
          <button
            type="button"
            disabled={busy || !agree || name.trim().length < 2}
            onClick={() => void sign()}
            className={`${big} bg-brand`}
          >
            Sign
          </button>
        </section>
      ) : p.status === 'signed' ? (
        <Done ok>Signed by you and the agent. Keep this link: it’s your copy.</Done>
      ) : null}
    </main>
  );
}
