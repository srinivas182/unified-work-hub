import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import { toMinor } from '../../lib/stock';
import {
  ALERT_CHOICES,
  kindLabel,
  niceDate,
  renewalLabel,
  type ContractDetail,
  type PartyKind,
  type Renewal,
  type Starter,
} from '../../lib/contracts';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';

const select = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';

/** Add or change a contract. Works out the decide-by date as you type, so the alert is never a surprise. */
export function ContractDialog({
  companyId,
  contract,
  starter,
  onClose,
  onSaved,
}: {
  companyId: string;
  contract?: ContractDetail;
  starter?: Starter;
  onClose: () => void;
  onSaved: (c: ContractDetail) => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const people = useAssignable(companyId);
  const [ends, setEnds] = useState(contract?.ends_on ?? '');
  const [notice, setNotice] = useState(String(contract?.notice_days ?? starter?.notice_days ?? 30));
  const [alertDays, setAlertDays] = useState(String(contract?.alert_days ?? 30));
  const [renewal, setRenewal] = useState<Renewal>(
    contract?.renewal ?? starter?.renewal ?? 'manual',
  );
  const e = submit.fieldErrors;
  const decide =
    ends && /^\d{4}-\d{2}-\d{2}$/.test(ends)
      ? new Date(Date.parse(`${ends}T00:00:00Z`) - Number(notice || 0) * 86_400_000)
          .toISOString()
          .slice(0, 10)
      : '';

  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const text = (k: string) => String(f.get(k) ?? '').trim();
    const value = text('value');
    const body = {
      title: text('title'),
      party_kind: text('party_kind'),
      party_name: text('party_name'),
      reference: text('reference') || null,
      starts_on: text('starts_on'),
      ends_on: text('ends_on') || null,
      notice_days: Number(text('notice_days') || 0),
      alert_days: Number(alertDays),
      renewal: text('renewal'),
      renew_months: Number(text('renew_months') || 12),
      value_minor: value ? toMinor(value) : null,
      value_period: text('value_period'),
      owner_id: text('owner_id') || null,
      notes: text('notes') || null,
    };
    const r = await submit.run(() =>
      contract
        ? sendJson<{ data: ContractDetail }>('PATCH', `contracts/${contract.id}`, body)
        : sendJson<{ data: ContractDetail }>('POST', 'contracts', {
            ...body,
            company_id: companyId,
          }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['contracts', companyId] });
      onSaved(r.data);
    }
  }

  return (
    <Dialog
      title={contract ? 'Change contract' : 'Add a contract'}
      subtitle="We work out the notice date and give the owner a job to decide, in good time."
      onClose={onClose}
      wide
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
        <div className="sm:col-span-2">
          <Field
            label="What it is"
            name="title"
            required
            defaultValue={contract?.title ?? starter?.title ?? ''}
            placeholder="Office lease, Braamfontein"
            error={e.title}
          />
        </div>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          With a
          <select
            name="party_kind"
            defaultValue={contract?.party_kind ?? starter?.party_kind ?? 'supplier'}
            className={select}
          >
            {(Object.keys(kindLabel) as PartyKind[]).map((k) => (
              <option key={k} value={k}>
                {kindLabel[k].toLowerCase()}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Name"
          name="party_name"
          required
          defaultValue={contract?.party_name ?? ''}
          placeholder="Growthpoint"
          error={e.party_name}
        />
        <Field
          label="Starts"
          name="starts_on"
          type="date"
          required
          defaultValue={contract?.starts_on ?? ''}
          error={e.starts_on}
        />
        <Field
          label="Ends"
          name="ends_on"
          type="date"
          value={ends}
          onChange={(x) => setEnds(x.target.value)}
          hint="Leave empty if it runs until someone cancels."
          error={e.ends_on}
        />
        <Field
          label="Notice needed (days)"
          name="notice_days"
          type="number"
          min={0}
          max={730}
          value={notice}
          onChange={(x) => setNotice(x.target.value)}
          error={e.notice_days}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          At the end
          <select
            name="renewal"
            value={renewal}
            onChange={(x) => setRenewal(x.target.value as Renewal)}
            className={select}
          >
            {(Object.keys(renewalLabel) as Renewal[]).map((k) => (
              <option key={k} value={k}>
                {renewalLabel[k]}
              </option>
            ))}
          </select>
        </label>
        {decide ? (
          <div
            className="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-md bg-brand/10 px-3 py-2 text-sm sm:col-span-2"
            role="status"
          >
            {renewal === 'none' ? (
              <span>It ends on {niceDate(ends)}.</span>
            ) : (
              <span>
                Decide by <span className="font-semibold">{niceDate(decide)}</span>.
              </span>
            )}
            <label className="flex items-center gap-1.5">
              Tell the owner
              <select
                aria-label="How early to tell the owner"
                value={alertDays}
                onChange={(x) => setAlertDays(x.target.value)}
                className="min-h-9 rounded-md border border-border bg-surface px-2 text-sm"
              >
                {ALERT_CHOICES.map((d) => (
                  <option key={d} value={d}>
                    {d === 14 ? '2 weeks' : d === 30 ? 'a month' : `${d / 30} months`}
                  </option>
                ))}
              </select>
              before, then a week before and on the day.
            </label>
          </div>
        ) : null}
        {renewal === 'auto' ? (
          <Field
            label="Renews for (months)"
            name="renew_months"
            type="number"
            min={1}
            max={120}
            defaultValue={contract?.renew_months ?? 12}
            error={e.renew_months}
          />
        ) : (
          <input type="hidden" name="renew_months" value={contract?.renew_months ?? 12} />
        )}
        <div className="flex items-end gap-2">
          <div className="min-w-0 flex-1">
            <Field
              label="Value (R, optional)"
              name="value"
              inputMode="decimal"
              defaultValue={contract?.value_minor != null ? String(contract.value_minor / 100) : ''}
              error={e.value_minor}
            />
          </div>
          <select
            aria-label="Value is per"
            name="value_period"
            defaultValue={contract?.value_period ?? starter?.value_period ?? 'month'}
            className={`${select} w-32 shrink-0`}
          >
            <option value="month">a month</option>
            <option value="year">a year</option>
            <option value="once">once</option>
          </select>
        </div>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Who looks after it
          <select name="owner_id" defaultValue={contract?.owner_id ?? ''} className={select}>
            <option value="">Me</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Reference (optional)"
          name="reference"
          defaultValue={contract?.reference ?? ''}
          placeholder="Lease 2024/118"
          error={e.reference}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Notes (optional)
          <textarea
            name="notes"
            rows={2}
            defaultValue={contract?.notes ?? ''}
            className="rounded-md border border-border bg-surface px-3 py-2 text-sm"
          />
        </label>
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
        </div>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            {contract ? 'Save' : 'Add contract'}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
