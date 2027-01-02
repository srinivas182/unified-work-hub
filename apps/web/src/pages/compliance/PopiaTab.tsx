import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { CircleAlert, CircleCheck, ExternalLink, Plus, ShieldAlert } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { sendJson } from '../../lib/quotes';
import {
  BASES,
  PERSONAL_KINDS,
  REQUEST_KINDS,
  day,
  useBreaches,
  usePopia,
  usePopiaRegister,
  usePopiaRequests,
  type Breach,
  type PopiaRequest,
} from '../../lib/compliance';
import { FormMessage } from '../auth/AuthLayout';
import { Dialog } from '../../components/ui/Dialog';

const select = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';

/** POPIA records (Sprint 44B): what's still to do, the Information Officer, the register, requests and security compromises. */
export function PopiaTab({ company, today }: { company: string; today: string }) {
  const o = usePopia(company, true);
  const [dialog, setDialog] = useState<null | 'officer' | 'activity' | 'request' | 'breach'>(null);
  const data = o.data;
  if (!data) return null;
  return (
    <div className="flex flex-col gap-4">
      <section
        className={`flex flex-col gap-2 rounded-lg border p-4 ${data.todo.length ? 'border-amber-300 bg-amber-50' : 'border-emerald-300 bg-emerald-50'}`}
      >
        <h2 className="flex items-center gap-2 font-semibold">
          {data.todo.length ? (
            <CircleAlert aria-hidden className="h-5 w-5 text-amber-700" />
          ) : (
            <CircleCheck aria-hidden className="h-5 w-5 text-emerald-700" />
          )}
          {data.todo.length
            ? `${data.todo.length} thing${data.todo.length === 1 ? '' : 's'} still to do for POPIA`
            : 'POPIA records are in order'}
        </h2>
        {data.todo.length ? (
          <ul className="list-disc pl-6 text-sm">
            {data.todo.map((t) => (
              <li key={t}>{t}</li>
            ))}
          </ul>
        ) : null}
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
          <span>
            Information Officer:{' '}
            <span className="font-semibold">{data.profile.officer ?? 'not named'}</span>
            {data.profile.registered_on
              ? ` · registered ${day(data.profile.registered_on)}${data.profile.registration_ref ? ` (${data.profile.registration_ref})` : ''}`
              : ''}
          </span>
          <Button variant="secondary" className="min-h-9 px-3" onClick={() => setDialog('officer')}>
            {data.profile.officer ? 'Change' : 'Name them'}
          </Button>
          <a
            href={data.portal}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 font-semibold text-brand hover:underline"
          >
            Information Regulator’s eServices portal{' '}
            <ExternalLink aria-hidden className="h-3.5 w-3.5" />
          </a>
        </div>
      </section>
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => setDialog('request')}>
          <Plus aria-hidden className="h-4 w-4" /> Log a request from someone
        </Button>
        <Button
          variant="secondary"
          onClick={() => setDialog('breach')}
          className="border-red-300 text-red-800"
        >
          <ShieldAlert aria-hidden className="h-4 w-4" /> Report a security compromise
        </Button>
      </div>
      <Requests company={company} />
      <Breaches company={company} />
      <Register company={company} onAdd={() => setDialog('activity')} />
      {dialog === 'officer' ? (
        <OfficerDialog company={company} data={data.profile} onClose={() => setDialog(null)} />
      ) : null}
      {dialog === 'request' ? (
        <RequestDialog company={company} today={today} onClose={() => setDialog(null)} />
      ) : null}
      {dialog === 'breach' ? (
        <BreachDialog company={company} onClose={() => setDialog(null)} />
      ) : null}
      {dialog === 'activity' ? (
        <ActivityDialog company={company} onClose={() => setDialog(null)} />
      ) : null}
    </div>
  );
}

