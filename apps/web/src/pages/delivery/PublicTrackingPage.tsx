import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Clock, KeyRound, Truck, XCircle } from 'lucide-react';
import { getJson } from '../../lib/jobs';

interface Track {
  company: { name: string; color: string | null };
  what: string | null;
  reference: string | null;
  address: string;
  date: string;
  window: string | null;
  status: 'pending' | 'arrived' | 'done' | 'failed';
  driver: string | null;
  code: string | null;
  ahead: number | null;
  eta: string | null;
  delivered: { at: string | null; signed_by: string | null; photo: string | null } | null;
  failed_reason: string | null;
}

const time = (iso: string) =>
  new Date(iso).toLocaleTimeString('en-ZA', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Africa/Johannesburg',
  });

/** The receiver's tracking page from WhatsApp (Sprint 28B-2): when to expect the driver, their code, then the proof. */
export function PublicTrackingPage() {
  const { token = '' } = useParams();
  const q = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['track', token],
    retry: false,
    refetchInterval: 60_000,
    queryFn: async () => (await getJson<{ data: Track }>(`track-links/${token}`)).data,
  });
  const t = q.data;
  if (q.isError)
    return (
      <main className="mx-auto max-w-lg p-6 text-center">
        <h1 className="text-xl font-bold">This link isn’t valid any more</h1>
        <p className="mt-2 text-sm text-text-muted">Ask the sender for a new one.</p>
      </main>
    );
  if (!t) return <main className="p-6 text-sm text-text-muted">Loading…</main>;
  const day = new Date(`${t.date}T12:00:00`).toLocaleDateString('en-ZA', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  });
  return (
    <main className="mx-auto flex max-w-lg flex-col gap-4 p-4">
      <header style={{ borderColor: t.company.color ?? undefined }} className="border-t-4 pt-3">
        <p className="text-sm font-semibold text-text-muted">{t.company.name}</p>
        <h1 className="text-xl font-bold">Your delivery{t.what ? `: ${t.what}` : ''}</h1>
        <p className="text-sm text-text-muted">{t.address}</p>
      </header>
      {t.status === 'done' ? (
        <div className="flex flex-col gap-3 rounded-xl bg-emerald-50 p-4 text-emerald-950">
          <p className="flex items-center gap-2 text-lg font-bold">
            <CheckCircle2 aria-hidden className="h-6 w-6" /> Delivered
            {t.delivered?.at ? ` at ${time(t.delivered.at)}` : ''}
          </p>
          {t.delivered?.signed_by ? (
            <p className="text-sm">Signed for by {t.delivered.signed_by}.</p>
          ) : null}
          {t.delivered?.photo ? (
            <img
              src={t.delivered.photo}
              alt="Where your delivery was left"
              className="max-h-64 rounded-lg object-cover"
            />
          ) : null}
        </div>
      ) : t.status === 'failed' ? (
        <div className="flex items-start gap-2 rounded-xl bg-red-50 p-4 text-red-950">
          <XCircle aria-hidden className="mt-0.5 h-6 w-6 shrink-0" />
          <span>
            <strong className="block">We couldn’t deliver today</strong>
            {t.failed_reason}. We’ll be in touch to arrange another time.
          </span>
        </div>
      ) : (
        <div className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4">
          <p className="flex items-center gap-2 text-lg font-bold">
            <Truck aria-hidden className="h-6 w-6 text-brand" />
            {t.status === 'arrived'
              ? `${t.driver ?? 'Your driver'} is at your door`
              : t.eta
                ? `About ${time(t.eta)}`
                : `${day}${t.window ? `, ${t.window}` : ''}`}
          </p>
          {t.status !== 'arrived' && t.ahead !== null ? (
            <p className="text-sm">
              {t.driver ?? 'Your driver'} {t.eta ? 'is on the way' : 'will bring it'}:{' '}
              {t.ahead === 0
                ? 'you’re the next stop.'
                : `${t.ahead} ${t.ahead === 1 ? 'stop' : 'stops'} before yours.`}
            </p>
          ) : null}
          {t.eta && t.window ? (
            <p className="flex items-center gap-1 text-xs text-text-muted">
              <Clock aria-hidden className="h-3 w-3" /> Planned for {t.window}
            </p>
          ) : null}
        </div>
      )}
      {t.code ? (
        <div className="flex items-center gap-3 rounded-xl border-2 border-dashed border-border p-4">
          <KeyRound aria-hidden className="h-6 w-6 text-brand" />
          <span>
            <span className="block text-sm text-text-muted">Your code for the driver</span>
            <span className="text-3xl font-bold tracking-[0.3em]">{t.code}</span>
          </span>
        </div>
      ) : null}
      {t.reference ? (
        <p className="text-center text-xs text-text-muted">Reference {t.reference}</p>
      ) : null}
    </main>
  );
}
