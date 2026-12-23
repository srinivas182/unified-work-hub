import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { PackageCheck } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { formatQuantity, parseQuantity, sendJson } from '../../lib/quotes';
import { uploadPhoto, type PurchaseOrder, type PurchasePhoto } from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { CameraButton, PhotoStrip } from './parts';

/**
 * "The goods arrived", made for whoever is at the door (Sprint 23A): every
 * line starts at what's still to come, so a full delivery is one tap. Change
 * a number if less came, say what's wrong, and snap the delivery note.
 */
export function ReceivePanel({ order, onDone }: { order: PurchaseOrder; onDone: () => void }) {
  const open = order.lines.filter((l) => l.received_milli < l.quantity_milli);
  const [qty, setQty] = useState<Record<string, number>>(
    Object.fromEntries(open.map((l) => [l.id, l.quantity_milli - l.received_milli])),
  );
  const [problems, setProblems] = useState<Record<string, string>>({});
  const [note, setNote] = useState('');
  const [photos, setPhotos] = useState<PurchasePhoto[]>([]);
  const upload = useSubmit();
  const save = useSubmit();
  const queryClient = useQueryClient();

  async function addPhotos(files: File[]) {
    for (const f of files) {
      const p = await upload.run(() => uploadPhoto(order.company_id, 'receipt', f));
      if (p) setPhotos((now) => [...now, p]);
    }
  }

  async function submit() {
    const done = await save.run(() =>
      sendJson<{ data: PurchaseOrder }>('POST', `purchasing/orders/${order.id}/receive`, {
        lines: open.map((l) => ({
          line_id: l.id,
          quantity_milli: qty[l.id] ?? 0,
          problem: problems[l.id]?.trim() || null,
        })),
        note: note.trim() || null,
        photo_ids: photos.map((p) => p.id),
      }),
    );
    if (done) {
      queryClient.setQueryData(['purchasing', 'order', order.id], done.data);
      void queryClient.invalidateQueries({ queryKey: ['purchasing', 'orders'] });
      onDone();
    }
  }

  const everything = open.every((l) => qty[l.id] === l.quantity_milli - l.received_milli);

  return (
    <section
      className="flex flex-col gap-3 rounded-xl border-2 border-brand/40 bg-surface p-4 shadow-sm"
      aria-label="What arrived"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <PackageCheck aria-hidden className="h-5 w-5 text-brand" /> What arrived?
      </h2>
      <ul className="flex flex-col gap-2">
        {open.map((l) => {
          const still = l.quantity_milli - l.received_milli;
          return (
            <li key={l.id} className="rounded-lg border border-border bg-background p-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="min-w-0">
                  <span className="block font-medium">{l.description}</span>
                  <span className="text-xs text-text-muted">
                    {formatQuantity(still)} still to come
                    {l.received_milli > 0
                      ? ` (${formatQuantity(l.received_milli)} already here)`
                      : ''}
                  </span>
                </span>
                <label className="flex items-center gap-2 text-sm">
                  Arrived
                  <input
                    inputMode="decimal"
                    aria-label={`How many arrived: ${l.description}`}
                    defaultValue={formatQuantity(still)}
                    onChange={(e) => {
                      const v = parseQuantity(e.target.value || '0');
                      if (v !== null) setQty((q) => ({ ...q, [l.id]: Math.min(v, still) }));
                    }}
                    className="min-h-11 w-20 rounded-md border border-border bg-surface px-2 text-center tabular-nums"
                  />
                </label>
              </div>
              {(qty[l.id] ?? 0) < still || problems[l.id] !== undefined ? (
                <input
                  value={problems[l.id] ?? ''}
                  onChange={(e) => setProblems((p) => ({ ...p, [l.id]: e.target.value }))}
                  placeholder="Anything wrong? e.g. 2 short, 1 broken"
                  aria-label={`Anything wrong with ${l.description}`}
                  maxLength={300}
                  className="mt-2 min-h-10 w-full rounded-md border border-border bg-surface px-3 text-sm"
                />
              ) : (
                <button
                  type="button"
                  className="mt-1 text-xs text-text-muted underline"
                  onClick={() => setProblems((p) => ({ ...p, [l.id]: '' }))}
                >
                  Something wrong with it?
                </button>
              )}
            </li>
          );
        })}
      </ul>
      <div className="flex flex-col gap-2">
        <PhotoStrip
          photos={photos}
          onRemove={(id) => setPhotos((p) => p.filter((x) => x.id !== id))}
        />
        <CameraButton
          onFiles={(f) => void addPhotos(f)}
          busy={upload.busy}
          label="Photo of the delivery note"
        />
      </div>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Note (optional)
        <input
          value={note}
          onChange={(e) => setNote(e.target.value)}
          maxLength={2000}
          className="min-h-10 rounded-md border border-border bg-background px-3 font-normal"
        />
      </label>
      <FormMessage message={save.message ?? upload.message ?? Object.values(save.fieldErrors)[0]} />
      <Button type="button" onClick={() => void submit()} loading={save.busy}>
        <PackageCheck aria-hidden className="h-4 w-4" />{' '}
        {everything ? 'Everything arrived' : 'Save what arrived'}
      </Button>
    </section>
  );
}