function Requests({ company }: { company: string }) {
  const list = usePopiaRequests(company);
  const [open, setOpen] = useState<PopiaRequest | null>(null);
  const rows = list.data ?? [];
  return (
    <section className="flex flex-col gap-2">
      <h2 className="font-semibold">Requests from people</h2>
      {rows.length === 0 ? (
        <p className="rounded-lg border border-dashed border-border p-4 text-sm text-text-muted">
          When someone asks to see, correct or delete their information, log it here. It must be
          answered within 30 days.
        </p>
      ) : (
        <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
          {rows.map((r) => (
            <li key={r.id}>
              <button
                type="button"
                onClick={() => setOpen(r)}
                className="flex w-full flex-wrap items-center gap-3 px-3 py-2.5 text-left text-sm hover:bg-surface-muted"
              >
                <span className="min-w-[12rem] flex-1">
                  <span className="font-semibold">{r.requester}</span> · {r.kind_label}
                  <span className="block text-xs text-text-muted">
                    Received {day(r.received_on)}
                    {r.extended ? ' · extended' : ''}
                  </span>
                </span>
                <span
                  className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${r.status !== 'open' ? 'bg-surface-muted text-text-muted ring-border' : (r.days_left ?? 0) < 0 ? 'bg-red-50 text-red-800 ring-red-300' : (r.days_left ?? 0) <= 7 ? 'bg-amber-50 text-amber-900 ring-amber-300' : 'bg-sky-50 text-sky-900 ring-sky-300'}`}
                >
                  {r.status === 'done'
                    ? 'Answered'
                    : r.status === 'refused'
                      ? 'Refused'
                      : (r.days_left ?? 0) < 0
                        ? `Late: was due ${day(r.due_on)}`
                        : `Answer by ${day(r.due_on)} (${r.days_left} days)`}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {open ? <RequestDetail company={company} r={open} onClose={() => setOpen(null)} /> : null}
    </section>
  );
}

function RequestDetail({
  company,
  r,
  onClose,
}: {
  company: string;
  r: PopiaRequest;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  const [mode, setMode] = useState<'extend' | 'close' | null>(null);
  async function act(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const res = await submit.run(() =>
      mode === 'extend'
        ? sendJson('POST', `compliance/popia/requests/${r.id}/extend`, {
            reason: String(f.get('reason') ?? ''),
          })
        : sendJson('POST', `compliance/popia/requests/${r.id}/close`, {
            status: String(f.get('status')),
            outcome: String(f.get('outcome') ?? ''),
          }),
    );
    if (res) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  return (
    <Dialog
      title={`${r.kind_label}: ${r.requester}`}
      subtitle={`Received ${day(r.received_on)} · answer by ${day(r.due_on)}`}
      onClose={onClose}
    >
      <dl className="grid grid-cols-[8rem_1fr] gap-y-1 text-sm">
        {r.contact ? (
          <>
            <dt className="text-text-muted">Contact</dt>
            <dd>{r.contact}</dd>
          </>
        ) : null}
        {r.details ? (
          <>
            <dt className="text-text-muted">What they asked</dt>
            <dd className="whitespace-pre-line">{r.details}</dd>
          </>
        ) : null}
        {r.extended_reason ? (
          <>
            <dt className="text-text-muted">Extended because</dt>
            <dd>{r.extended_reason}</dd>
          </>
        ) : null}
        {r.outcome ? (
          <>
            <dt className="text-text-muted">Outcome</dt>
            <dd>{r.outcome}</dd>
          </>
        ) : null}
      </dl>
      {r.job_id ? (
        <Link to={`/jobs/${r.job_id}`} className="text-sm font-semibold text-brand hover:underline">
          Open the job
        </Link>
      ) : null}
      {r.status === 'open' && mode === null ? (
        <div className="flex flex-wrap gap-2">
          <Button onClick={() => setMode('close')}>Answered</Button>
          {r.can_extend ? (
            <Button variant="secondary" onClick={() => setMode('extend')}>
              Extend by 30 days
            </Button>
          ) : null}
        </div>
      ) : null}
      {mode ? (
        <form onSubmit={act} className="flex flex-col gap-3">
          {mode === 'extend' ? (
            <>
              <p className="text-sm text-text-muted">
                You can extend once, by up to 30 days. Tell them why before the 30 days run out.
              </p>
              <Field
                label="Why you need more time"
                name="reason"
                required
                error={submit.fieldErrors.reason}
              />
            </>
          ) : (
            <>
              <label className="flex flex-col gap-1.5 text-sm font-semibold">
                Outcome
                <select name="status" className={select}>
                  <option value="done">Done: we did what they asked</option>
                  <option value="refused">Refused, with the reason given to them</option>
                </select>
              </label>
              <Field
                label="What you did"
                name="outcome"
                required
                placeholder="Emailed the records we hold"
                error={submit.fieldErrors.outcome}
              />
            </>
          )}
          <FormMessage message={submit.message} />
          <div className="flex justify-end gap-2">
            <Button type="button" variant="secondary" onClick={() => setMode(null)}>
              Back
            </Button>
            <Button type="submit" disabled={submit.busy}>
              Save
            </Button>
          </div>
        </form>
      ) : null}
    </Dialog>
  );
}

function Breaches({ company }: { company: string }) {
  const list = useBreaches(company);
  const [open, setOpen] = useState<Breach | null>(null);
  const rows = list.data ?? [];
  if (rows.length === 0) return null;
  return (
    <section className="flex flex-col gap-2">
      <h2 className="font-semibold">Security compromises</h2>
      <ul className="divide-y divide-border rounded-lg border border-border bg-surface">
        {rows.map((b) => (
          <li key={b.id}>
            <button
              type="button"
              onClick={() => setOpen(b)}
              className="flex w-full flex-wrap items-center gap-3 px-3 py-2.5 text-left text-sm hover:bg-surface-muted"
            >
              <span className="w-24 text-text-muted">{day(b.found_at.slice(0, 10))}</span>
              <span className="min-w-[14rem] flex-1">{b.what_happened}</span>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${b.done ? 'bg-emerald-50 text-emerald-800 ring-emerald-200' : 'bg-red-50 text-red-800 ring-red-300'}`}
              >
                {b.done
                  ? 'Reported'
                  : !b.regulator_at
                    ? 'Report to the Regulator'
                    : 'Tell the people affected'}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {open ? <BreachDetail company={company} b={open} onClose={() => setOpen(null)} /> : null}
    </section>
  );
}

function BreachDetail({
  company,
  b,
  onClose,
}: {
  company: string;
  b: Breach;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save(body: Record<string, unknown>) {
    const r = await submit.run(() => sendJson('PATCH', `compliance/popia/breaches/${b.id}`, body));
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  return (
    <Dialog title="Security compromise" subtitle={`Found ${foundAt(b.found_at)}`} onClose={onClose}>
      <p className="text-sm">{b.what_happened}</p>
      <p className="text-xs text-text-muted">
        {[
          b.kind_labels.join(', '),
          b.people_affected != null ? `${b.people_affected} people affected` : null,
        ]
          .filter(Boolean)
          .join(' · ')}
      </p>
      <ol className="flex flex-col gap-3 text-sm">
        <li className="flex flex-col gap-2 rounded-md border border-border p-3">
          <span className="font-semibold">1. Report it to the Information Regulator</span>
          {b.regulator_at ? (
            <span className="text-emerald-700">
              Done {day(b.regulator_at.slice(0, 10))}, reference {b.regulator_ref}
            </span>
          ) : (
            <form
              className="flex flex-wrap items-end gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                void save({
                  regulator: true,
                  regulator_ref: String(new FormData(e.currentTarget).get('ref') ?? ''),
                });
              }}
            >
              <a
                href={b.portal}
                target="_blank"
                rel="noreferrer"
                className="inline-flex min-h-10 items-center gap-1 font-semibold text-brand hover:underline"
              >
                Open the eServices portal <ExternalLink aria-hidden className="h-3.5 w-3.5" />
              </a>
              <Field
                label="The portal’s reference"
                name="ref"
                error={submit.fieldErrors.regulator_ref}
              />
              <Button type="submit">Reported</Button>
            </form>
          )}
        </li>
        <li className="flex flex-col gap-2 rounded-md border border-border p-3">
          <span className="font-semibold">2. Tell the people affected, in writing</span>
          {b.people_told_at ? (
            <span className="text-emerald-700">
              Done {day(b.people_told_at.slice(0, 10))}: {b.people_told_how}
            </span>
          ) : (
            <form
              className="flex flex-wrap items-end gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                void save({
                  people_told: true,
                  people_told_how: String(new FormData(e.currentTarget).get('how') ?? ''),
                });
              }}
            >
              <Field
                label="How they were told"
                name="how"
                placeholder="Email to each client"
                error={submit.fieldErrors.people_told_how}
              />
              <Button type="submit">Told them</Button>
            </form>
          )}
        </li>
      </ol>
      <FormMessage message={submit.message} />
    </Dialog>
  );
}

