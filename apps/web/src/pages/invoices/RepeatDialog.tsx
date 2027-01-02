import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Repeat as RepeatIcon } from 'lucide-react';
import { Button, Field, FieldError } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { money, sendJson } from '../../lib/quotes';
import { frequencyWords, whenWords, type Frequency, type Repeat } from '../../lib/repeats';
import { FormMessage } from '../auth/AuthLayout';
import { longDate } from '../quotes/paperUtils';
import { Dialog } from '../stock/StockDialogs';

/**
 * "Repeat this invoice" (Batch C, ADR-0171): how often, from when, until
 * when, and whether each one is finished and emailed or kept as a draft.
 * A sentence at the bottom says exactly what will happen.
 */
export function RepeatDialog({
  invoiceId,
  totalMinor,
  clientEmail,
  existing,
  onClose,
  onDone,
}: {
  invoiceId?: string;
  totalMinor: number;
  clientEmail: string | null;
  existing?: Repeat;
  onClose: () => void;
  onDone: (r: Repeat) => void;
}) {
  const queryClient = useQueryClient();
  const submit = useSubmit();
  const [today] = useState(() =>
    new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' }),
  );
  const [frequency, setFrequency] = useState<Frequency>(existing?.frequency ?? 'monthly');
  const [startsOn, setStartsOn] = useState(existing?.starts_on ?? today);
  const [day, setDay] = useState<number | null>(existing?.day_of_month ?? null);
  const [end, setEnd] = useState<'never' | 'date' | 'count'>(
    existing?.ends_on ? 'date' : existing?.max_count ? 'count' : 'never',
  );
  const [endsOn, setEndsOn] = useState(existing?.ends_on ?? '');
  const [count, setCount] = useState(String(existing?.max_count ?? 12));
  const [mode, setMode] = useState<'issue' | 'draft'>(existing?.mode ?? 'issue');
  const [email, setEmail] = useState(existing?.send_email ?? Boolean(clientEmail));
  const [emailTo, setEmailTo] = useState(existing?.email_to ?? clientEmail ?? '');

  const chosenDay = frequency === 'weekly' ? null : (day ?? Number(startsOn.slice(8, 10) || 1));
  const until =
    end === 'date' && endsOn
      ? `, until ${longDate(endsOn)}`
      : end === 'count' && Number(count) > 0
        ? `, ${count} times`
        : ', until you stop it';
  const what =
    mode === 'draft'
      ? 'saved as a draft for you to check and send'
      : email && emailTo
        ? `numbered and emailed to ${emailTo}`
        : 'numbered for you to send';
  const sentence = /^\d{4}-\d{2}-\d{2}$/.test(startsOn)
    ? `${whenWords(frequency, startsOn, chosenDay)}, from ${longDate(startsOn)}${until}: a new invoice for ${money(totalMinor)}, ${what}.`
    : '';

  async function save(e: FormEvent) {
    e.preventDefault();
    const ok = submit.check({
      starts_on: !startsOn
        ? 'Choose the first date.'
        : !existing && startsOn < today
          ? 'Choose a date from today onwards.'
          : '',
      ends_on:
        end === 'date' && !endsOn
          ? 'Choose the last date.'
          : end === 'date' && endsOn < startsOn
            ? 'The last date can’t be before the first.'
            : '',
      max_count:
        end === 'count' && !(Number(count) >= 1 && Number(count) <= 600)
          ? 'Choose between 1 and 600.'
          : '',
      email_to:
        mode === 'issue' && email && !emailTo.includes('@')
          ? 'Add the email address to send each invoice to.'
          : '',
    });
    if (!ok) return;
    const body = {
      frequency,
      starts_on: startsOn,
      ends_on: end === 'date' ? endsOn : null,
      max_count: end === 'count' ? Number(count) : null,
      day_of_month: chosenDay,
      mode,
      send_email: mode === 'issue' && email,
      email_to: mode === 'issue' && email ? emailTo : null,
      ...(existing ? { lock_version: existing.lock_version } : {}),
    };
    const res = await submit.run(() =>
      existing
        ? sendJson<{ data: Repeat }>('PUT', `billing/repeats/${existing.id}`, body)
        : sendJson<{ data: Repeat }>('POST', `billing/invoices/${invoiceId}/repeat`, body),
    );
    if (res) {
      void queryClient.invalidateQueries({ queryKey: ['repeats'] });
      void queryClient.invalidateQueries({ queryKey: ['invoice'] });
      onDone(res.data);
    }
  }

  const radio = 'flex min-h-10 flex-wrap items-center gap-2 text-sm';
  return (
    <Dialog
      title={existing ? 'Change how this repeats' : 'Repeat this invoice'}
      subtitle="A copy of this invoice is made on each date, with a new number and date."
      onClose={onClose}
    >
      <form noValidate onSubmit={(e) => void save(e)} className="flex flex-col gap-4">
        <label className="flex flex-col gap-1 text-sm">
          <span className="font-medium">How often</span>
          <select
            name="frequency"
            value={frequency}
            onChange={(e) => setFrequency(e.target.value as Frequency)}
            className="min-h-10 rounded-md border border-border bg-surface px-2"
          >
            {(Object.keys(frequencyWords) as Frequency[]).map((f) => (
              <option key={f} value={f}>
                {frequencyWords[f]}
              </option>
            ))}
          </select>
        </label>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field
            label="First invoice on"
            name="starts_on"
            type="date"
            value={startsOn}
            min={existing ? undefined : today}
            onChange={(e) => {
              setStartsOn(e.target.value);
              if (!existing) setDay(null);
            }}
            error={submit.fieldErrors.starts_on}
          />
          {frequency !== 'weekly' ? (
            <label className="flex flex-col gap-1 text-sm">
              <span className="font-medium">Day of the month</span>
              <select
                name="day_of_month"
                value={chosenDay ?? 1}
                onChange={(e) => setDay(Number(e.target.value))}
                className="min-h-10 rounded-md border border-border bg-surface px-2"
              >
                {Array.from({ length: 31 }, (_, i) => i + 1).map((d) => (
                  <option key={d} value={d}>
                    {d === 31 ? '31 (last day of the month)' : d}
                  </option>
                ))}
              </select>
            </label>
          ) : null}
        </div>

        <fieldset className="flex flex-col gap-1">
          <legend className="mb-1 text-sm font-medium">Stop</legend>
          <label className={radio}>
            <input
              type="radio"
              name="end"
              checked={end === 'never'}
              onChange={() => setEnd('never')}
            />{' '}
            When I stop it
          </label>
          <label className={radio}>
            <input
              type="radio"
              name="end"
              checked={end === 'date'}
              onChange={() => setEnd('date')}
            />{' '}
            After a date
            {end === 'date' ? (
              <input
                type="date"
                name="ends_on"
                aria-label="Last date"
                value={endsOn}
                min={startsOn}
                onChange={(e) => setEndsOn(e.target.value)}
                className="min-h-9 rounded-md border border-border bg-surface px-2"
              />
            ) : null}
            <FieldError message={submit.fieldErrors.ends_on} />
          </label>
          <label className={radio}>
            <input
              type="radio"
              name="end"
              checked={end === 'count'}
              onChange={() => setEnd('count')}
            />{' '}
            After
            {end === 'count' ? (
              <input
                type="number"
                name="max_count"
                aria-label="How many invoices"
                min={1}
                max={600}
                value={count}
                onChange={(e) => setCount(e.target.value)}
                className="min-h-9 w-20 rounded-md border border-border bg-surface px-2"
              />
            ) : null}
            invoices
            <FieldError message={submit.fieldErrors.max_count} />
          </label>
        </fieldset>

        <fieldset className="flex flex-col gap-1">
          <legend className="mb-1 text-sm font-medium">Each time</legend>
          <label className={radio}>
            <input
              type="radio"
              name="mode"
              checked={mode === 'issue'}
              onChange={() => setMode('issue')}
            />{' '}
            Finish it and give it its number
          </label>
          {mode === 'issue' ? (
            <div className="ml-6 flex flex-col gap-2">
              <label className={radio}>
                <input
                  type="checkbox"
                  checked={email}
                  onChange={(e) => setEmail(e.target.checked)}
                />{' '}
                Email it to the client, with the PDF and a pay link
              </label>
              {email ? (
                <Field
                  label="Email to"
                  name="email_to"
                  type="email"
                  value={emailTo}
                  onChange={(e) => setEmailTo(e.target.value)}
                  error={submit.fieldErrors.email_to}
                />
              ) : null}
            </div>
          ) : null}
          <label className={radio}>
            <input
              type="radio"
              name="mode"
              checked={mode === 'draft'}
              onChange={() => setMode('draft')}
            />{' '}
            Save it as a draft for me to check first (we’ll let you know)
          </label>
        </fieldset>

        {sentence ? (
          <p className="rounded-md bg-brand/5 p-3 text-sm" aria-live="polite">
            {sentence}
          </p>
        ) : null}
        <FormMessage message={submit.message} />
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={submit.busy}>
            <RepeatIcon aria-hidden className="h-4 w-4" />{' '}
            {existing ? 'Save changes' : 'Start repeating'}
          </Button>
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
