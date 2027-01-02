import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Check, FileText } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { toMinor } from '../../lib/approvals';
import { useSubmit } from '../../lib/forms';
import { companiesWhere, memberCompanies } from '../../lib/permissions';
import { sendJson, useBillingSettings, type CompanyBilling } from '../../lib/quotes';
import { FormMessage } from '../auth/AuthLayout';

/**
 * Each company's details for quotes (and, from 22C, invoices): legal name,
 * VAT number, address, numbering and terms (Sprint 22A).
 */
export function BillingSettingsPage() {
  const me = useMe();
  const companies = memberCompanies(me.data).filter((c) =>
    companiesWhere(me.data, 'billing.quote.view').includes(c.id),
  );
  const [companyId, setCompanyId] = useState<string | undefined>(
    () => new URLSearchParams(window.location.search).get('company') ?? undefined,
  );
  const company = companies.some((c) => c.id === companyId) ? companyId : companies[0]?.id;
  const settings = useBillingSettings(company);

  if (me.data && companies.length === 0) {
    return (
      <EmptyState
        title="Nothing to set here"
        message="Ask an admin for access to quotes."
        icon={FileText}
      />
    );
  }
  return (
    <div className="flex max-w-2xl flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <FileText aria-hidden className="h-6 w-6 text-brand" /> Quote and invoice details
          </h1>
          <p className="text-sm text-text-muted">
            What appears at the top and bottom of each company’s quotes.
          </p>
        </div>
        {companies.length > 1 ? (
          <select
            aria-label="Company"
            value={company}
            onChange={(e) => setCompanyId(e.target.value)}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        ) : null}
      </header>
      {settings.data ? (
        <SettingsForm key={settings.data.company_id} s={settings.data} />
      ) : (
        <p className="text-sm text-text-muted">Loading…</p>
      )}
    </div>
  );
}

