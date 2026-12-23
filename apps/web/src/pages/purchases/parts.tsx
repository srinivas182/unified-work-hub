import { useRef } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Camera, FileText, Loader2, Minus, Plus, Trash2, X } from 'lucide-react';
import { getJson } from '../../lib/jobs';
import { formatQuantity, money, parseQuantity } from '../../lib/quotes';
import {
  blankDraftLine,
  parseRand,
  randInput,
  tone,
  type DraftLine,
  type PurchasePhoto,
} from '../../lib/purchasing';

export function Chip({ status, label }: { status: string; label: string }) {
  return (
    <span
      className={`rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${tone[status] ?? ''}`}
    >
      {label}
    </span>
  );
}

/** Photos as thumbnails; PDFs and HEIC as a file chip. Tap to open. */
export function PhotoStrip({
  photos,
  onRemove,
}: {
  photos: PurchasePhoto[];
  onRemove?: (id: string) => void;
}) {
  if (photos.length === 0) return null;
  return (
    <ul className="flex flex-wrap gap-2" aria-label="Photos">
      {photos.map((p) => (
        <li key={p.id} className="relative">
          <a
            href={p.url}
            target="_blank"
            rel="noreferrer"
            className="block h-24 w-24 overflow-hidden rounded-lg border border-border bg-background"
          >
            {p.shows_inline ? (
              <img src={p.url} alt={p.name} className="h-full w-full object-cover" />
            ) : (
              <span className="flex h-full flex-col items-center justify-center gap-1 p-1 text-center text-xs text-text-muted">
                <FileText aria-hidden className="h-6 w-6" />
                <span className="line-clamp-2 break-all">{p.name}</span>
              </span>
            )}
          </a>
          {onRemove ? (
            <button
              type="button"
              onClick={() => onRemove(p.id)}
              aria-label={`Remove ${p.name}`}
              className="absolute -top-2 -right-2 rounded-full border border-border bg-surface p-1 shadow-sm"
            >
              <X aria-hidden className="h-3 w-3" />
            </button>
          ) : null}
        </li>
      ))}
    </ul>
  );
}

/** Opens the phone's camera (or a file picker on a computer). */
export function CameraButton({
  onFiles,
  busy,
  disabled = false,
  label = 'Take a photo',
  big = false,
}: {
  onFiles: (files: File[]) => void;
  busy: boolean;
  disabled?: boolean;
  label?: string;
  big?: boolean;
}) {
  const input = useRef<HTMLInputElement>(null);
  return (
    <>
      <button
        type="button"
        onClick={() => input.current?.click()}
        disabled={busy || disabled}
        className={
          big
            ? 'flex w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-brand/50 bg-brand/5 px-4 py-6 font-semibold text-brand hover:bg-brand/10'
            : 'inline-flex min-h-10 items-center gap-2 rounded-md border border-border bg-surface px-3 text-sm font-medium hover:border-brand'
        }
      >
        {busy ? (
          <Loader2 aria-hidden className={big ? 'h-8 w-8 animate-spin' : 'h-4 w-4 animate-spin'} />
        ) : (
          <Camera aria-hidden className={big ? 'h-8 w-8' : 'h-4 w-4'} />
        )}
        {busy ? 'Adding…' : label}
        {big ? (
          <span className="text-xs font-normal text-text-muted">
            The item, the shelf price or the supplier’s quote
          </span>
        ) : null}
      </button>
      <input
        ref={input}
        type="file"
        accept="image/*,application/pdf"
        capture="environment"
        multiple
        hidden
        data-testid="photo-input"
        onChange={(e) => {
          const files = [...(e.target.files ?? [])];
          e.target.value = '';
          if (files.length) onFiles(files);
        }}
      />
    </>
  );
}

