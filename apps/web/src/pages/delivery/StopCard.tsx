import { CheckCircle2, PackageCheck, PackageOpen, PenLine, KeyRound, XCircle } from 'lucide-react';
import { stopStatus, windowWords, type Stop } from '../../lib/delivery';

/** One stop: collect or deliver, where, when, and its proof once done (Sprint 28B). */
export function StopCard({
  stop,
  index,
  showProof = true,
}: {
  stop: Stop;
  index?: number;
  showProof?: boolean;
}) {
  const Icon = stop.kind === 'collect' ? PackageOpen : PackageCheck;
  const window = windowWords(stop);
  return (
    <div className="flex flex-col gap-1.5 text-sm">
      <div className="flex items-start gap-2">
        {index !== undefined ? (
          <span className="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">
            {index}
          </span>
        ) : null}
        <Icon
          aria-hidden
          className={`mt-0.5 h-4 w-4 shrink-0 ${stop.kind === 'collect' ? 'text-amber-700' : 'text-emerald-700'}`}
        />
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">
            {stop.kind === 'collect' ? 'Collect' : 'Deliver'}
            {stop.place ? ` · ${stop.place}` : ''}
          </span>
          <span className="block text-text-muted">{stop.address}</span>
          {stop.title ? (
            <span className="block text-xs text-text-muted">
              {stop.reference} {stop.title}
            </span>
          ) : null}
        </span>
      </div>
      <div className="flex flex-wrap items-center gap-1.5">
        <span
          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${stopStatus[stop.status].tone}`}
        >
          {stopStatus[stop.status].label}
        </span>
        {window ? (
          <span className="rounded-full bg-background px-2 py-0.5 text-xs">{window}</span>
        ) : null}
        {stop.code && stop.status !== 'done' ? (
          <span
            className="inline-flex items-center gap-1 rounded-full bg-background px-2 py-0.5 text-xs"
            title="The receiver’s one-time code"
          >
            <KeyRound aria-hidden className="h-3 w-3" /> {stop.code}
          </span>
        ) : null}
      </div>
      {showProof && stop.proof ? (
        <div className="flex flex-wrap items-center gap-2 rounded-lg bg-background p-2">
          {stop.proof.photos.map((p, i) => (
            <img
              key={p}
              src={p}
              alt={`Proof photo ${i + 1}`}
              className="h-12 w-12 rounded object-cover"
            />
          ))}
          {stop.proof.signature ? (
            <img
              src={stop.proof.signature}
              alt={`Signed by ${stop.proof.signed_by ?? 'the receiver'}`}
              className="h-12 rounded bg-white"
            />
          ) : null}
          <span className="flex flex-col text-xs">
            {stop.status === 'failed' ? (
              <span className="inline-flex items-center gap-1 font-semibold text-red-800">
                <XCircle aria-hidden className="h-3 w-3" /> {stop.proof.failed_reason}
              </span>
            ) : (
              <span className="inline-flex items-center gap-1 font-semibold text-emerald-800">
                <CheckCircle2 aria-hidden className="h-3 w-3" />
                {stop.proof.at
                  ? new Date(stop.proof.at).toLocaleTimeString('en-ZA', {
                      hour: '2-digit',
                      minute: '2-digit',
                      timeZone: 'Africa/Johannesburg',
                    })
                  : ''}
              </span>
            )}
            {stop.proof.signed_by ? (
              <span className="inline-flex items-center gap-1">
                <PenLine aria-hidden className="h-3 w-3" /> {stop.proof.signed_by}
              </span>
            ) : null}
            {stop.proof.code_ok ? (
              <span className="inline-flex items-center gap-1">
                <KeyRound aria-hidden className="h-3 w-3" /> Code checked
              </span>
            ) : null}
          </span>
        </div>
      ) : null}
    </div>
  );
}
