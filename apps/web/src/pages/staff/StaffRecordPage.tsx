import { useState } from 'react';
import { SummaryStrip } from '../../components/SummaryStrip';
import { Link, useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ClipboardList, Mail, MessageCircle, Phone, UserMinus } from 'lucide-react';
import { Avatar, Button, Field } from '../../components/ui';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import { dayText, statusText, typeWords, useStaffRecord, type StaffRecord } from '../../lib/staff';
import { FormMessage } from '../auth/AuthLayout';
import { Progress } from './StaffPage';

/** One person's staff record: details, onboarding and leaving checklists, invite (Sprint 25D). */
export function StaffRecordPage() {
  const { recordId } = useParams();
  const record = useStaffRecord(recordId);
  if (record.isLoading) return <p className="text-sm text-text-muted">Loading…</p>;
  if (!record.data)
    return <p className="text-sm text-text-muted">This staff record isn’t available.</p>;
  return <RecordView key={record.data.id} r={record.data} />;
}

function RecordView({ r }: { r: StaffRecord }) {
  const s = statusText(r);
  return (
    <div className="flex flex-col gap-4">
      <Link to="/staff" className="inline-flex items-center gap-1 text-sm text-text-muted">
        <ArrowLeft aria-hidden className="h-4 w-4" /> Staff
      </Link>
      <header className="flex flex-wrap items-center gap-3">
        <Avatar name={r.full_name} />
        <div className="min-w-0 flex-1">
          <h1 className="text-2xl font-bold">{r.full_name}</h1>
          <p className="text-sm text-text-muted">
            {r.job_title}
            {r.department ? ` · ${r.department}` : ''}
            {r.company ? ` · ${r.company}` : ''}
          </p>
        </div>
        <span className={`rounded-full px-3 py-1 text-sm font-semibold ${s.tone}`}>{s.label}</span>
      </header>
      <SummaryStrip subject="staff" id={r.id} />
      <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div className="flex flex-col gap-4">
          <Checklists r={r} />
          {r.can_manage ? <EditDetails r={r} /> : <Details r={r} />}
        </div>
        <aside className="flex flex-col gap-4">
          <Contact r={r} />
          {r.can_manage && r.status !== 'left' && !r.end_date ? <StartLeaving r={r} /> : null}
        </aside>
      </div>
    </div>
  );
}

function Checklists({ r }: { r: StaffRecord }) {
  const lists = [
    { title: 'Onboarding', p: r.onboarding, from: `from ${dayText(r.start_date)}` },
    { title: 'Leaving', p: r.leaving, from: r.end_date ? `to ${dayText(r.end_date)}` : '' },
  ].filter((l) => l.p);
  return (
    <section
      aria-label="Checklists"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <h2 className="flex items-center gap-2 font-semibold">
        <ClipboardList aria-hidden className="h-5 w-5 text-brand" /> Checklists
      </h2>
      {lists.length === 0 ? (
        <p className="text-sm text-text-muted">
          No checklist for {r.full_name.split(' ')[0]}. New starters get one when they’re added with
          a checklist.
        </p>
      ) : (
        lists.map((l) => (
          <div key={l.title} className="flex flex-col gap-2 rounded-lg bg-background p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="font-semibold">
                {l.title} <span className="text-sm font-normal text-text-muted">{l.from}</span>
              </p>
              <Link
                to={`/jobs/${l.p!.job_id}`}
                className="text-sm font-semibold text-brand underline"
              >
                Open the tasks ({l.p!.reference})
              </Link>
            </div>
            <Progress p={l.p!} />
            {!l.p!.open ? <p className="text-xs text-success">All done.</p> : null}
          </div>
        ))
      )}
      {r.first_day_note ? (
        <p className="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-950">
          <span className="font-semibold">First day:</span> {r.first_day_note}
        </p>
      ) : null}
    </section>
  );
}