function SettingsForm({ s }: { s: CompanyBilling }) {
  const form = useSubmit();
  const queryClient = useQueryClient();
  const [registered, setRegistered] = useState<boolean>(s.vat_registered === true);
  const [approval, setApproval] = useState<boolean>(s.quote_approval_from_minor !== null);
  const [remindersOn, setRemindersOn] = useState<boolean>(s.reminders_on);
  const [partOn, setPartOn] = useState<boolean>(s.part_payments_on ?? false);
  const [partMin, setPartMin] = useState<string>(String((s.part_payment_min_minor ?? 5000) / 100));
  const [days, setDays] = useState<number[]>(s.reminder_days);
  const [done, setDone] = useState(false);
  const locked = !s.can_change;

  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setDone(false);
    const d = new FormData(e.currentTarget);
    const text = (k: string) => String(d.get(k) ?? '').trim() || null;
    const ok = await form.run(() =>
      sendJson<{ data: CompanyBilling }>('PUT', 'billing/settings', {
        company_id: s.company_id,
        legal_name: text('legal_name'),
        registration_number: text('registration_number'),
        vat_registered: registered,
        ...(registered ? { vat_number: text('vat_number') } : {}),
        address: text('address'),
        email: text('email'),
        phone: text('phone'),
        quote_prefix: String(d.get('quote_prefix') ?? '').trim(),
        quote_valid_days: Number(d.get('quote_valid_days') ?? 30),
        quote_terms: text('quote_terms'),
        prices_include_vat: d.get('prices_include_vat') === 'on',
        invoice_prefix: String(d.get('invoice_prefix') ?? '').trim(),
        credit_prefix: String(d.get('credit_prefix') ?? '').trim(),
        invoice_due_days: Number(d.get('invoice_due_days') ?? 30),
        invoice_terms: text('invoice_terms'),
        bank_details: text('bank_details'),
        reminders_on: remindersOn,
        part_payments_on: partOn,
        part_payment_min_minor: Math.max(1, Math.round(Number(partMin || '50') * 100)),
        reminder_days: days,
        quote_approval_from_minor: approval
          ? (toMinor(String(d.get('approval_from') ?? '')) ?? 0)
          : null,
      }),
    );
    if (ok) {
      queryClient.setQueryData(['billing-settings', s.company_id], ok.data);
      setDone(true);
    }
  }

  const input = 'min-h-10 rounded-md border border-border bg-surface px-2 disabled:opacity-60';
  const err = (k: string) =>
    form.fieldErrors[k] ? <span className="text-xs text-danger">{form.fieldErrors[k]}</span> : null;

  return (
    <form onSubmit={(e) => void save(e)} className="flex flex-col gap-5 text-sm">
      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">The company</legend>
        <label className="flex flex-col gap-1">
          <span>Registered name</span>
          <input
            name="legal_name"
            defaultValue={s.legal_name ?? ''}
            placeholder={`${s.company_name} (Pty) Ltd`}
            className={input}
          />
        </label>
        <label className="flex flex-col gap-1">
          <span>Registration number</span>
          <input
            name="registration_number"
            defaultValue={s.registration_number ?? ''}
            placeholder="2019/123456/07"
            className={input}
          />
        </label>
        <label className="flex flex-col gap-1">
          <span>Address</span>
          <textarea
            name="address"
            defaultValue={s.address ?? ''}
            rows={3}
            className={`${input} py-2`}
          />
        </label>
        <div className="grid gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1">
            <span>Email on quotes</span>
            <input name="email" type="email" defaultValue={s.email ?? ''} className={input} />
            {err('email')}
          </label>
          <label className="flex flex-col gap-1">
            <span>Phone on quotes</span>
            <input name="phone" defaultValue={s.phone ?? ''} className={input} />
          </label>
        </div>
      </fieldset>

      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">VAT</legend>
        <div role="radiogroup" aria-label="Registered for VAT" className="flex gap-2">
          {[true, false].map((v) => (
            <button
              key={String(v)}
              type="button"
              role="radio"
              aria-checked={registered === v}
              onClick={() => setRegistered(v)}
              className={`min-h-10 rounded-full border px-4 ${registered === v ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
            >
              {v ? 'Registered for VAT' : 'Not registered'}
            </button>
          ))}
        </div>
        {registered ? (
          <>
            <label className="flex flex-col gap-1">
              <span>VAT number</span>
              <input
                name="vat_number"
                defaultValue={s.vat_number ?? ''}
                inputMode="numeric"
                placeholder="4xxxxxxxxx"
                className={input}
              />
              {err('vat_number')}
            </label>
            <label className="inline-flex items-center gap-2">
              <input
                type="checkbox"
                name="prices_include_vat"
                defaultChecked={s.prices_include_vat}
                className="h-4 w-4"
              />
              <span>New quotes start with prices that include VAT</span>
            </label>
            <p className="text-text-muted">
              VAT is {s.vat_rate_bp / 100}%. Each line can also be zero-rated or exempt.
            </p>
          </>
        ) : (
          <p className="text-text-muted">Quotes won’t show or charge VAT.</p>
        )}
      </fieldset>

      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">Quotes</legend>
        <p className="flex flex-wrap items-center gap-1">
          Number quotes
          <input
            name="quote_prefix"
            defaultValue={s.quote_prefix}
            aria-label="Number starts with"
            className="min-h-9 w-24 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand"
          />
          0001, and keep them valid for
          <input
            name="quote_valid_days"
            type="number"
            min={1}
            max={365}
            defaultValue={s.quote_valid_days}
            aria-label="Days valid"
            className="min-h-9 w-16 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand"
          />
          days.
        </p>
        {err('quote_prefix')}
        <div className="flex flex-wrap items-center gap-1">
          <label className="inline-flex items-center gap-2">
            <input
              type="checkbox"
              checked={approval}
              onChange={(e) => setApproval(e.target.checked)}
              className="h-4 w-4"
            />
            <span>Quotes from</span>
          </label>
          <input
            name="approval_from"
            aria-label="Approval needed from (rand)"
            inputMode="decimal"
            disabled={!approval}
            defaultValue={
              s.quote_approval_from_minor !== null
                ? String(s.quote_approval_from_minor / 100)
                : '50000'
            }
            className="min-h-9 w-28 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand disabled:opacity-50"
          />
          <span>
            rand need approval before they go out. Who approves is set in{' '}
            <Link to="/settings/approvals" className="text-brand underline">
              Who approves what
            </Link>
            .
          </span>
        </div>
        {err('quote_approval_from_minor')}
        <label className="flex flex-col gap-1">
          <span>Terms on every new quote</span>
          <textarea
            name="quote_terms"
            defaultValue={s.quote_terms ?? ''}
            rows={4}
            placeholder="50% deposit before work starts. Balance on completion."
            className={`${input} py-2`}
          />
        </label>
      </fieldset>

      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">Invoices and credit notes</legend>
        <p className="flex flex-wrap items-center gap-1">
          Number invoices
          <input
            name="invoice_prefix"
            defaultValue={s.invoice_prefix}
            aria-label="Invoice number starts with"
            className="min-h-9 w-24 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand"
          />
          0001 and credit notes
          <input
            name="credit_prefix"
            defaultValue={s.credit_prefix}
            aria-label="Credit note number starts with"
            className="min-h-9 w-24 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand"
          />
          0001. Ask to be paid within
          <input
            name="invoice_due_days"
            type="number"
            min={0}
            max={365}
            defaultValue={s.invoice_due_days}
            aria-label="Days to pay"
            className="min-h-9 w-16 rounded-md border border-dashed border-brand bg-brand/5 px-2 text-center font-semibold text-brand"
          />
          days.
        </p>
        {err('invoice_prefix')}
        {err('credit_prefix')}
        <label className="flex flex-col gap-1">
          <span>Bank details on invoices</span>
          <textarea
            name="bank_details"
            defaultValue={s.bank_details ?? ''}
            rows={3}
            placeholder={'FNB · Account 62000000000\nBranch 250655'}
            className={`${input} py-2`}
          />
        </label>
        <label className="flex flex-col gap-1">
          <span>Terms on every new invoice</span>
          <textarea
            name="invoice_terms"
            defaultValue={s.invoice_terms ?? ''}
            rows={3}
            placeholder="Payment within 30 days of the invoice date."
            className={`${input} py-2`}
          />
        </label>
      </fieldset>

      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">Polite payment reminders</legend>
        <label className="inline-flex items-center gap-2">
          <input
            type="checkbox"
            checked={remindersOn}
            onChange={(e) => setRemindersOn(e.target.checked)}
            className="h-4 w-4"
          />
          <span>Remind clients about unpaid invoices, on WhatsApp first, otherwise by email</span>
        </label>
        {remindersOn ? (
          <div role="group" aria-label="When to remind" className="flex flex-wrap gap-2">
            {[-7, -3, -1, 0, 3, 7, 14, 30].map((d) => {
              const on = days.includes(d);
              return (
                <button
                  key={d}
                  type="button"
                  aria-pressed={on}
                  onClick={() =>
                    setDays((ds) =>
                      on ? ds.filter((x) => x !== d) : [...ds, d].sort((a, b) => a - b),
                    )
                  }
                  className={`min-h-9 rounded-full border px-3 text-sm ${on ? 'border-brand bg-brand/10 font-semibold text-brand' : 'border-border'}`}
                >
                  {d < 0
                    ? `${-d} day${d === -1 ? '' : 's'} before`
                    : d === 0
                      ? 'On the due date'
                      : `${d} days after`}
                </button>
              );
            })}
          </div>
        ) : null}
        {err('reminder_days')}
      </fieldset>

      <fieldset
        disabled={locked}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <legend className="px-1 font-semibold">Paying online</legend>
        <label className="inline-flex items-center gap-2">
          <input
            type="checkbox"
            checked={partOn}
            onChange={(e) => setPartOn(e.target.checked)}
            className="h-4 w-4"
          />
          <span>Let clients pay part of an invoice online</span>
        </label>
        {partOn ? (
          <label className="flex flex-col gap-1 text-sm" style={{ maxWidth: '15rem' }}>
            <span>Smallest part payment (R)</span>
            <input
              inputMode="decimal"
              value={partMin}
              onChange={(e) => setPartMin(e.target.value)}
              className="min-h-10 rounded-md border border-border px-3"
            />
          </label>
        ) : null}
        {err('part_payment_min_minor')}
      </fieldset>

      <FormMessage message={form.message} />
      {locked ? (
        <p className="text-text-muted">
          Only people who manage the company’s billing details can change these.
        </p>
      ) : (
        <div className="flex items-center gap-3">
          <Button type="submit" loading={form.busy}>
            Save
          </Button>
          {done ? (
            <span role="status" className="flex items-center gap-1 text-success">
              <Check aria-hidden className="h-4 w-4" /> Saved
            </span>
          ) : null}
        </div>
      )}
    </form>
  );
}
