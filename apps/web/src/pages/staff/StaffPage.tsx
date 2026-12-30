import { memberCompanies } from '../../lib/permissions';
import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { Link } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, CheckCircle2, IdCard, MessageCircle, UserPlus, X } from 'lucide-react';
import { Avatar, Button, EmptyState, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { sendJson } from '../../lib/quotes';
import {
  dayText,
  statusText,
  typeWords,
  useStaff,
  type Checklist,
  type StaffFilter,
  type StaffRecord,
} from '../../lib/staff';
import { FormMessage } from '../auth/AuthLayout';

const tabs: { key: StaffFilter; label: string }[] = [
  { key: 'current', label: 'Working here' },
  { key: 'joining', label: 'Joining' },
  { key: 'leaving', label: 'Leaving' },
  { key: 'left', label: 'Left' },
];

/** Staff (Sprint 25D): who works where, who's joining and how their onboarding is going. */
export function StaffPage() {
  const me = useMe();
  const [companyId, setCompanyId] = useState<string>();
  const [filter, setFilter] = useState<StaffFilter>('current');
  const [q, setQ] = useState('');
  const [adding, setAdding] = useState(false);
  const list = useStaff(companyId, filter, q.trim());
  const data = list.data;
  const companies = memberCompanies(me.data).filter((c) => data?.manage_companies.includes(c.id));
  const company = companyId ?? companies[0]?.id ?? data?.manage_companies[0];

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <IdCard aria-hidden className="h-6 w-6 text-brand" /> Staff
          </h1>
          <p className="text-sm text-text-muted">
            {data?.can_manage
              ? 'Everyone who works here, who’s joining, and how their first weeks are going.'
              : 'You, and the people you manage.'}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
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
          {data?.can_manage ? (
            <Button type="button" onClick={() => setAdding((a) => !a)}>
              <UserPlus aria-hidden className="h-4 w-4" /> Add a new starter
            </Button>
          ) : null}
        </div>
      </header>
      {company ? <ModuleKpis module="staff" companyId={company} /> : null}

      {adding && data && company ? (
        <AddStarter
          companyId={company}
          checklists={data.checklists}
          managers={data.managers}
          onClose={() => setAdding(false)}
        />
      ) : null}

      <div className="flex flex-wrap items-center gap-2">
        <div
          role="tablist"
          aria-label="Show"
          className="flex flex-wrap gap-1 rounded-lg bg-background p-1"
        >
          {tabs.map((t) => (
            <button
              key={t.key}
              role="tab"
              type="button"
              aria-selected={filter === t.key}
              onClick={() => setFilter(t.key)}
              className={`min-h-9 rounded-md px-3 text-sm font-semibold ${filter === t.key ? 'bg-surface shadow-sm' : 'text-text-muted'}`}
            >
              {t.label}
              {t.key === 'joining' && data?.counts.joining ? (
                <span className="ml-1.5 rounded-full bg-sky-100 px-1.5 text-xs text-sky-900">
                  {data.counts.joining}
                </span>
              ) : null}
              {t.key === 'leaving' && data?.counts.leaving ? (
                <span className="ml-1.5 rounded-full bg-amber-100 px-1.5 text-xs text-amber-900">
                  {data.counts.leaving}
                </span>
              ) : null}
            </button>
          ))}
        </div>
        <input
          type="search"
          aria-label="Search staff"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Name, role or team…"
          className="min-h-10 flex-1 rounded-md border border-border bg-surface px-3 text-sm sm:max-w-xs"
        />
      </div>

      {!list.isLoading && (data?.records.length ?? 0) === 0 ? (
        <EmptyState
          title={
            q
              ? 'Nobody matches that'
              : filter === 'joining'
                ? 'Nobody is joining yet'
                : filter === 'current'
                  ? 'No staff records yet'
                  : 'Nobody here'
          }
          message={
            data?.can_manage
              ? 'Add a new starter with their role, manager and start date. Their onboarding checklist starts by itself.'
              : 'Staff records are kept by HR or the owner.'
          }
          icon={IdCard}
        />
      ) : (
        <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          {(data?.records ?? []).map((r) => (
            <StaffCard key={r.id} r={r} />
          ))}
        </ul>
      )}
    </div>
  );
}