function Details({ r }: { r: StaffRecord }) {
  const rows: [string, string][] = [
    ['Manager', r.manager?.name ?? 'Not set'],
    ['Works as', typeWords[r.employment_type]],
    ['Started', dayText(r.start_date)],
  ];
  if (r.end_date) rows.push(['Last day', dayText(r.end_date)]);
  return (
    <section
      aria-label="Details"
      className="rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <dl className="grid grid-cols-[8rem_1fr] gap-y-2 text-sm">
        {rows.map(([k, v]) => (
          <div key={k} className="contents">
            <dt className="text-text-muted">{k}</dt>
            <dd>{v}</dd>
          </div>
        ))}
      </dl>
    </section>
  );
}

function EditDetails({ r }: { r: StaffRecord }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [saved, setSaved] = useState(false);
  const select = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';
  async function save(form: FormData) {
    const v = (k: string) => {
      const x = form.get(k);
      return typeof x === 'string' && x.trim() !== '' ? x.trim() : null;
    };
    const res = await act.run(() =>
      sendJson<{ data: StaffRecord }>('PUT', `staff/${r.id}`, {
        full_name: v('full_name'),
        job_title: v('job_title'),
        department: v('department'),
        manager_id: v('manager_id'),
        employment_type: v('employment_type'),
        start_date: v('start_date'),
        work_email: v('work_email'),
        work_phone: v('work_phone'),
        first_day_note: v('first_day_note'),
      }),
    );
    if (res) {
      queryClient.setQueryData(['staff-record', r.id], res.data);
      void queryClient.invalidateQueries({ queryKey: ['staff'] });
      setSaved(true);
    }
  }
  const err = act.fieldErrors;
  return (
    <form
      aria-label="Details"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
      onChange={() => setSaved(false)}
      onSubmit={(e) => {
        e.preventDefault();
        void save(new FormData(e.currentTarget));
      }}
    >
      <h2 className="font-semibold">Details</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="Full name"
          name="full_name"
          defaultValue={r.full_name}
          required
          error={err.full_name}
        />
        <Field
          label="Job title"
          name="job_title"
          defaultValue={r.job_title}
          required
          error={err.job_title}
        />
        <Field
          label="Team"
          name="department"
          defaultValue={r.department ?? ''}
          error={err.department}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Manager
          <select name="manager_id" className={select} defaultValue={r.manager?.id ?? ''}>
            <option value="">Not set</option>
            {(r.managers ?? []).map((m) => (
              <option key={m.id} value={m.id}>
                {m.name}
              </option>
            ))}
          </select>
          {err.manager_id ? (
            <span role="alert" className="text-xs text-danger">
              {err.manager_id}
            </span>
          ) : null}
        </label>
        <Field
          label="Start date"
          name="start_date"
          type="date"
          defaultValue={r.start_date}
          required
          error={err.start_date}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Works as
          <select name="employment_type" className={select} defaultValue={r.employment_type}>
            {Object.entries(typeWords).map(([k, w]) => (
              <option key={k} value={k}>
                {w}
              </option>
            ))}
          </select>
        </label>
        <Field
          label="Work email"
          name="work_email"
          type="email"
          defaultValue={r.work_email ?? ''}
          error={err.work_email}
        />
        <Field
          label="Cell number"
          name="work_phone"
          type="tel"
          defaultValue={r.work_phone ?? ''}
          error={err.work_phone}
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
          First day: where and when to arrive
          <textarea
            name="first_day_note"
            rows={2}
            maxLength={500}
            defaultValue={r.first_day_note ?? ''}
            className="rounded-md border border-border bg-surface px-3 py-2 text-sm font-normal"
          />
        </label>
      </div>
      <FormMessage message={act.message} />
      <div className="flex items-center gap-3">
        <Button type="submit" variant="secondary" loading={act.busy}>
          Save changes
        </Button>
        {saved ? (
          <span role="status" className="text-sm text-success">
            Saved.
          </span>
        ) : null}
      </div>
    </form>
  );
}

