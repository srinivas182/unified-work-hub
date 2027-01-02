import { useState } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Boxes, Minus, Plus, Trash2, Undo2 } from 'lucide-react';
import { Button, Card } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere } from '../../lib/permissions';
import { money, sendJson } from '../../lib/quotes';
import {
  qty,
  toMilli,
  useJobParts,
  useStock,
  type JobPartLine,
  type JobPartsData,
  type StockItem,
} from '../../lib/stock';
import { FormMessage } from '../auth/AuthLayout';
import { ItemFinder, PlaceSelect } from './StockDialogs';
import { Dialog } from '../../components/ui/Dialog';

/**
 * Parts used on a job (Sprint 40C, ADR-0114): what was used and what it cost,
 * and "Use parts" from your van (or another place). Parts come off stock at
 * average cost and count towards the job's cost.
 */
export function JobParts({ job }: { job: { id: string; company_id: string } }) {
  const me = useMe();
  const sees = [
    'stock.item.view',
    'stock.part.use',
    'stock.movement.record',
    'stock.item.manage',
  ].some((p) => companiesWhere(me.data, p).includes(job.company_id));
  const q = useJobParts(job.id, sees);
  const [using, setUsing] = useState(false);
  const [giving, setGiving] = useState<JobPartLine>();
  const d = q.data;
  if (!sees || !d) return null;
  if (d.places.length === 0 && d.lines.length === 0) return null;

  return (
    <Card
      title="Parts used"
      actions={
        d.can_use ? (
          <Button variant="secondary" className="min-h-9 px-3" onClick={() => setUsing(true)}>
            <Plus aria-hidden className="h-4 w-4" /> Use parts
          </Button>
        ) : null
      }
    >
      {d.lines.length === 0 ? (
        <p className="flex items-center gap-2 text-sm text-text-muted">
          <Boxes aria-hidden className="h-4 w-4" /> No parts yet.
          {d.can_use
            ? ` They come off ${d.my_place?.name ?? 'stock'} and count towards this job’s cost.`
            : ''}
        </p>
      ) : (
        <>
          <ul className="divide-y divide-border text-sm">
            {d.lines.map((l) => (
              <li key={l.item_id} className="flex flex-wrap items-center gap-x-3 py-2">
                <span className="min-w-[12rem] flex-1">
                  <Link to={`/stock/items/${l.item_id}`} className="font-medium hover:underline">
                    {l.name}
                  </Link>{' '}
                  <span className="text-text-muted">· {l.sku}</span>
                </span>
                <span className="tabular-nums">
                  {qty(l.used_milli)} {l.unit}
                </span>
                <span className="w-24 text-right tabular-nums text-text-muted">
                  {money(l.value_minor)}
                </span>
                {d.can_use ? (
                  <button
                    type="button"
                    onClick={() => setGiving(l)}
                    aria-label={`Give back ${l.name}`}
                    className="grid h-9 w-9 place-items-center rounded-md text-text-muted hover:bg-background"
                  >
                    <Undo2 aria-hidden className="h-4 w-4" />
                  </button>
                ) : null}
              </li>
            ))}
          </ul>
          <p className="mt-2 flex justify-between border-t border-border pt-2 text-sm">
            <span className="text-text-muted">At cost, excl. VAT</span>
            <span className="font-semibold tabular-nums">{money(d.total_minor)}</span>
          </p>
        </>
      )}
      {using ? <UseParts parts={d} onClose={() => setUsing(false)} /> : null}
      {giving ? <GiveBack parts={d} line={giving} onClose={() => setGiving(undefined)} /> : null}
    </Card>
  );
}