/** Lines typed on a phone: what, how many, price each. Big targets, one column on small screens. */
export function LinesEditor({
  lines,
  onChange,
  priceLabel,
}: {
  lines: DraftLine[];
  onChange: (lines: DraftLine[]) => void;
  priceLabel: string;
}) {
  const set = (key: string, patch: Partial<DraftLine>) =>
    onChange(lines.map((l) => (l.key === key ? { ...l, ...patch } : l)));
  return (
    <div className="flex flex-col gap-3">
      {lines.map((l, i) => (
        <div key={l.key} className="rounded-lg border border-border bg-background p-3">
          <div className="flex items-start gap-2">
            <label className="flex-1">
              <span className="sr-only">What, line {i + 1}</span>
              <input
                value={l.description}
                onChange={(e) => set(l.key, { description: e.target.value })}
                placeholder="What is it?"
                className="min-h-11 w-full rounded-md border border-border bg-surface px-3"
              />
            </label>
            {lines.length > 1 ? (
              <button
                type="button"
                onClick={() => onChange(lines.filter((x) => x.key !== l.key))}
                aria-label={`Remove line ${i + 1}`}
                className="min-h-11 rounded-md px-2 text-text-muted hover:text-danger"
              >
                <Trash2 aria-hidden className="h-4 w-4" />
              </button>
            ) : null}
          </div>
          <div className="mt-2 flex flex-wrap items-center gap-3">
            <div className="flex items-center rounded-md border border-border bg-surface">
              <button
                type="button"
                aria-label="One less"
                onClick={() =>
                  set(l.key, { quantity_milli: Math.max(1000, l.quantity_milli - 1000) })
                }
                className="min-h-11 px-3"
              >
                <Minus aria-hidden className="h-4 w-4" />
              </button>
              <label>
                <span className="sr-only">How many, line {i + 1}</span>
                <input
                  inputMode="decimal"
                  value={formatQuantity(l.quantity_milli)}
                  onChange={(e) => {
                    const q = parseQuantity(e.target.value);
                    if (q !== null && q > 0) set(l.key, { quantity_milli: q });
                  }}
                  className="min-h-11 w-14 border-x border-border text-center tabular-nums"
                />
              </label>
              <button
                type="button"
                aria-label="One more"
                onClick={() => set(l.key, { quantity_milli: l.quantity_milli + 1000 })}
                className="min-h-11 px-3"
              >
                <Plus aria-hidden className="h-4 w-4" />
              </button>
            </div>
            <label className="flex items-center gap-2 text-sm">
              <span className="text-text-muted">{priceLabel}</span>
              <span className="flex items-center rounded-md border border-border bg-surface pl-2">
                R
                <input
                  inputMode="decimal"
                  aria-label={`Price each, line ${i + 1}`}
                  defaultValue={randInput(l.unit_price_minor)}
                  onChange={(e) => {
                    const v = parseRand(e.target.value);
                    if (v !== null) set(l.key, { unit_price_minor: v });
                  }}
                  placeholder="0.00"
                  className="min-h-11 w-28 rounded-md px-2 tabular-nums"
                />
              </span>
            </label>
            <span className="ml-auto font-semibold tabular-nums">
              {money(Math.round((l.quantity_milli * l.unit_price_minor) / 1000))}
            </span>
          </div>
        </div>
      ))}
      <button
        type="button"
        onClick={() => onChange([...lines, blankDraftLine()])}
        className="inline-flex min-h-10 items-center gap-1 self-start text-sm font-medium text-brand"
      >
        <Plus aria-hidden className="h-4 w-4" /> Add another thing
      </button>
    </div>
  );
}

/** Open jobs in the company, to put the cost on a job (optional). */
export function JobSelect({
  companyId,
  value,
  onChange,
}: {
  companyId: string | undefined;
  value: string | null;
  onChange: (id: string | null) => void;
}) {
  const jobs = useQuery({
    queryKey: ['purchasing', 'jobs', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (
        await getJson<{ data: { id: string; reference: string; title: string }[] }>(
          `jobs?company_id=${companyId}&open=1&per_page=50&sort=activity`,
        )
      ).data,
  });
  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      For a job (optional)
      <select
        value={value ?? ''}
        onChange={(e) => onChange(e.target.value || null)}
        className="min-h-11 rounded-md border border-border bg-surface px-2 font-normal"
      >
        <option value="">Not for a job</option>
        {(jobs.data ?? []).map((j) => (
          <option key={j.id} value={j.id}>
            {j.reference}: {j.title}
          </option>
        ))}
      </select>
    </label>
  );
}

/** Asked → Approved → Ordered → Arrived. */
export function Steps({
  steps,
}: {
  steps: { label: string; state: 'done' | 'now' | 'later' | 'stopped' }[];
}) {
  return (
    <ol className="grid grid-cols-4 gap-1" aria-label="Progress">
      {steps.map((s) => (
        <li key={s.label} className="flex flex-col gap-1">
          <span
            className={`h-1.5 rounded-full ${
              s.state === 'done'
                ? 'bg-brand'
                : s.state === 'now'
                  ? 'bg-amber-400'
                  : s.state === 'stopped'
                    ? 'bg-red-500'
                    : 'bg-border'
            }`}
          />
          <span
            className={`text-xs ${s.state === 'later' ? 'text-text-muted' : 'font-semibold'} ${s.state === 'stopped' ? 'text-red-700' : ''}`}
          >
            {s.label}
            <span className="sr-only">
              {s.state === 'done' ? ' (done)' : s.state === 'now' ? ' (now)' : ''}
            </span>
          </span>
        </li>
      ))}
    </ol>
  );
}