function StaffCard({ r }: { r: StaffRecord }) {
  const s = statusText(r);
  const list = r.status === 'leaving' ? r.leaving : r.onboarding;
  const showList =
    list && (r.status === 'starting' || r.status === 'onboarding' || r.status === 'leaving');
  return (
    <li>
      <Link
        to={`/staff/${r.id}`}
        className="flex h-full flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm hover:border-brand"
      >
        <div className="flex items-start gap-3">
          <Avatar name={r.full_name} />
          <div className="min-w-0 flex-1">
            <p className="truncate font-semibold">{r.full_name}</p>
            <p className="truncate text-sm text-text-muted">
              {r.job_title}
              {r.department ? ` · ${r.department}` : ''}
            </p>
          </div>
          {!r.joined && r.status !== 'left' ? (
            <span className="shrink-0 rounded-full border border-border px-2 py-0.5 text-xs text-text-muted">
              {r.invited ? 'Invited' : 'Not invited'}
            </span>
          ) : null}
        </div>
        <span className={`self-start rounded-full px-2.5 py-1 text-xs font-semibold ${s.tone}`}>
          {s.label}
        </span>
        {showList && list ? <Progress p={list} /> : null}
        {r.manager?.name ? (
          <p className="mt-auto text-xs text-text-muted">Manager: {r.manager.name}</p>
        ) : null}
      </Link>
    </li>
  );
}

export function Progress({ p }: { p: NonNullable<StaffRecord['onboarding']> }) {
  const pct = p.total ? Math.round((p.done / p.total) * 100) : 0;
  return (
    <div className="flex flex-col gap-1">
      <div
        className="h-2 overflow-hidden rounded-full bg-background"
        role="progressbar"
        aria-valuemin={0}
        aria-valuemax={p.total}
        aria-valuenow={p.done}
        aria-label={`${p.done} of ${p.total} tasks done`}
      >
        <div className="h-full rounded-full bg-brand" style={{ width: `${pct}%` }} />
      </div>
      <p className="flex items-center gap-2 text-xs text-text-muted">
        {p.done} of {p.total} tasks done
        {p.overdue ? (
          <span className="inline-flex items-center gap-1 font-semibold text-danger">
            <AlertTriangle aria-hidden className="h-3.5 w-3.5" /> {p.overdue} late
          </span>
        ) : null}
      </p>
    </div>
  );
}

interface Added {
  record: StaffRecord;
  invite: { link: string; whatsapp_url: string | null } | null;
}

