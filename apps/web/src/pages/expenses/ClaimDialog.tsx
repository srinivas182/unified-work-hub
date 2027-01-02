import { useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Car, Loader2, Receipt as ReceiptIcon, Sparkles, X } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { rand } from '../../lib/bookings';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { toMinor } from '../../lib/stock';
import {
  sendReceipt,
  useExpenseSettings,
  vatIn,
  type ClaimDetail,
  type Receipt,
} from '../../lib/expenses';
import { FormMessage } from '../auth/AuthLayout';
import { JobSelect } from '../purchases/parts';
import { Dialog } from '../../components/ui/Dialog';

const select = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';
const money = (minor: number | null | undefined) =>
  minor == null ? '' : (minor / 100).toFixed(2).replace(/\.00$/, '');

/**
 * Claim an expense (Sprint 43C): photograph the slip and it fills itself in;
 * or claim kilometres in your own car at the company's rate.
 */
export function ClaimDialog({
  companyId,
  today,
  onClose,
  onSaved,
}: {
  companyId: string;
  today: string;
  onClose: () => void;
  onSaved: (c: ClaimDetail) => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const settings = useExpenseSettings(companyId);
  const [kind, setKind] = useState<'spend' | 'km'>('spend');
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const [reading, setReading] = useState(false);
  const [readError, setReadError] = useState<string>();
  const [noSlip, setNoSlip] = useState(false);
  const [date, setDate] = useState(today);
  const [merchant, setMerchant] = useState('');
  const [category, setCategory] = useState('');
  const [amount, setAmount] = useState('');
  const [vat, setVat] = useState('');
  const [vatTouched, setVatTouched] = useState(false);
  const [km, setKm] = useState('');
  const [jobId, setJobId] = useState<string | null>(null);
  const form = useRef<HTMLFormElement>(null);
  const file = useRef<HTMLInputElement>(null);
  const e = submit.fieldErrors;
  const cats = settings.data?.categories ?? [];
  const vatOk = cats.find((c) => c.key === category)?.vat ?? true;
  const rate = settings.data?.km_rate_minor ?? 495;
  const kmTotal = Math.round((Math.round(Number(km || 0) * 10) * rate) / 10);
  const shownVat = !vatOk
    ? ''
    : vatTouched
      ? vat
      : amount && toMinor(amount)
        ? money(vatIn(toMinor(amount) ?? 0))
        : '';

  async function pick(f: File) {
    setReading(true);
    setReadError(undefined);
    try {
      const r = await sendReceipt(companyId, f);
      setReceipt(r);
      setNoSlip(false);
      const s = r.suggestion;
      if (s) {
        if (s.spent_on && s.spent_on <= today) setDate(s.spent_on);
        if (s.merchant) setMerchant(s.merchant);
        if (s.category) setCategory(s.category);
        if (s.amount_minor != null) setAmount(money(s.amount_minor));
        if (s.vat_minor != null) {
          setVat(money(s.vat_minor));
          setVatTouched(true);
        }
      }
    } catch {
      setReadError('That photo couldn’t be added. Try again, or a smaller photo.');
    } finally {
      setReading(false);
    }
  }

  async function save(el: HTMLFormElement, confirm: boolean) {
    const f = new FormData(el);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const body =
      kind === 'km'
        ? {
            company_id: companyId,
            kind,
            spent_on: date,
            km: Number(km || 0),
            description: text('description') || null,
            job_id: jobId,
          }
        : {
            company_id: companyId,
            kind,
            spent_on: date,
            merchant: merchant.trim() || null,
            category,
            amount_minor: toMinor(amount) ?? 0,
            vat_minor: vatOk ? (toMinor(shownVat) ?? 0) : 0,
            description: text('description') || null,
            job_id: jobId,
            receipt: receipt?.receipt ?? null,
            receipt_name: receipt?.name ?? null,
            no_receipt_reason: noSlip ? text('no_receipt_reason') || null : null,
          };
    const r = await submit.run(() =>
      sendJson<{ data: ClaimDetail }>('POST', 'expenses', {
        ...body,
        confirm_duplicate: confirm,
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['expenses', companyId] });
      onSaved(r.data);
    }
  }

  const duplicate = submit.code === 'duplicate' ? submit.problem?.detail : undefined;

  return (
    <Dialog
      title="Claim an expense"
      subtitle="It goes to your manager to approve, then finance pays you back."
      onClose={onClose}
      wide
    >
      <div
        role="tablist"
        className="flex self-start rounded-full border border-border bg-surface p-0.5"
      >
        {(
          [
            ['spend', 'I paid for something', ReceiptIcon],
            ['km', 'I drove my own car', Car],
          ] as const
        ).map(([k, label, Icon]) => (
          <button
            key={k}
            type="button"
            role="tab"
            aria-selected={kind === k}
            onClick={() => setKind(k)}
            className={`inline-flex min-h-9 items-center gap-1.5 rounded-full px-4 text-sm ${kind === k ? 'bg-brand font-semibold text-brand-contrast' : ''}`}
          >
            <Icon aria-hidden className="h-4 w-4" /> {label}
          </button>
        ))}
      </div>

      <form
        ref={form}
        onSubmit={(ev) => {
          ev.preventDefault();
          void save(ev.currentTarget, false);
        }}
        className="grid gap-3 sm:grid-cols-2"
        noValidate
      >
        {kind === 'spend' ? (
          <div className="sm:col-span-2">
            {receipt ? (
              <div className="flex flex-wrap items-center gap-3 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm">
                <ReceiptIcon aria-hidden className="h-5 w-5 text-emerald-700" />
                <span className="min-w-0 flex-1">
                  <span className="font-semibold">{receipt.name}</span>
                  {receipt.suggestion ? (
                    <span className="flex items-center gap-1 text-xs text-emerald-800">
                      <Sparkles aria-hidden className="h-3.5 w-3.5" /> We filled this in from the
                      slip. Check it before you send.
                    </span>
                  ) : null}
                </span>
                <button
                  type="button"
                  aria-label="Remove the photo"
                  onClick={() => setReceipt(null)}
                  className="rounded p-1 hover:bg-emerald-100"
                >
                  <X aria-hidden className="h-4 w-4" />
                </button>
              </div>
            ) : (
              <>
                <button
                  type="button"
                  onClick={() => file.current?.click()}
                  disabled={reading}
                  className="flex w-full flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-brand/50 bg-brand/5 px-4 py-5 font-semibold text-brand hover:bg-brand/10"
                >
                  {reading ? (
                    <Loader2 aria-hidden className="h-7 w-7 animate-spin" />
                  ) : (
                    <Camera aria-hidden className="h-7 w-7" />
                  )}
                  {reading ? 'Reading the slip…' : 'Take a photo of the slip'}
                  <span className="text-xs font-normal text-text-muted">
                    Or choose a photo or PDF. We read it and fill in the rest.
                  </span>
                </button>
                <input
                  ref={file}
                  type="file"
                  accept="image/*,application/pdf"
                  capture="environment"
                  aria-label="Photo of the slip"
                  className="sr-only"
                  onChange={(x) => {
                    const f = x.target.files?.[0];
                    if (f) void pick(f);
                    x.target.value = '';
                  }}
                />
                {e.receipt && !noSlip ? (
                  <p role="alert" className="mt-1 text-xs font-semibold text-danger">
                    {e.receipt}
                  </p>
                ) : null}
                <FormMessage message={readError} />
                <button
                  type="button"
                  onClick={() => setNoSlip((v) => !v)}
                  className="mt-1 text-xs font-semibold text-brand hover:underline"
                >
                  {noSlip ? 'I have the slip after all' : 'No slip?'}
                </button>
              </>
            )}
          </div>
        ) : null}

        {kind === 'spend' && noSlip && !receipt ? (
          <div className="sm:col-span-2">
            <Field
              label="Why there’s no slip"
              name="no_receipt_reason"
              placeholder="Paid by card at the toll gate"
              error={e.receipt}
            />
          </div>
        ) : null}

        <Field
          label="When"
          name="spent_on"
          type="date"
          max={today}
          value={date}
          onChange={(x) => setDate(x.target.value)}
          error={e.spent_on}
        />

        {kind === 'spend' ? (
          <>
            <Field
              label="Where"
              name="merchant"
              value={merchant}
              onChange={(x) => setMerchant(x.target.value)}
              placeholder="Engen Soweto"
              error={e.merchant}
            />
            <label className="flex flex-col gap-1.5 text-sm font-semibold">
              What for
              <select
                name="category"
                value={category}
                onChange={(x) => setCategory(x.target.value)}
                className={select}
                aria-invalid={e.category ? true : undefined}
              >
                <option value="">Choose…</option>
                {cats.map((c) => (
                  <option key={c.key} value={c.key}>
                    {c.label}
                  </option>
                ))}
              </select>
              {e.category ? (
                <span role="alert" className="text-xs font-semibold text-danger">
                  {e.category}
                </span>
              ) : null}
            </label>
            <Field
              label="Amount paid (R)"
              name="amount"
              inputMode="decimal"
              value={amount}
              onChange={(x) => setAmount(x.target.value)}
              placeholder="650.00"
              error={e.amount_minor}
            />
            {vatOk ? (
              <Field
                label="VAT on the slip (R)"
                name="vat"
                inputMode="decimal"
                value={shownVat}
                onChange={(x) => {
                  setVat(x.target.value);
                  setVatTouched(true);
                }}
                hint="Worked out at 15%. Change it to what the slip says, or 0 if there’s no VAT."
                error={e.vat_minor}
              />
            ) : (
              <p className="self-end rounded-md bg-surface-muted px-3 py-2 text-xs text-text-muted">
                {category === 'fuel'
                  ? 'Fuel has no VAT to claim back (it’s zero-rated).'
                  : 'VAT on meals and entertainment can’t be claimed back.'}
              </p>
            )}
          </>
        ) : (
          <>
            <Field
              label="Kilometres"
              name="km"
              inputMode="decimal"
              value={km}
              onChange={(x) => setKm(x.target.value)}
              placeholder="42.5"
              error={e.km}
            />
            <p
              className="self-end rounded-md bg-brand/10 px-3 py-2 text-sm sm:col-span-2"
              role="status"
            >
              At {rand(rate)} a kilometre:{' '}
              <span className="font-semibold">{rand(kmTotal) || 'R 0'}</span>
            </p>
          </>
        )}

        <div className="sm:col-span-2">
          <Field
            label={kind === 'km' ? 'Where you drove' : 'What it was for (optional)'}
            name="description"
            placeholder={
              kind === 'km'
                ? 'Office to Dlamini Logistics, Randburg, and back'
                : 'Trunking and cable ties'
            }
            error={e.description}
          />
        </div>
        <div className="sm:col-span-2">
          <JobSelect companyId={companyId} value={jobId} onChange={setJobId} />
        </div>

        {duplicate ? (
          <div
            role="alert"
            className="flex flex-wrap items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm sm:col-span-2"
          >
            <span className="flex-1">{duplicate}</span>
            <Button
              type="button"
              variant="secondary"
              onClick={() => form.current && void save(form.current, true)}
            >
              Yes, claim it again
            </Button>
          </div>
        ) : (
          <div className="sm:col-span-2">
            <FormMessage message={submit.message} />
          </div>
        )}
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy || reading}>
            Send for approval
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