function UseParts({ parts, onClose }: { parts: JobPartsData; onClose: () => void }) {
  const [place, setPlace] = useState(parts.my_place?.id ?? parts.places[0]?.id ?? '');
  const here = useStock(parts.company_id, { location: place });
  const [lines, setLines] = useState<{ item: StockItem; quantity: string }[]>([]);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const placeName = parts.places.find((p) => p.id === place)?.name ?? 'stock';

  async function save() {
    const r = await submit.run(() =>
      sendJson('POST', `stock/jobs/${parts.job_id}/parts`, {
        location_id: place,
        lines: lines.map((l) => ({ item_id: l.item.id, quantity_milli: toMilli(l.quantity) ?? 0 })),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['stock'] });
      void queryClient.invalidateQueries({ queryKey: ['job-cost'] });
      onClose();
    }
  }

  return (
    <Dialog
      title="Use parts on this job"
      subtitle={`They come off ${placeName} and count towards the job’s cost.`}
      onClose={onClose}
    >
      <PlaceSelect label="From" value={place} onChange={setPlace} places={parts.places} />
      <ItemFinder
        label="Add a part"
        items={here.data?.data ?? []}
        onPick={(item) =>
          setLines((ls) =>
            ls.some((l) => l.item.id === item.id) ? ls : [...ls, { item, quantity: '1' }],
          )
        }
      />
      {lines.length === 0 ? (
        <p className="rounded-md border border-dashed border-border p-4 text-center text-sm text-text-muted">
          Scan or search for the parts you used.
        </p>
      ) : (
        <ul className="divide-y divide-border rounded-md border border-border">
          {lines.map((l) => {
            const n = toMilli(l.quantity) ?? 0;
            const have = l.item.here_milli ?? 0;
            return (
              <li key={l.item.id} className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm">
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-medium">{l.item.name}</span>
                  <span
                    className={`text-xs ${n > have ? 'font-semibold text-amber-800' : 'text-text-muted'}`}
                  >
                    {qty(have)} {l.item.unit} in {placeName}
                    {n > have ? ' · more than is recorded, it will show as “Count it”' : ''}
                  </span>
                </span>
                <div className="flex items-center rounded-md border border-border">
                  <button
                    type="button"
                    aria-label={`Less ${l.item.name}`}
                    onClick={() =>
                      setLines((ls) =>
                        ls.map((x) =>
                          x.item.id === l.item.id
                            ? { ...x, quantity: String(Math.max(1, n / 1000 - 1)) }
                            : x,
                        ),
                      )
                    }
                    className="grid h-10 w-9 place-items-center hover:bg-surface"
                  >
                    <Minus aria-hidden className="h-4 w-4" />
                  </button>
                  <input
                    aria-label={`How many ${l.item.name}`}
                    inputMode="decimal"
                    value={l.quantity}
                    onChange={(e) =>
                      setLines((ls) =>
                        ls.map((x) =>
                          x.item.id === l.item.id ? { ...x, quantity: e.target.value } : x,
                        ),
                      )
                    }
                    className="h-10 w-14 bg-transparent text-center"
                  />
                  <button
                    type="button"
                    aria-label={`More ${l.item.name}`}
                    onClick={() =>
                      setLines((ls) =>
                        ls.map((x) =>
                          x.item.id === l.item.id ? { ...x, quantity: String(n / 1000 + 1) } : x,
                        ),
                      )
                    }
                    className="grid h-10 w-9 place-items-center hover:bg-surface"
                  >
                    <Plus aria-hidden className="h-4 w-4" />
                  </button>
                </div>
                <button
                  type="button"
                  aria-label={`Remove ${l.item.name}`}
                  onClick={() => setLines((ls) => ls.filter((x) => x.item.id !== l.item.id))}
                  className="grid h-10 w-10 place-items-center rounded-md hover:bg-surface"
                >
                  <Trash2 aria-hidden className="h-4 w-4" />
                </button>
              </li>
            );
          })}
        </ul>
      )}
      <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onClose}>
          Cancel
        </Button>
        <Button onClick={save} disabled={submit.busy || lines.length === 0}>
          {submit.busy ? 'Saving…' : `Use ${lines.length === 1 ? 'it' : `these ${lines.length}`}`}
        </Button>
      </div>
    </Dialog>
  );
}

function GiveBack({
  parts,
  line,
  onClose,
}: {
  parts: JobPartsData;
  line: JobPartLine;
  onClose: () => void;
}) {
  const [place, setPlace] = useState(parts.my_place?.id ?? parts.places[0]?.id ?? '');
  const [quantity, setQuantity] = useState(String(line.used_milli / 1000));
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save() {
    const r = await submit.run(() =>
      sendJson('POST', `stock/jobs/${parts.job_id}/parts/return`, {
        location_id: place,
        lines: [{ item_id: line.item_id, quantity_milli: toMilli(quantity) ?? 0 }],
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['stock'] });
      void queryClient.invalidateQueries({ queryKey: ['job-cost'] });
      onClose();
    }
  }
  return (
    <Dialog
      title={`Give back ${line.name}`}
      subtitle={`${qty(line.used_milli)} ${line.unit} used on this job.`}
      onClose={onClose}
    >
      <PlaceSelect label="Back into" value={place} onChange={setPlace} places={parts.places} />
      <label className="flex flex-col gap-1.5 text-sm font-semibold">
        How many
        <input
          inputMode="decimal"
          value={quantity}
          onChange={(e) => setQuantity(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
        />
      </label>
      <FormMessage message={submit.message ?? Object.values(submit.fieldErrors)[0]} />
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onClose}>
          Cancel
        </Button>
        <Button onClick={save} disabled={submit.busy}>
          Give back
        </Button>
      </div>
    </Dialog>
  );
}
