import { useState, type FormEvent } from 'react';
import { Landmark, PhoneCall, ShieldCheck } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { banks, type BankDetails, type SupplierDetail } from '../../lib/purchasing';
import { FormMessage } from '../auth/AuthLayout';

const input = 'min-h-11 rounded-md border border-border bg-background px-3 font-normal';

/**
 * A supplier's bank details (Sprint 23D): new details never count until
 * someone else phones the supplier on the number that was on file and ticks
 * that they did. Screens show only the last four digits.
 */
export function BankSection({
  supplier: s,
  onChange,
}: {
  supplier: SupplierDetail;
  onChange: () => void;
}) {
  const bank = s.bank;
  const [changing, setChanging] = useState(false);
  const act = useSubmit();
  const [phoned, setPhoned] = useState(false);
  const [note, setNote] = useState('');
  if (!bank) return null;
  const p = bank.pending;

  async function decide(kind: 'verify' | 'reject') {
    if (!p?.id) return;
    const done = await act.run(() =>
      sendJson<{ data: BankDetails }>(
        'POST',
        `purchasing/bank-accounts/${p.id}/${kind}`,
        kind === 'verify' ? { phoned, note: note || null } : { note },
      ),
    );
    if (done) onChange();
  }

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const done = await act.run(() =>
      sendJson<{ data: BankDetails }>('POST', `purchasing/suppliers/${s.id}/bank`, {
        bank: f.get('bank'),
        account_holder: f.get('account_holder'),
        account_number: f.get('account_number'),
        branch_code: String(f.get('branch_code') ?? '') || null,
        account_type: String(f.get('account_type') ?? '') || null,
      }),
    );
    if (done) {
      setChanging(false);
      onChange();
    }
  }

  return (
    <section
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      aria-label="Bank details"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <Landmark aria-hidden className="h-5 w-5 text-brand" /> Bank details
      </h2>
      {bank.current ? (
        <p className="text-sm">
          <ShieldCheck
            aria-hidden
            className="mr-1.5 inline h-4 w-4 align-[-3px] text-emerald-700"
          />
          {bank.current.bank} · {bank.current.account_holder} · account ending{' '}
          <span className="font-mono">{bank.current.account_ending}</span>
          <span className="text-text-muted">
            · checked by {bank.current.decided_by ?? 'phone'}
            {bank.current.decided_at
              ? ` on ${new Date(bank.current.decided_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })}`
              : ''}
          </span>
        </p>
      ) : (
        <p className="text-sm text-text-muted">No checked bank details yet.</p>
      )}

      {p ? (
        <div
          role="alert"
          className="flex flex-col gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950"
        >
          <p className="font-semibold">
            {p.requested_via === 'portal'
              ? `${p.requested_by ?? 'The supplier'} asked for new bank details in the supplier portal`
              : `${p.requested_by ?? 'A colleague'} added new bank details`}
            : {p.bank} · {p.account_holder} · ending{' '}
            <span className="font-mono">{p.account_ending}</span>
          </p>
          <p>Don’t pay into it yet. Most payment fraud starts with “please pay our new account”.</p>
          {s.can_manage ? (
            p.asked_by_me ? (
              <p className="font-medium">
                You asked for this change, so someone else must phone the supplier and confirm it.
              </p>
            ) : (
              <>
                <p className="flex items-center gap-2 font-medium">
                  <PhoneCall aria-hidden className="h-4 w-4" />
                  {p.number_to_phone
                    ? `Phone ${s.name} on ${p.number_to_phone}: the number on file before this request. Don’t use a number from the email or letter.`
                    : 'There was no phone number on file. Find their number somewhere you trust (not the request), phone them, and say where it came from.'}
                </p>
                <label className="flex items-start gap-2">
                  <input
                    type="checkbox"
                    checked={phoned}
                    onChange={(e) => setPhoned(e.target.checked)}
                    className="mt-0.5 h-4 w-4"
                  />
                  I phoned them and they confirmed the account ending {p.account_ending} is theirs.
                </label>
                <input
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  maxLength={500}
                  placeholder="Who you spoke to (and the number, if none was on file)"
                  aria-label="Note about the call"
                  className={`${input} bg-white`}
                />
                <div className="flex flex-wrap gap-2">
                  <Button
                    type="button"
                    onClick={() => void decide('verify')}
                    disabled={!phoned}
                    loading={act.busy}
                  >
                    <ShieldCheck aria-hidden className="h-4 w-4" /> They confirmed it
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() => void decide('reject')}
                    disabled={!note.trim() || act.busy}
                  >
                    It’s not them: turn it down
                  </Button>
                </div>
              </>
            )
          ) : null}
        </div>
      ) : null}

      {s.can_manage && !changing ? (
        <Button
          type="button"
          variant="secondary"
          className="self-start"
          onClick={() => setChanging(true)}
        >
          {bank.current ? 'Change bank details' : 'Add bank details'}
        </Button>
      ) : null}
      {changing ? (
        <form
          onSubmit={(e) => void submit(e)}
          className="grid gap-3 sm:grid-cols-2"
          aria-label="New bank details"
        >
          <label className="flex flex-col gap-1 text-sm font-medium">
            Bank
            <select name="bank" className={input} required>
              {banks.map((b) => (
                <option key={b}>{b}</option>
              ))}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Account holder
            <input
              name="account_holder"
              required
              maxLength={160}
              defaultValue={s.name}
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Account number
            <input
              name="account_number"
              required
              inputMode="numeric"
              pattern="[0-9 ]{6,20}"
              autoComplete="off"
              className={input}
            />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Branch code
            <input name="branch_code" inputMode="numeric" pattern="\d{6}" className={input} />
          </label>
          <label className="flex flex-col gap-1 text-sm font-medium">
            Account type
            <select name="account_type" className={input}>
              <option value="">Not sure</option>
              <option value="cheque">Cheque / current</option>
              <option value="savings">Savings</option>
              <option value="transmission">Transmission</option>
            </select>
          </label>
          <p className="text-xs text-text-muted sm:col-span-2">
            Someone else must phone {s.name} on the number on file before these are used. {s.name}{' '}
            is told by email.
          </p>
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" loading={act.busy}>
              Save for checking
            </Button>
            <Button type="button" variant="ghost" onClick={() => setChanging(false)}>
              Cancel
            </Button>
          </div>
        </form>
      ) : null}
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </section>
  );
}
