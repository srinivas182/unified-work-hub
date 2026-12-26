import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Send, Sparkles } from 'lucide-react';
import { Button } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { money, newKey, sendJson } from '../../lib/quotes';
import {
  blankDraftLine,
  draftTotals,
  toDraftLine,
  uploadPhoto,
  usePurchaseRequest,
  type DraftLine,
  type PhotoSuggestion,
  type PurchasePhoto,
  type PurchaseRequest,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { SupplierPicker } from './SupplierPicker';
import { CameraButton, JobSelect, LinesEditor, PhotoStrip } from './parts';

/**
 * Asking to buy something, made for a phone (Sprint 23A): take a photo, let
 * the AI fill in what it can, check it, and ask in one tap. Also changes a
 * draft or a request that wasn't approved (`?edit=`).
 */
export function AskToBuy() {
  const [params] = useSearchParams();
  const editId = params.get('edit') ?? undefined;
  const existing = usePurchaseRequest(editId);
  if (editId && existing.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  return (
    <AskForm
      key={editId ?? 'new'}
      editId={editId}
      existing={existing.data}
      startCompany={params.get('company')}
    />
  );
}

function AskForm({
  editId,
  existing,
  startCompany,
}: {
  editId: string | undefined;
  existing: PurchaseRequest | undefined;
  startCompany: string | null;
}) {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'purchasing.request.create').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string>();
  const company = existing?.company_id ?? companyId ?? startCompany ?? companies[0]?.id;
  const [photos, setPhotos] = useState<PurchasePhoto[]>([]);
  const [title, setTitle] = useState(
    existing && existing.title !== 'New request' ? existing.title : '',
  );
  const [lines, setLines] = useState<DraftLine[]>(
    existing?.lines.length ? existing.lines.map(toDraftLine) : [blankDraftLine()],
  );
  const [supplier, setSupplier] = useState(existing?.supplier.name ?? '');
  const [supplierId, setSupplierId] = useState<string | null>(existing?.supplier.id ?? null);
  const [neededBy, setNeededBy] = useState(existing?.needed_by ?? '');
  const [reason, setReason] = useState(existing?.reason ?? '');
  const [jobId, setJobId] = useState<string | null>(existing?.job?.id ?? null);
  const [inclusive, setInclusive] = useState(existing?.prices_include_vat ?? true);
  const [aiNote, setAiNote] = useState<string | null>(null);
  const [linesKey, setLinesKey] = useState(0);
  const upload = useSubmit();
  const reading = useSubmit();
  const save = useSubmit();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  async function addPhotos(files: File[]) {
    if (!company) return;
    for (const f of files) {
      const p = await upload.run(() => uploadPhoto(company, 'request', f));
      if (p) setPhotos((now) => [...now, p]);
    }
  }

  async function fillFromPhoto() {
    const first = photos[0];
    if (!first) return;
    const s = await reading.run(() =>
      sendJson<{ data: PhotoSuggestion }>('POST', `purchasing/photos/${first.id}/read`),
    );
    if (!s) return;
    const found = s.data;
    if (found.title && !title) setTitle(found.title);
    if (found.supplier_name && !supplier) {
      setSupplier(found.supplier_name);
      setSupplierId(null);
    }
    setInclusive(found.prices_include_vat);
    if (found.lines.length) {
      setLines(
        found.lines.map((l) => ({
          key: newKey(),
          description: l.description,
          quantity_milli: l.quantity_milli,
          unit_price_minor: l.unit_price_minor ?? 0,
          vat_code: 'standard',
        })),
      );
      setLinesKey((k) => k + 1);
    }
    const missing = found.lines.filter((l) => l.unit_price_minor === null).length;
    setAiNote(
      missing > 0
        ? `Filled in from the photo. ${missing === 1 ? 'One line has' : `${missing} lines have`} no price in the photo: add ${missing === 1 ? 'it' : 'them'} before asking.`
        : 'Filled in from the photo. Check it before asking.',
    );
  }

  const totals = draftTotals(lines, true, inclusive);
  const ready = title.trim() !== '' || lines.some((l) => l.description.trim() !== '');
  const missingPrice = lines.some((l) => l.description.trim() && l.unit_price_minor === 0);

  async function submit(ask: boolean) {
    if (!company) return;
    const body = {
      title: title.trim() || lines.find((l) => l.description.trim())?.description || '',
      supplier_name: supplier.trim() || null,
      supplier_id: supplierId,
      needed_by: neededBy || null,
      reason: reason.trim() || null,
      job_id: jobId,
      prices_include_vat: inclusive,
      lines: lines
        .filter((l) => l.description.trim())
        .map(({ description, quantity_milli, unit_price_minor, vat_code }) => ({
          description,
          quantity_milli,
          unit_price_minor,
          vat_code,
        })),
      photo_ids: photos.map((p) => p.id),
    };
    const done = await save.run(async () => {
      if (editId && existing) {
        const saved = await sendJson<{ data: PurchaseRequest }>(
          'PUT',
          `purchasing/requests/${editId}`,
          {
            ...body,
            lock_version: existing.lock_version,
          },
        );
        return ask
          ? sendJson<{ data: PurchaseRequest }>('POST', `purchasing/requests/${editId}/submit`)
          : saved;
      }
      return sendJson<{ data: PurchaseRequest }>('POST', 'purchasing/requests', {
        company_id: company,
        ask,
        ...body,
      });
    });
    if (done) {
      void queryClient.invalidateQueries({ queryKey: ['purchasing'] });
      navigate(`/purchases/requests/${done.data.id}`);
    }
  }

  return (
    <div className="mx-auto flex w-full max-w-xl flex-col gap-4">
      <Link to="/purchases" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Purchases
      </Link>
      <header>
        <h1 className="text-2xl font-bold">
          {editId ? 'Change the request' : 'Ask to buy something'}
        </h1>
        <p className="text-sm text-text-muted">
          Take a photo, say what you need, and send it for approval. You’ll hear back here and on
          your phone.
        </p>
      </header>
      {companies.length > 1 && !editId ? (
        <select
          aria-label="Company"
          value={company}
          onChange={(e) => setCompanyId(e.target.value)}
          className="min-h-11 rounded-md border border-border bg-surface px-2"
        >
          {companies.map((c) => (
            <option key={c.id} value={c.id}>
              For {c.name}
            </option>
          ))}
        </select>
      ) : null}

      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm">
        {photos.length === 0 ? (
          <CameraButton
            onFiles={(f) => void addPhotos(f)}
            busy={upload.busy}
            disabled={!company}
            big
          />
        ) : (
          <>
            <PhotoStrip
              photos={photos}
              onRemove={(id) => setPhotos((p) => p.filter((x) => x.id !== id))}
            />
            <div className="flex flex-wrap gap-2">
              <Button type="button" onClick={() => void fillFromPhoto()} loading={reading.busy}>
                <Sparkles aria-hidden className="h-4 w-4" /> Fill in from the photo
              </Button>
              <CameraButton
                onFiles={(f) => void addPhotos(f)}
                busy={upload.busy}
                label="Add another"
              />
            </div>
          </>
        )}
        {(existing?.photos.length ?? 0) > 0 ? (
          <div>
            <p className="mb-1 text-xs text-text-muted">Already on the request</p>
            <PhotoStrip photos={existing!.photos} />
          </div>
        ) : null}
        {aiNote ? (
          <p role="status" className="rounded-md bg-brand/10 px-3 py-2 text-sm">
            {aiNote}
          </p>
        ) : null}
        <FormMessage
          message={upload.message ?? reading.message ?? Object.values(upload.fieldErrors)[0]}
        />
      </section>

      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm">
        <label className="flex flex-col gap-1 text-sm font-medium">
          What do you need?
          <input
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            placeholder="e.g. Cable for block B"
            maxLength={160}
            className="min-h-11 rounded-md border border-border bg-background px-3 font-normal"
          />
        </label>
        <LinesEditor
          key={linesKey}
          lines={lines}
          onChange={setLines}
          priceLabel={inclusive ? 'Price each (with VAT)' : 'Price each (before VAT)'}
        />
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={inclusive}
            onChange={(e) => setInclusive(e.target.checked)}
            className="h-4 w-4"
          />
          Prices include VAT (shop prices usually do)
        </label>
        <p className="flex items-baseline justify-between border-t border-border pt-3">
          <span className="text-sm text-text-muted">About</span>
          <span className="text-xl font-bold tabular-nums">{money(totals.total_minor)}</span>
        </p>
      </section>

      <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm">
        <SupplierPicker
          label="From which supplier or shop? (optional)"
          name={supplier}
          supplierId={supplierId}
          placeholder="e.g. Builders Warehouse"
          onChange={(name, picked) => {
            setSupplier(name);
            setSupplierId(picked?.id ?? null);
          }}
        />
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm font-medium">
            Needed by (optional)
            <input
              type="date"
              value={neededBy}
              onChange={(e) => setNeededBy(e.target.value)}
              className="min-h-11 rounded-md border border-border bg-background px-3 font-normal"
            />
          </label>
          <JobSelect companyId={company} value={jobId} onChange={setJobId} />
        </div>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Why? (helps the approver)
          <textarea
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            rows={2}
            maxLength={2000}
            className="rounded-md border border-border bg-background px-3 py-2 font-normal"
          />
        </label>
      </section>

      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
      <div className="flex flex-col gap-2 sm:flex-row">
        <Button
          type="button"
          onClick={() => void submit(true)}
          loading={save.busy}
          disabled={!ready || !company}
          className="sm:flex-1"
        >
          <Send aria-hidden className="h-4 w-4" /> Ask for approval
        </Button>
        <Button
          type="button"
          variant="secondary"
          onClick={() => void submit(false)}
          disabled={!ready || save.busy || !company}
        >
          Save for later
        </Button>
      </div>
      {missingPrice ? (
        <p className="-mt-2 text-xs text-text-muted">
          A line has no price yet. You can still ask; the approver will see it’s an estimate.
        </p>
      ) : null}
    </div>
  );
}
