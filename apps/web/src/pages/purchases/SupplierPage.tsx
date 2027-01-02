import { useState, type FormEvent } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Check, FileText, Link2, Upload } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendForm, sendJson } from '../../lib/quotes';
import {
  docStateTone,
  docStateWords,
  documentKinds,
  orderLabel,
  useSupplier,
  type SupplierDetail,
} from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';
import { Chip } from './parts';
import { DocChip } from './SuppliersTab';
import { BankSection } from './BankSection';

const input = 'min-h-11 rounded-md border border-border bg-background px-3 font-normal';

/** One supplier, shared by the group: details, documents, orders and the portal link (Sprint 23B). */
export function SupplierPage() {
  const { supplierId } = useParams();
  const supplier = useSupplier(supplierId);
  const s = supplier.data;
  const queryClient = useQueryClient();
  const linkAction = useSubmit();
  const [link, setLink] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);

  if (supplier.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!s) return <p className="text-sm text-text-muted">This supplier isn’t available.</p>;
  const put = (d: SupplierDetail) => queryClient.setQueryData(['purchasing', 'supplier', d.id], d);

  async function makeLink() {
    const r = await linkAction.run(() =>
      sendJson<{ data: { url: string } }>('POST', `purchasing/suppliers/${s!.id}/link`),
    );
    if (r) {
      setLink(r.data.url);
      await navigator.clipboard
        ?.writeText(r.data.url)
        .then(() => setCopied(true))
        .catch(() => undefined);
    }
  }

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-4">
      <Link
        to="/purchases?tab=suppliers"
        className="inline-flex items-center gap-1 text-sm text-text-muted"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> Suppliers
      </Link>
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-2xl font-bold break-words">{s.name}</h1>
          <p className="text-sm text-text-muted">
            {s.companies.length
              ? `Used by ${s.companies.map((c) => c.name).join(' and ')}`
              : 'Not used yet'}
          </p>
        </div>
        <div className="flex flex-wrap gap-1">
          <DocChip label="B-BBEE" state={s.document_status.bbbee} />
          <DocChip label="Tax clearance" state={s.document_status.tax_clearance} />
        </div>
      </header>
      <SummaryStrip subject="supplier" id={supplierId} />
      {s.balance ? (
        <section
          aria-label="What we owe"
          className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <div>
            <h2 className="font-semibold">What we owe {s.name}</h2>
            <p className="text-2xl font-bold tabular-nums">{money(s.balance.owed_minor)}</p>
            <p
              className={`text-sm ${s.balance.overdue_minor > 0 ? 'font-semibold text-danger' : 'text-text-muted'}`}
            >
              {s.balance.owed_minor === 0
                ? 'Nothing owed right now.'
                : s.balance.overdue_minor > 0
                  ? `${money(s.balance.overdue_minor)} of it is overdue`
                  : `${s.balance.invoices} ${s.balance.invoices === 1 ? 'invoice' : 'invoices'}, none late`}
              {s.balance.companies.length > 1
                ? ` · ${s.balance.companies.map((c) => `${c.company} ${money(c.owed_minor)}`).join(', ')}`
                : ''}
            </p>
          </div>
          {s.balance.owed_minor > 0 ? (
            <Link
              to="/to-pay"
              className="inline-flex min-h-11 items-center justify-center rounded-md border border-border px-4 text-sm font-semibold hover:bg-background"
            >
              See what’s to pay
            </Link>
          ) : null}
        </section>
      ) : null}

      {s.can_manage ? (
        <section className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm">
          <h2 className="font-semibold">Supplier portal</h2>
          <p className="text-sm text-text-muted">
            Free for {s.name}: they see their orders from every company in the group, accept them,
            tell you when they’ll deliver, ask questions and send their documents. Each order email
            has their link; make one here to send yourself.
          </p>
          <div className="flex flex-wrap items-center gap-2">
            <Button
              type="button"
              variant="secondary"
              onClick={() => void makeLink()}
              loading={linkAction.busy}
            >
              <Link2 aria-hidden className="h-4 w-4" /> Copy a portal link
            </Button>
            {copied ? (
              <span
                role="status"
                className="inline-flex items-center gap-1 text-sm text-emerald-700"
              >
                <Check aria-hidden className="h-4 w-4" /> Copied. It works for 90 days.
              </span>
            ) : link ? (
              <input
                readOnly
                value={link}
                aria-label="Portal link"
                className="min-h-10 flex-1 rounded-md border border-border bg-background px-2 text-xs"
              />
            ) : null}
          </div>
          <FormMessage message={linkAction.message} />
        </section>
      ) : null}

      <Details supplier={s} onSaved={put} />
      <BankSection supplier={s} onChange={() => void supplier.refetch()} />
      <Documents supplier={s} onAdded={() => void supplier.refetch()} />

      <section className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <h2 className="mb-2 font-semibold">Orders</h2>
        {s.orders.length === 0 ? (
          <p className="text-sm text-text-muted">No orders yet.</p>
        ) : (
          <ul className="divide-y divide-border">
            {s.orders.map((o) => (
              <li key={o.id}>
                <Link
                  to={`/purchases/orders/${o.id}`}
                  className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 hover:underline"
                >
                  <span className="w-28 font-mono text-sm text-text-muted">{o.number}</span>
                  <span className="flex-1 text-sm">{o.company}</span>
                  {o.supplier_answer === 'accepted' ? (
                    <Chip status="approved" label="Accepted" />
                  ) : null}
                  {o.supplier_answer === 'declined' ? (
                    <Chip status="declined" label="Declined" />
                  ) : null}
                  <Chip status={o.status} label={orderLabel[o.status]} />
                  <span className="w-28 text-right font-semibold tabular-nums">
                    {money(o.total_minor)}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function Details({
  supplier: s,
  onSaved,
}: {
  supplier: SupplierDetail;
  onSaved: (d: SupplierDetail) => void;
}) {
  const save = useSubmit();
  const [saved, setSaved] = useState(false);
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim() || null;
    const level = String(f.get('bbbee_level') ?? '');
    const done = await save.run(() =>
      sendJson<{ data: SupplierDetail }>('PATCH', `purchasing/suppliers/${s.id}`, {
        name: text('name') ?? s.name,
        contact_name: text('contact_name'),
        email: text('email'),
        phone: text('phone'),
        vat_number: text('vat_number'),
        registration_number: text('registration_number'),
        address: text('address'),
        notes: text('notes'),
        bbbee_level: level === '' ? null : Number(level),
      }),
    );
    if (done) {
      onSaved(done.data);
      setSaved(true);
    }
  }
  const field = (name: keyof SupplierDetail, label: string, type = 'text') => (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      <input
        name={name}
        type={type}
        defaultValue={(s[name] as string | null) ?? ''}
        disabled={!s.can_manage}
        className={input}
      />
    </label>
  );
  return (
    <form
      onSubmit={(e) => void submit(e)}
      onChange={() => setSaved(false)}
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="font-semibold">Details</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        {field('name', 'Name')}
        {field('contact_name', 'Contact person')}
        {field('email', 'Email for orders', 'email')}
        {field('phone', 'Phone', 'tel')}
        {field('vat_number', 'VAT number')}
        {field('registration_number', 'Company registration number')}
        <label className="flex flex-col gap-1 text-sm font-medium">
          B-BBEE level
          <select
            name="bbbee_level"
            defaultValue={s.bbbee_level ?? ''}
            disabled={!s.can_manage}
            className={input}
          >
            <option value="">Not known</option>
            {[1, 2, 3, 4, 5, 6, 7, 8].map((n) => (
              <option key={n} value={n}>
                Level {n}
              </option>
            ))}
            <option value={0}>Non-compliant</option>
          </select>
        </label>
      </div>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Address
        <textarea
          name="address"
          defaultValue={s.address ?? ''}
          rows={2}
          disabled={!s.can_manage}
          className="rounded-md border border-border bg-background px-3 py-2 font-normal"
        />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        Notes for buyers
        <textarea
          name="notes"
          defaultValue={s.notes ?? ''}
          rows={2}
          disabled={!s.can_manage}
          className="rounded-md border border-border bg-background px-3 py-2 font-normal"
        />
      </label>
      {s.can_manage ? (
        <div className="flex items-center gap-3">
          <Button type="submit" loading={save.busy}>
            Save
          </Button>
          {saved ? (
            <span role="status" className="inline-flex items-center gap-1 text-sm text-emerald-700">
              <Check aria-hidden className="h-4 w-4" /> Saved
            </span>
          ) : null}
        </div>
      ) : null}
      <FormMessage message={save.message ?? Object.values(save.fieldErrors)[0]} />
    </form>
  );
}

function Documents({ supplier: s, onAdded }: { supplier: SupplierDetail; onAdded: () => void }) {
  const add = useSubmit();
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const body = new FormData(form);
    const done = await add.run(() => sendForm(`purchasing/suppliers/${s.id}/documents`, body));
    if (done) {
      form.reset();
      onAdded();
    }
  }
  return (
    <section className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm">
      <h2 className="font-semibold">Documents</h2>
      {s.documents.length === 0 ? (
        <p className="text-sm text-text-muted">
          No documents yet. The supplier can send them from their portal.
        </p>
      ) : (
        <ul className="divide-y divide-border">
          {s.documents.map((d) => (
            <li key={d.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
              <FileText aria-hidden className="h-4 w-4 text-text-muted" />
              <a href={d.url} className="flex-1 font-medium underline">
                {documentKinds[d.kind] ?? d.kind}
              </a>
              {d.from === 'supplier' ? (
                <span className="text-xs text-text-muted">from the supplier</span>
              ) : null}
              {d.expires_on ? (
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-semibold ${docStateTone[d.state]}`}
                >
                  {docStateWords[d.state]} ·{' '}
                  {new Date(d.expires_on).toLocaleDateString('en-ZA', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                  })}
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      {s.can_manage ? (
        <form
          onSubmit={(e) => void submit(e)}
          className="flex flex-wrap items-end gap-2"
          aria-label="Add a document"
        >
          <label className="flex flex-col gap-1 text-sm font-medium">
            Kind
            <select name="kind" className={input}>
              {Object.entries(documentKinds).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Runs out on
            <input name="expires_on" type="date" className={input} />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            File
            <input
              name="file"
              type="file"
              required
              accept="application/pdf,image/*"
              className="text-sm"
            />
          </label>
          <Button type="submit" variant="secondary" loading={add.busy}>
            <Upload aria-hidden className="h-4 w-4" /> Add
          </Button>
          <FormMessage message={add.message ?? Object.values(add.fieldErrors)[0]} />
        </form>
      ) : null}
    </section>
  );
}