/** "Add a new starter": the few details that run their first weeks, a checklist, and an invite. */
function AddStarter({
  companyId,
  checklists,
  managers,
  onClose,
}: {
  companyId: string;
  checklists: Checklist[];
  managers: { id: string; name: string }[];
  onClose: () => void;
}) {
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [done, setDone] = useState<Added | null>(null);
  const [contact, setContact] = useState({ email: '', phone: '' });
  const [invite, setInvite] = useState(true);
  const [existing, setExisting] = useState('');
  const select = 'min-h-11 rounded-md border border-border bg-surface px-3 text-sm';
  const err = act.fieldErrors;

  async function submit(form: FormData) {
    const v = (k: string) => {
      const x = form.get(k);
      return typeof x === 'string' && x.trim() !== '' ? x.trim() : null;
    };
    const canInvite = Boolean(contact.email.trim() || contact.phone.trim());
    const r = await act.run(() =>
      sendJson<{ data: Added }>('POST', 'staff', {
        company_id: companyId,
        user_id: existing || null,
        full_name: v('full_name') ?? managers.find((m) => m.id === existing)?.name ?? null,
        job_title: v('job_title'),
        department: v('department'),
        manager_id: v('manager_id'),
        employment_type: v('employment_type'),
        start_date: v('start_date'),
        work_email: contact.email.trim() || null,
        work_phone: contact.phone.trim() || null,
        first_day_note: v('first_day_note'),
        checklist_id: v('checklist_id'),
        invite: !existing && invite && canInvite,
      }),
    );
    if (r) {
      setDone(r.data);
      void queryClient.invalidateQueries({ queryKey: ['staff'] });
    }
  }

  if (done) {
    const r = done.record;
    return (
      <section
        role="status"
        className="flex flex-col gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950"
      >
        <p className="flex items-center gap-2 text-lg font-semibold">
          <CheckCircle2 aria-hidden className="h-5 w-5" /> {r.full_name} is added
        </p>
        <ul className="list-disc space-y-1 pl-6 text-sm">
          <li>Starts {dayText(r.start_date)}.</li>
          {r.onboarding ? (
            <li>
              Onboarding checklist {r.onboarding.reference}: {r.onboarding.total} tasks
              {r.manager?.name ? ` for ${r.manager.name}` : ''}, due from the start date.
            </li>
          ) : (
            <li>No onboarding checklist. You can add tasks on their record later.</li>
          )}
          {done.invite ? (
            <li>
              {r.work_email
                ? `Invite emailed to ${r.work_email}.`
                : 'Invite ready to send on WhatsApp.'}
            </li>
          ) : null}
        </ul>
        <div className="flex flex-wrap gap-2">
          {done.invite?.whatsapp_url ? (
            <a
              href={done.invite.whatsapp_url}
              target="_blank"
              rel="noreferrer"
              className="inline-flex min-h-11 items-center gap-2 rounded-md bg-[#1f7a4d] px-4 text-sm font-semibold text-white"
            >
              <MessageCircle aria-hidden className="h-4 w-4" /> Send the invite on WhatsApp
            </a>
          ) : null}
          <Link
            to={`/staff/${r.id}`}
            className="inline-flex min-h-11 items-center rounded-md border border-emerald-300 bg-white px-4 text-sm font-semibold"
          >
            Open their record
          </Link>
          <Button type="button" variant="ghost" onClick={() => setDone(null)}>
            Add another
          </Button>
          <Button type="button" variant="ghost" onClick={onClose}>
            Done
          </Button>
        </div>
      </section>
    );
  }

  return (
    <form
      aria-label="Add a new starter"
      className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-4 shadow-sm"
      onSubmit={(e) => {
        e.preventDefault();
        void submit(new FormData(e.currentTarget));
      }}
    >
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-semibold">Add a new starter</h2>
        <button
          type="button"
          aria-label="Close"
          onClick={onClose}
          className="rounded-md p-2 text-text-muted"
        >
          <X aria-hidden className="h-4 w-4" />
        </button>
      </div>
      <label className="flex flex-col gap-1 text-sm font-semibold">
        Already uses the hub?
        <select
          name="user_id"
          value={existing}
          onChange={(e) => setExisting(e.target.value)}
          className={select}
        >
          <option value="">No, this is a new starter</option>
          {managers.map((m) => (
            <option key={m.id} value={m.id}>
              {m.name}
            </option>
          ))}
        </select>
        <span className="text-xs font-normal text-text-muted">
          For people who joined before their staff record was made: their leave, payroll and
          payslips link to their account.
        </span>
        {err.user_id ? (
          <span role="alert" className="text-xs text-danger">
            {err.user_id}
          </span>
        ) : null}
      </label>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {existing ? null : (
          <Field
            label="Full name"
            name="full_name"
            required
            error={err.full_name}
            autoComplete="off"
          />
        )}
        <Field
          label="Job title"
          name="job_title"
          required
          error={err.job_title}
          placeholder="e.g. Field technician"
        />
        <Field
          label="Team (optional)"
          name="department"
          error={err.department}
          placeholder="e.g. Support"
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Manager
          <select name="manager_id" className={select} defaultValue="">
            <option value="">Choose later</option>
            {managers.map((m) => (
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
        <Field label="Start date" name="start_date" type="date" required error={err.start_date} />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Works as
          <select name="employment_type" className={select} defaultValue="permanent">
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
          value={contact.email}
          onChange={(e) => setContact({ ...contact, email: e.target.value })}
          error={err.work_email}
        />
        <Field
          label="Cell number"
          name="work_phone"
          type="tel"
          value={contact.phone}
          onChange={(e) => setContact({ ...contact, phone: e.target.value })}
          error={err.work_phone}
          placeholder="082 555 0101"
        />
        <label className="flex flex-col gap-1.5 text-sm font-semibold">
          Onboarding checklist
          <select name="checklist_id" className={select} defaultValue={checklists[0]?.id ?? ''}>
            <option value="">None</option>
            {checklists.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name} ({c.tasks} tasks)
              </option>
            ))}
          </select>
          <span className="text-xs font-normal text-text-muted">
            {checklists.length
              ? 'Tasks fall due from the start date and go to the manager. '
              : 'No checklists yet. '}
            <Link to="/settings/recurring" className="underline">
              {checklists.length ? 'Change checklists' : 'Make one'}
            </Link>
          </span>
          {err.checklist_id ? (
            <span role="alert" className="text-xs text-danger">
              {err.checklist_id}
            </span>
          ) : null}
        </label>
        <label className="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2 lg:col-span-3">
          First day: where and when to arrive (optional)
          <textarea
            name="first_day_note"
            rows={2}
            maxLength={500}
            placeholder="e.g. Reception at 08:00, ask for Sipho. Bring your ID and bank details for payroll."
            className="rounded-md border border-border bg-surface px-3 py-2 text-sm font-normal"
          />
        </label>
      </div>
      <label className="flex items-start gap-2 text-sm">
        <input
          type="checkbox"
          checked={invite}
          onChange={(e) => setInvite(e.target.checked)}
          className="mt-0.5 h-5 w-5"
        />
        <span>
          Invite them to the app now, so they see their first day and tasks before they start.
          {!contact.email.trim() && !contact.phone.trim() ? (
            <span className="block text-xs text-text-muted">
              Add a work email or cell number to invite them.
            </span>
          ) : null}
        </span>
      </label>
      <FormMessage message={act.message} />
      <div className="flex gap-2">
        <Button type="submit" loading={act.busy}>
          <UserPlus aria-hidden className="h-4 w-4" /> Add them
        </Button>
        <Button type="button" variant="ghost" onClick={onClose}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
