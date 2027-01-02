import { useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Check, CircleAlert, Loader2 } from 'lucide-react';
import { Button } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import {
  passes,
  range,
  sendPhoto,
  type DueCheck,
  type Item,
  type RunDetail,
} from '../../lib/compliance';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';

type Answer = { answer?: string; note?: string; photo?: string };

/** Doing a check (Sprint 44A): one tap per item; anything that fails asks for a note and becomes a job. */
export function CheckDialog({
  check,
  onClose,
  onDone,
}: {
  check: DueCheck;
  onClose: () => void;
  onDone: (r: RunDetail) => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [answers, setAnswers] = useState<Record<string, Answer>>({});
  const [ref] = useState(() => globalThis.crypto?.randomUUID?.() ?? String(Date.now()));
  const set = (key: string, patch: Answer) =>
    setAnswers((a) => ({ ...a, [key]: { ...a[key], ...patch } }));
  const failing = check.items.filter((i) => passes(i, answers[i.key]?.answer) === false).length;
  const answered = check.items.filter(
    (i) => i.type === 'text' || (answers[i.key]?.answer ?? '') !== '',
  ).length;

  async function send() {
    const body = Object.fromEntries(
      check.items.map((i) => [
        i.key,
        {
          answer:
            i.type === 'number' && answers[i.key]?.answer
              ? Number(answers[i.key]?.answer)
              : (answers[i.key]?.answer ?? null),
          note: answers[i.key]?.note ?? null,
          photo: answers[i.key]?.photo ?? null,
        },
      ]),
    );
    const r = await submit.run(() =>
      sendJson<{ data: RunDetail }>('POST', `compliance/checklists/${check.id}/runs`, {
        answers: body,
        client_ref: ref,
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', check.company_id] });
      onDone(r.data);
    }
  }

  return (
    <Dialog title={check.name} subtitle={check.place ?? undefined} onClose={onClose} wide>
      <ol className="flex flex-col gap-3">
        {check.items.map((item, i) => (
          <Row
            key={item.key}
            n={i + 1}
            item={item}
            companyId={check.company_id}
            value={answers[item.key] ?? {}}
            error={
              submit.fieldErrors[`answers.${item.key}`] ??
              submit.fieldErrors[`answers.${item.key}.photo`]
            }
            onChange={(p) => set(item.key, p)}
          />
        ))}
      </ol>
      {failing > 0 ? (
        <p
          className="flex items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm"
          role="status"
        >
          <CircleAlert aria-hidden className="h-4 w-4 text-amber-700" />
          {failing === 1 ? '1 thing needs fixing.' : `${failing} things need fixing.`} A job goes to{' '}
          {check.owner ?? 'the owner'} for each.
        </p>
      ) : null}
      <FormMessage message={submit.message} />
      <div className="flex items-center justify-end gap-2">
        <span className="mr-auto text-sm text-text-muted">
          {answered} of {check.items.length} done
        </span>
        <Button variant="secondary" onClick={onClose}>
          Cancel
        </Button>
        <Button onClick={() => void send()} disabled={submit.busy}>
          <Check aria-hidden className="h-4 w-4" /> Done
        </Button>
      </div>
    </Dialog>
  );
}

function Row({
  n,
  item,
  companyId,
  value,
  error,
  onChange,
}: {
  n: number;
  item: Item;
  companyId: string;
  value: Answer;
  error?: string;
  onChange: (p: Answer) => void;
}) {
  const ok = passes(item, value.answer);
  const file = useRef<HTMLInputElement>(null);
  const [uploading, setUploading] = useState(false);
  const choice = (v: string, label: string, tone: string) => (
    <button
      type="button"
      aria-pressed={value.answer === v}
      onClick={() => onChange({ answer: v })}
      className={`min-h-10 min-w-16 rounded-md border px-3 text-sm font-semibold ${value.answer === v ? tone : 'border-border bg-surface'}`}
    >
      {label}
    </button>
  );
  return (
    <li
      className={`flex flex-col gap-2 rounded-lg border p-3 ${ok === false ? 'border-amber-300 bg-amber-50/60' : 'border-border bg-surface'}`}
    >
      <div className="flex flex-wrap items-center gap-2">
        <span className="min-w-[14rem] flex-1 text-sm font-medium">
          {n}. {item.label}
          {item.type === 'number' && range(item) ? (
            <span className="block text-xs font-normal text-text-muted">
              Should be {range(item)}
            </span>
          ) : null}
        </span>
        {item.type === 'yes_no' ? (
          <div className="flex gap-1.5" role="group" aria-label={item.label}>
            {choice('yes', 'Yes', 'border-emerald-500 bg-emerald-600 text-white')}
            {choice('no', 'No', 'border-amber-500 bg-amber-500 text-black')}
            {choice('na', 'N/A', 'border-border bg-surface-muted')}
          </div>
        ) : item.type === 'number' ? (
          <label className="flex items-center gap-1.5 text-sm">
            <input
              aria-label={item.label}
              inputMode="decimal"
              value={value.answer ?? ''}
              onChange={(e) => onChange({ answer: e.target.value.replace(',', '.') })}
              className="min-h-10 w-24 rounded-md border border-border bg-surface px-2 text-right tabular-nums"
            />
            {item.unit}
          </label>
        ) : (
          <input
            aria-label={item.label}
            value={value.answer ?? ''}
            onChange={(e) => onChange({ answer: e.target.value })}
            className="min-h-10 w-full rounded-md border border-border bg-surface px-2 text-sm sm:w-72"
          />
        )}
        <button
          type="button"
          onClick={() => file.current?.click()}
          aria-label={`Photo for ${item.label}`}
          className={`inline-flex min-h-10 items-center gap-1 rounded-md border px-2 text-xs ${value.photo ? 'border-emerald-400 text-emerald-700' : item.photo ? 'border-brand text-brand' : 'border-border text-text-muted'}`}
        >
          {uploading ? (
            <Loader2 aria-hidden className="h-4 w-4 animate-spin" />
          ) : (
            <Camera aria-hidden className="h-4 w-4" />
          )}
          {value.photo ? 'Photo added' : item.photo ? 'Photo needed' : 'Photo'}
        </button>
        <input
          ref={file}
          type="file"
          accept="image/*"
          capture="environment"
          className="sr-only"
          tabIndex={-1}
          onChange={async (e) => {
            const f = e.target.files?.[0];
            e.target.value = '';
            if (!f) return;
            setUploading(true);
            try {
              onChange({ photo: await sendPhoto(companyId, f) });
            } finally {
              setUploading(false);
            }
          }}
        />
      </div>
      {ok === false ? (
        <input
          aria-label={`What's wrong: ${item.label}`}
          placeholder="What’s wrong? (goes on the job)"
          value={value.note ?? ''}
          onChange={(e) => onChange({ note: e.target.value })}
          className="min-h-10 rounded-md border border-amber-300 bg-surface px-2 text-sm"
        />
      ) : null}
      {error ? (
        <p role="alert" className="text-xs font-semibold text-danger">
          {error}
        </p>
      ) : null}
    </li>
  );
}