function Contact({ r }: { r: StaffRecord }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [sent, setSent] = useState<{ whatsapp_url: string | null } | null>(null);
  async function invite() {
    const res = await act.run(() =>
      sendJson<{
        data: { record: StaffRecord; invite: { link: string; whatsapp_url: string | null } };
      }>('POST', `staff/${r.id}/invite`),
    );
    if (res) {
      queryClient.setQueryData(['staff-record', r.id], {
        ...r,
        ...res.data.record,
        managers: r.managers,
        checklists: r.checklists,
      });
      setSent(res.data.invite);
    }
  }
  return (
    <section
      aria-label="Contact"
      className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 text-sm shadow-sm"
    >
      {r.work_email ? (
        <a href={`mailto:${r.work_email}`} className="flex items-center gap-2 underline">
          <Mail aria-hidden className="h-4 w-4 text-text-muted" /> {r.work_email}
        </a>
      ) : null}
      {r.work_phone ? (
        <a href={`tel:${r.work_phone}`} className="flex items-center gap-2 underline">
          <Phone aria-hidden className="h-4 w-4 text-text-muted" /> {r.work_phone}
        </a>
      ) : null}
      <p className="text-text-muted">
        {r.joined
          ? 'Has joined the app.'
          : r.invited
            ? 'Invited, not joined yet.'
            : 'Not invited to the app yet.'}
      </p>
      {r.can_manage && !r.joined && r.status !== 'left' ? (
        <Button type="button" variant="secondary" onClick={() => void invite()} loading={act.busy}>
          {r.invited ? 'Send the invite again' : 'Invite them to the app'}
        </Button>
      ) : null}
      {sent ? (
        <p role="status" className="text-success">
          {r.work_email ? 'Invite emailed.' : 'Invite ready.'}
        </p>
      ) : null}
      {sent?.whatsapp_url ? (
        <a
          href={sent.whatsapp_url}
          target="_blank"
          rel="noreferrer"
          className="inline-flex min-h-11 items-center gap-2 rounded-md bg-[#1f7a4d] px-4 font-semibold text-white"
        >
          <MessageCircle aria-hidden className="h-4 w-4" /> Send it on WhatsApp
        </a>
      ) : null}
      <FormMessage message={act.message} />
    </section>
  );
}

function StartLeaving({ r }: { r: StaffRecord }) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [open, setOpen] = useState(false);
  async function submit(form: FormData) {
    const end = form.get('end_date');
    const list = form.get('checklist_id');
    const res = await act.run(() =>
      sendJson<{ data: StaffRecord }>('POST', `staff/${r.id}/leaving`, {
        end_date: typeof end === 'string' ? end : '',
        checklist_id: typeof list === 'string' && list !== '' ? list : null,
      }),
    );
    if (res) {
      queryClient.setQueryData(['staff-record', r.id], res.data);
      void queryClient.invalidateQueries({ queryKey: ['staff'] });
    }
  }
  if (!open)
    return (
      <Button type="button" variant="ghost" onClick={() => setOpen(true)}>
        <UserMinus aria-hidden className="h-4 w-4" /> {r.full_name.split(' ')[0]} is leaving
      </Button>
    );
  return (
    <form
      aria-label="Leaving"
      className="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm"
      onSubmit={(e) => {
        e.preventDefault();
        void submit(new FormData(e.currentTarget));
      }}
    >
      <p className="font-semibold">Set their last day</p>
      <Field
        label="Last day"
        name="end_date"
        type="date"
        required
        error={act.fieldErrors.end_date}
      />
      <label className="flex flex-col gap-1.5 font-semibold">
        Leaving checklist
        <select
          name="checklist_id"
          defaultValue=""
          className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
        >
          <option value="">None</option>
          {(r.checklists ?? []).map((c) => (
            <option key={c.id} value={c.id}>
              {c.name} ({c.tasks} tasks)
            </option>
          ))}
        </select>
        <span className="text-xs font-normal text-text-muted">
          e.g. laptop back, access removed. Tasks fall due from the last day.
        </span>
      </label>
      <FormMessage message={act.message} />
      <div className="flex gap-2">
        <Button type="submit" loading={act.busy}>
          Save the last day
        </Button>
        <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