function Register({ company, onAdd }: { company: string; onAdd: () => void }) {
  const reg = usePopiaRegister(company);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function add(from: string) {
    const r = await submit.run(() =>
      sendJson('POST', 'compliance/popia/register', { company_id: company, from }),
    );
    if (r) void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
  }
  const rows = reg.data?.activities ?? [];
  return (
    <section className="flex flex-col gap-2">
      <div className="flex items-center gap-2">
        <h2 className="flex-1 font-semibold">How we use personal information</h2>
        <Button variant="secondary" className="min-h-9 px-3" onClick={onAdd}>
          <Plus aria-hidden className="h-4 w-4" /> Add
        </Button>
      </div>
      {reg.data?.suggestions.length ? (
        <div className="flex flex-wrap items-center gap-2 rounded-lg border border-dashed border-border p-3 text-sm">
          <span className="text-text-muted">Suggested from what you use:</span>
          {reg.data.suggestions.map((s) => (
            <Button
              key={s.key}
              variant="secondary"
              className="min-h-9 px-3"
              disabled={submit.busy}
              onClick={() => void add(s.key)}
              title={s.purpose}
            >
              <Plus aria-hidden className="h-3.5 w-3.5" /> {s.name}
            </Button>
          ))}
        </div>
      ) : null}
      {rows.length ? (
        <div className="overflow-x-auto rounded-lg border border-border bg-surface">
          <table className="w-full text-left text-sm">
            <thead className="bg-surface-muted text-xs text-text-muted">
              <tr>
                <th className="px-3 py-2 font-semibold">What</th>
                <th className="px-3 py-2 font-semibold">Whose</th>
                <th className="px-3 py-2 font-semibold">What information</th>
                <th className="px-3 py-2 font-semibold">Why we may</th>
                <th className="px-3 py-2 font-semibold">Kept for</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {rows.map((a) => (
                <tr key={a.id}>
                  <td className="px-3 py-2">
                    <span className="font-semibold">{a.name}</span>
                    <span className="block text-xs text-text-muted">{a.purpose}</span>
                  </td>
                  <td className="px-3 py-2">{a.people}</td>
                  <td className="px-3 py-2">
                    {a.kind_labels.join(', ')}
                    {a.special ? (
                      <span className="mt-1 block text-xs font-semibold text-amber-800">
                        Special information: only on the grounds POPIA allows
                      </span>
                    ) : null}
                  </td>
                  <td className="px-3 py-2">{a.basis_label}</td>
                  <td className="px-3 py-2">{a.kept_for ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      <FormMessage message={submit.message} />
    </section>
  );
}

function OfficerDialog({
  company,
  data,
  onClose,
}: {
  company: string;
  data: {
    officer_id: string | null;
    registered_on: string | null;
    registration_ref: string | null;
    paia_manual_on: string | null;
    paia_manual_url: string | null;
  };
  onClose: () => void;
}) {
  const people = useAssignable(company);
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const t = (k: string) => String(f.get(k) ?? '').trim() || null;
    const r = await submit.run(() =>
      sendJson('PUT', 'compliance/popia', {
        company_id: company,
        officer_id: t('officer_id'),
        registered_on: t('registered_on'),
        registration_ref: t('registration_ref'),
        paia_manual_on: t('paia_manual_on'),
        paia_manual_url: t('paia_manual_url'),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title="Information Officer"
      subtitle="Usually the head of the business, unless they give it to someone."
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          Who
          <select name="officer_id" defaultValue={data.officer_id ?? ''} className={select}>
            <option value="">Choose…</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Registered with the Regulator on"
          name="registered_on"
          type="date"
          defaultValue={data.registered_on ?? ''}
          error={e.registered_on}
        />
        <Field
          label="Registration reference"
          name="registration_ref"
          defaultValue={data.registration_ref ?? ''}
          error={e.registration_ref}
        />
        <Field
          label="PAIA manual last updated"
          name="paia_manual_on"
          type="date"
          defaultValue={data.paia_manual_on ?? ''}
          error={e.paia_manual_on}
        />
        <Field
          label="Where the PAIA manual is published"
          name="paia_manual_url"
          type="url"
          defaultValue={data.paia_manual_url ?? ''}
          placeholder="https://…"
          error={e.paia_manual_url}
        />
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
        </div>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Save
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function RequestDialog({
  company,
  today,
  onClose,
}: {
  company: string;
  today: string;
  onClose: () => void;
}) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const t = (k: string) => String(f.get(k) ?? '').trim() || null;
    const r = await submit.run(() =>
      sendJson('POST', 'compliance/popia/requests', {
        company_id: company,
        kind: t('kind'),
        requester: t('requester'),
        contact: t('contact'),
        details: t('details'),
        received_on: t('received_on'),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title="Log a request"
      subtitle="The Information Officer gets a job to answer within 30 days."
      onClose={onClose}
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          They want to
          <select name="kind" className={select}>
            {Object.entries(REQUEST_KINDS).map(([k, l]) => (
              <option key={k} value={k}>
                {l}
              </option>
            ))}
          </select>
        </label>
        <Field label="Who" name="requester" required error={e.requester} />
        <Field label="How to reach them" name="contact" error={e.contact} />
        <Field
          label="Received on"
          name="received_on"
          type="date"
          defaultValue={today}
          max={today}
          error={e.received_on}
        />
        <div className="sm:col-span-2">
          <Field label="What they asked (optional)" name="details" error={e.details} />
        </div>
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
        </div>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Log it
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function BreachDialog({ company, onClose }: { company: string; onClose: () => void }) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const t = (k: string) => String(f.get(k) ?? '').trim() || null;
    const r = await submit.run(() =>
      sendJson('POST', 'compliance/popia/breaches', {
        company_id: company,
        what_happened: t('what_happened'),
        kinds: f.getAll('kinds').map(String),
        people_affected: t('people_affected') ? Number(t('people_affected')) : null,
        contained: t('contained'),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  return (
    <Dialog
      title="Report a security compromise"
      subtitle="Personal information was seen or taken by someone who shouldn’t have it. Every one must be reported, whatever the risk."
      onClose={onClose}
    >
      <form onSubmit={save} className="flex flex-col gap-3" noValidate>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          What happened
          <textarea
            name="what_happened"
            rows={3}
            className="rounded-md border border-border bg-surface px-3 py-2 text-sm"
          />
          {submit.fieldErrors.what_happened ? (
            <span role="alert" className="text-xs text-danger">
              {submit.fieldErrors.what_happened}
            </span>
          ) : null}
        </label>
        <fieldset className="flex flex-wrap gap-x-4 gap-y-2 text-sm">
          <legend className="mb-1 font-semibold">What information</legend>
          {Object.entries(PERSONAL_KINDS).map(([k, l]) => (
            <label key={k} className="flex items-center gap-1.5">
              <input type="checkbox" name="kinds" value={k} className="h-4 w-4 accent-brand" /> {l}
            </label>
          ))}
        </fieldset>
        <Field
          label="About how many people (optional)"
          name="people_affected"
          inputMode="numeric"
        />
        <Field
          label="What you’ve done to stop it (optional)"
          name="contained"
          placeholder="Changed passwords, wiped the laptop remotely"
        />
        <FormMessage message={submit.message} />
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Record it
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function ActivityDialog({ company, onClose }: { company: string; onClose: () => void }) {
  const submit = useSubmit();
  const queryClient = useQueryClient();
  async function save(ev: FormEvent<HTMLFormElement>) {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const t = (k: string) => String(f.get(k) ?? '').trim() || null;
    const r = await submit.run(() =>
      sendJson('POST', 'compliance/popia/register', {
        company_id: company,
        name: t('name'),
        purpose: t('purpose'),
        people: t('people'),
        kinds: f.getAll('kinds').map(String),
        basis: t('basis'),
        shared_with: t('shared_with'),
        outside_sa: t('outside_sa'),
        kept_for: t('kept_for'),
        safeguards: t('safeguards'),
      }),
    );
    if (r) {
      void queryClient.invalidateQueries({ queryKey: ['compliance', company, 'popia'] });
      onClose();
    }
  }
  const e = submit.fieldErrors;
  return (
    <Dialog
      title="Add to the register"
      subtitle="One way you use personal information."
      onClose={onClose}
      wide
    >
      <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" noValidate>
        <Field label="What" name="name" placeholder="Newsletter" error={e.name} />
        <Field
          label="Whose information"
          name="people"
          placeholder="People who subscribe"
          error={e.people}
        />
        <div className="sm:col-span-2">
          <Field
            label="What it’s for"
            name="purpose"
            placeholder="Sending monthly news and offers"
            error={e.purpose}
          />
        </div>
        <fieldset className="flex flex-wrap gap-x-4 gap-y-2 text-sm sm:col-span-2">
          <legend className="mb-1 font-semibold">What information</legend>
          {Object.entries(PERSONAL_KINDS).map(([k, l]) => (
            <label key={k} className="flex items-center gap-1.5">
              <input type="checkbox" name="kinds" value={k} className="h-4 w-4 accent-brand" /> {l}
            </label>
          ))}
        </fieldset>
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Why you may use it
          <select name="basis" className={select} aria-invalid={e.basis ? true : undefined}>
            <option value="">Choose…</option>
            {Object.entries(BASES).map(([k, l]) => (
              <option key={k} value={k}>
                {l}
              </option>
            ))}
          </select>
          {e.basis ? (
            <span role="alert" className="text-xs text-danger">
              {e.basis}
            </span>
          ) : null}
        </label>
        <Field label="Kept for" name="kept_for" placeholder="Until they unsubscribe" />
        <Field label="Shared with (optional)" name="shared_with" placeholder="Our email provider" />
        <Field
          label="Leaves South Africa? Where (optional)"
          name="outside_sa"
          placeholder="EU (email provider)"
        />
        <div className="sm:col-span-2">
          <Field label="How it’s kept safe (optional)" name="safeguards" />
        </div>
        <div className="sm:col-span-2">
          <FormMessage message={submit.message} />
        </div>
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button type="button" variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submit.busy}>
            Add
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

function foundAt(iso: string): string {
  const d = new Date(iso);
  const date = d.toLocaleDateString('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Africa/Johannesburg',
  });
  const time = d.toLocaleTimeString('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Africa/Johannesburg',
  });
  return `${date}, ${time}`;
}
