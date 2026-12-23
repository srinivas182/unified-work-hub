import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import {
  ClipboardCheck,
  FileText,
  HardHat,
  MessageCircle,
  Plus,
  ShieldCheck,
  Wrench,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { PhotoPicker } from '../../components/Photos';
import { rand } from '../../lib/costing';
import { useSubmit } from '../../lib/forms';
import { useAssignable } from '../../lib/jobs';
import { dayLabel } from '../../lib/leave';
import { sendForm, sendJson } from '../../lib/quotes';
import {
  useSite,
  variationStatus,
  weathers,
  whatsAppLink,
  type Checklist,
  type Inspection,
  type SiteLog,
  type Snag,
  type Variation,
} from '../../lib/site';
import { FormMessage } from '../auth/AuthLayout';

type Tab = 'variations' | 'log' | 'snags' | 'safety';

/**
 * The construction site on a job (Sprint 27B): variations the client approves
 * from WhatsApp, the daily log, snags with photos, and safety inspections.
 */
export function JobSite({ job }: { job: { id: string; company_id: string } }) {
  const [tab, setTab] = useState<Tab>('variations');
  const tabs: { key: Tab; label: string; icon: typeof HardHat }[] = [
    { key: 'variations', label: 'Variations', icon: FileText },
    { key: 'log', label: 'Site log', icon: ClipboardCheck },
    { key: 'snags', label: 'Snags', icon: Wrench },
    { key: 'safety', label: 'Safety', icon: ShieldCheck },
  ];
  return (
    <section
      aria-label="Site"
      className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
    >
      <div className="flex flex-wrap items-center gap-2">
        <HardHat aria-hidden className="h-5 w-5 text-brand" />
        <h2 className="flex-1 font-semibold">Site</h2>
        <div
          role="tablist"
          aria-label="Site"
          className="flex flex-wrap gap-1 rounded-lg bg-background p-1"
        >
          {tabs.map((t) => (
            <button
              key={t.key}
              role="tab"
              type="button"
              aria-selected={tab === t.key}
              onClick={() => setTab(t.key)}
              className={`inline-flex min-h-9 items-center gap-1.5 rounded-md px-3 text-sm font-semibold ${tab === t.key ? 'bg-surface shadow-sm' : 'text-text-muted'}`}
            >
              <t.icon aria-hidden className="h-4 w-4" /> {t.label}
            </button>
          ))}
        </div>
      </div>
      {tab === 'variations' ? <Variations job={job.id} /> : null}
      {tab === 'log' ? <Logs job={job.id} /> : null}
      {tab === 'snags' ? <Snags job={job} /> : null}
      {tab === 'safety' ? <Safety job={job.id} /> : null}
    </section>
  );
}

const input = 'min-h-10 rounded-md border border-border bg-background px-2 text-sm';

function Variations({ job }: { job: string }) {
  const data = useSite<{
    can_manage: boolean;
    can_invoice: boolean;
    approved_minor: number;
    unbilled: number;
    variations: Variation[];
  }>(job, 'variations').data;
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const act = useSubmit();
  const [adding, setAdding] = useState(false);
  const [sent, setSent] = useState<{ id: string; url: string; message: string } | null>(null);
  const refresh = () =>
    void queryClient.invalidateQueries({ queryKey: ['site', job, 'variations'] });
  async function send(v: Variation) {
    const r = await act.run(() =>
      sendJson<{ data: { url: string; message: string } }>('POST', `variations/${v.id}/send`),
    );
    if (r) {
      setSent({ id: v.id, ...r.data });
      refresh();
    }
  }
  async function invoice() {
    const r = await act.run(() =>
      sendJson<{ data: { invoice_id: string } }>('POST', `jobs/${job}/variations/invoice`),
    );
    if (r) navigate(`/invoices/${r.data.invoice_id}`);
  }
  if (!data) return null;
  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span className="flex-1">
          {data.approved_minor ? (
            <>
              <strong>{rand(data.approved_minor)}</strong> approved
              {data.unbilled ? (
                <span className="font-semibold text-amber-800">
                  {' '}
                  · {data.unbilled} not invoiced yet
                </span>
              ) : (
                ' · all invoiced'
              )}
            </>
          ) : (
            <span className="text-text-muted">No approved variations yet.</span>
          )}
        </span>
        {data.unbilled && data.can_invoice ? (
          <Button type="button" onClick={() => void invoice()} loading={act.busy}>
            <FileText aria-hidden className="h-4 w-4" /> Put on an invoice
          </Button>
        ) : null}
        {data.can_manage ? (
          <Button type="button" variant="ghost" onClick={() => setAdding(!adding)}>
            <Plus aria-hidden className="h-4 w-4" /> New variation
          </Button>
        ) : null}
      </div>
      {adding ? (
        <NewVariation
          job={job}
          onDone={() => {
            setAdding(false);
            refresh();
          }}
        />
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {data.variations.map((v) => (
          <li key={v.id} className="flex flex-col gap-2 py-3 text-sm">
            <div className="flex flex-wrap items-start gap-3">
              {v.photos[0] ? (
                <img
                  src={v.photos[0]}
                  alt=""
                  className="h-14 w-14 shrink-0 rounded-md object-cover"
                />
              ) : null}
              <span className="min-w-0 flex-1">
                <span className="block font-semibold">
                  V{v.number}: {v.title}
                </span>
                <span className="block text-xs text-text-muted">
                  {rand(v.amount_minor)} excl. VAT
                  {v.extra_days ? ` · ${v.extra_days} more days` : ''}
                  {v.decided_by
                    ? ` · ${v.status === 'approved' ? 'approved' : 'declined'} by ${v.decided_by}`
                    : ''}
                  {v.note ? ` · “${v.note}”` : ''}
                  {v.invoiced ? ' · invoiced' : ''}
                </span>
              </span>
              <span
                className={`rounded-full px-2 py-0.5 text-xs font-semibold ${variationStatus[v.status].tone}`}
              >
                {variationStatus[v.status].label}
              </span>
              {data.can_manage && (v.status === 'draft' || v.status === 'sent') ? (
                <Button
                  type="button"
                  variant={v.status === 'draft' ? 'primary' : 'ghost'}
                  onClick={() => void send(v)}
                  loading={act.busy}
                >
                  <MessageCircle aria-hidden className="h-4 w-4" />{' '}
                  {v.status === 'draft' ? 'Send to the client' : 'Send again'}
                </Button>
              ) : null}
            </div>
            {sent?.id === v.id ? (
              <div
                role="status"
                className="flex flex-wrap items-center gap-3 rounded-lg bg-emerald-50 p-2 text-emerald-950"
              >
                Ready to send.
                <a
                  href={whatsAppLink(sent.message)}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 font-semibold underline"
                >
                  <MessageCircle aria-hidden className="h-4 w-4" /> Open WhatsApp with the message
                </a>
                <button
                  type="button"
                  onClick={() => void navigator.clipboard?.writeText(sent.url)}
                  className="font-semibold underline"
                >
                  Copy the link
                </button>
              </div>
            ) : null}
          </li>
        ))}
      </ul>
      <FormMessage message={act.message} />
    </div>
  );
}

function NewVariation({ job, onDone }: { job: string; onDone: () => void }) {
  const act = useSubmit();
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [amount, setAmount] = useState('');
  const [days, setDays] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  async function save() {
    const form = new FormData();
    form.append('title', title);
    if (description.trim()) form.append('description', description);
    form.append('amount_minor', String(Math.round(Number(amount) * 100)));
    if (days) form.append('extra_days', days);
    photos.forEach((p) => form.append('photos[]', p));
    if (await act.run(() => sendForm(`jobs/${job}/variations`, form))) onDone();
  }
  return (
    <div className="flex flex-col gap-2 rounded-lg bg-background p-3">
      <input
        aria-label="What changes"
        value={title}
        onChange={(e) => setTitle(e.target.value)}
        placeholder="What changes, e.g. Move the sink to the window wall"
        className={input}
      />
      <textarea
        aria-label="Details"
        value={description}
        onChange={(e) => setDescription(e.target.value)}
        placeholder="Details the client should know (optional)"
        className={`${input} min-h-16 py-2`}
      />
      <div className="flex flex-wrap gap-2">
        <label className="flex flex-col gap-1 text-sm font-medium">
          Price (R, excl. VAT)
          <input
            inputMode="decimal"
            value={amount}
            onChange={(e) => setAmount(e.target.value.replace(/[^0-9.]/g, ''))}
            className={`${input} w-40`}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Extra days (optional)
          <input
            inputMode="numeric"
            value={days}
            onChange={(e) => setDays(e.target.value.replace(/\D/g, ''))}
            className={`${input} w-28`}
          />
        </label>
      </div>
      <PhotoPicker files={photos} onChange={setPhotos} tone="app" />
      <Button
        type="button"
        onClick={() => void save()}
        loading={act.busy}
        disabled={title.trim().length < 3 || !amount}
        className="self-start"
      >
        Save
      </Button>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </div>
  );
}

function Logs({ job }: { job: string }) {
  const data = useSite<{ can_write: boolean; crew_today: SiteLog['crew']; logs: SiteLog[] }>(
    job,
    'site-logs',
  ).data;
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [weather, setWeather] = useState<string | null>(null);
  const [work, setWork] = useState('');
  const [deliveries, setDeliveries] = useState('');
  const [issues, setIssues] = useState('');
  const [photos, setPhotos] = useState<File[]>([]);
  async function save() {
    const form = new FormData();
    if (weather) form.append('weather', weather);
    if (work.trim()) form.append('work_done', work);
    if (deliveries.trim()) form.append('deliveries', deliveries);
    if (issues.trim()) form.append('issues', issues);
    photos.forEach((p) => form.append('photos[]', p));
    if (await act.run(() => sendForm(`jobs/${job}/site-logs`, form))) {
      setWork('');
      setDeliveries('');
      setIssues('');
      setPhotos([]);
      void queryClient.invalidateQueries({ queryKey: ['site', job, 'site-logs'] });
    }
  }
  if (!data) return null;
  return (
    <div className="flex flex-col gap-3">
      {data.can_write ? (
        <div className="flex flex-col gap-2 rounded-lg bg-background p-3 text-sm">
          <span className="font-semibold">Today</span>
          <div role="radiogroup" aria-label="Weather" className="flex flex-wrap gap-1.5">
            {weathers.map((w) => (
              <button
                key={w.key}
                type="button"
                role="radio"
                aria-checked={weather === w.key}
                onClick={() => setWeather(w.key)}
                className={`min-h-9 rounded-full border px-3 ${weather === w.key ? 'border-brand bg-brand/10 font-semibold' : 'border-border bg-surface'}`}
              >
                {w.icon} {w.label}
              </button>
            ))}
          </div>
          <p className="text-xs text-text-muted">
            Crew from today’s timesheets:{' '}
            {data.crew_today.length
              ? data.crew_today
                  .map((c) => `${c.name} (${Math.round(c.minutes / 6) / 10}h)`)
                  .join(', ')
              : 'nobody logged time yet'}
          </p>
          <textarea
            aria-label="Work done"
            value={work}
            onChange={(e) => setWork(e.target.value)}
            placeholder="Work done today"
            className={`${input} min-h-16 py-2`}
          />
          <div className="grid gap-2 sm:grid-cols-2">
            <input
              aria-label="Deliveries"
              value={deliveries}
              onChange={(e) => setDeliveries(e.target.value)}
              placeholder="Deliveries (optional)"
              className={input}
            />
            <input
              aria-label="Problems or delays"
              value={issues}
              onChange={(e) => setIssues(e.target.value)}
              placeholder="Problems or delays (optional)"
              className={input}
            />
          </div>
          <PhotoPicker files={photos} onChange={setPhotos} tone="app" />
          <Button
            type="button"
            onClick={() => void save()}
            loading={act.busy}
            className="self-start"
          >
            Save today’s log
          </Button>
          <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
        </div>
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {data.logs.map((l) => (
          <li key={l.id} className="flex flex-col gap-1 py-2 text-sm">
            <span className="font-semibold">
              {dayLabel(l.log_date)}{' '}
              {l.weather
                ? `· ${weathers.find((w) => w.key === l.weather)?.icon ?? ''} ${weathers.find((w) => w.key === l.weather)?.label ?? ''}`
                : ''}
              {l.temp_c !== null ? ` · ${l.temp_c}°C` : ''}
            </span>
            {l.work_done ? <span>{l.work_done}</span> : null}
            {l.deliveries ? (
              <span className="text-text-muted">Delivered: {l.deliveries}</span>
            ) : null}
            {l.issues ? <span className="text-amber-900">Problems: {l.issues}</span> : null}
            {l.crew.length ? (
              <span className="text-xs text-text-muted">
                Crew: {l.crew.map((c) => c.name).join(', ')}
              </span>
            ) : null}
            {l.photos.length ? (
              <span className="flex gap-1.5">
                {l.photos.map((p) => (
                  <img key={p} src={p} alt="" className="h-14 w-14 rounded-md object-cover" />
                ))}
              </span>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

function Snags({ job }: { job: { id: string; company_id: string } }) {
  const data = useSite<{
    can_write: boolean;
    open: number;
    signed: { by: string; at: string } | null;
    snags: Snag[];
  }>(job.id, 'snags').data;
  const people = useAssignable(job.company_id);
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [title, setTitle] = useState('');
  const [location, setLocation] = useState('');
  const [who, setWho] = useState('');
  const [photo, setPhoto] = useState<File[]>([]);
  const [link, setLink] = useState<{ url: string; message: string } | null>(null);
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['site', job.id, 'snags'] });
  async function add() {
    const form = new FormData();
    form.append('title', title);
    if (location.trim()) form.append('location', location);
    if (who) form.append('assignee_id', who);
    if (photo[0]) form.append('photo', photo[0]);
    if (await act.run(() => sendForm(`jobs/${job.id}/snags`, form))) {
      setTitle('');
      setLocation('');
      setPhoto([]);
      refresh();
    }
  }
  async function fix(s: Snag, file: File) {
    const form = new FormData();
    form.append('photo', file);
    if (await act.run(() => sendForm(`snags/${s.id}/fix`, form))) refresh();
  }
  async function signoff() {
    const r = await act.run(() =>
      sendJson<{ data: { url: string; message: string } }>('POST', `jobs/${job.id}/snags/signoff`),
    );
    if (r) setLink(r.data);
  }
  if (!data) return null;
  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span className="flex-1">
          {data.signed ? (
            <span className="font-semibold text-success">Signed off by {data.signed.by}</span>
          ) : data.snags.length ? (
            `${data.open} open of ${data.snags.length}`
          ) : (
            <span className="text-text-muted">
              No snags. Add each one with a photo; it’s closed with an “after” photo.
            </span>
          )}
        </span>
        {data.snags.length && !data.signed ? (
          <Button
            type="button"
            variant="ghost"
            onClick={() => void signoff()}
            disabled={data.open > 0}
            title={data.open > 0 ? 'Fix every snag first' : undefined}
          >
            Ask the client to sign off
          </Button>
        ) : null}
      </div>
      {link ? (
        <div
          role="status"
          className="flex flex-wrap gap-3 rounded-lg bg-emerald-50 p-2 text-sm text-emerald-950"
        >
          <a
            href={whatsAppLink(link.message)}
            target="_blank"
            rel="noreferrer"
            className="font-semibold underline"
          >
            Open WhatsApp with the link
          </a>
          <button
            type="button"
            onClick={() => void navigator.clipboard?.writeText(link.url)}
            className="font-semibold underline"
          >
            Copy the link
          </button>
        </div>
      ) : null}
      {data.can_write ? (
        <div className="flex flex-wrap items-end gap-2 rounded-lg bg-background p-3 text-sm">
          <input
            aria-label="Snag"
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            placeholder="What needs fixing"
            className={`${input} flex-1`}
          />
          <input
            aria-label="Where"
            value={location}
            onChange={(e) => setLocation(e.target.value)}
            placeholder="Where, e.g. Kitchen east wall"
            className={input}
          />
          <select
            aria-label="Who fixes it"
            value={who}
            onChange={(e) => setWho(e.target.value)}
            className={input}
          >
            <option value="">Who fixes it</option>
            {(people.data ?? []).map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          <PhotoPicker files={photo} onChange={(f) => setPhoto(f.slice(-1))} tone="app" />
          <Button
            type="button"
            onClick={() => void add()}
            loading={act.busy}
            disabled={title.trim().length < 3}
          >
            Add snag
          </Button>
        </div>
      ) : null}
      <ul className="grid gap-2 sm:grid-cols-2">
        {data.snags.map((s) => (
          <li
            key={s.id}
            className={`flex gap-3 rounded-lg border p-2 text-sm ${s.status === 'fixed' ? 'border-emerald-200 bg-emerald-50/50' : 'border-border'}`}
          >
            <span className="flex shrink-0 gap-1">
              {s.before ? (
                <img src={s.before} alt="Before" className="h-16 w-16 rounded-md object-cover" />
              ) : null}
              {s.after ? (
                <img
                  src={s.after}
                  alt="After"
                  className="h-16 w-16 rounded-md object-cover ring-2 ring-emerald-500"
                />
              ) : null}
            </span>
            <span className="min-w-0 flex-1">
              <span className="block font-semibold">
                #{s.number} {s.title}
              </span>
              <span className="block text-xs text-text-muted">
                {[s.location, s.assignee?.name].filter(Boolean).join(' · ') || ' '}
              </span>
              {s.status === 'open' && data.can_write ? (
                <label className="mt-1 inline-flex cursor-pointer text-xs font-semibold text-brand underline">
                  Fixed: add the “after” photo
                  <input
                    type="file"
                    accept="image/*"
                    capture="environment"
                    aria-label={`After photo for ${s.title}`}
                    className="sr-only"
                    onChange={(e) => e.target.files?.[0] && void fix(s, e.target.files[0])}
                  />
                </label>
              ) : (
                <span className="mt-1 block text-xs font-semibold text-success">
                  {s.status === 'fixed' ? 'Fixed' : 'Open'}
                </span>
              )}
            </span>
          </li>
        ))}
      </ul>
      <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
    </div>
  );
}

function Safety({ job }: { job: string }) {
  const data = useSite<{ can_write: boolean; checklists: Checklist[]; inspections: Inspection[] }>(
    job,
    'inspections',
  ).data;
  const queryClient = useQueryClient();
  const act = useSubmit();
  const [picked, setPicked] = useState<string | null>(null);
  const [answers, setAnswers] = useState<
    Record<string, { result: 'pass' | 'fail' | 'na'; note?: string }>
  >({});
  if (!data) return null;
  const checklist = data.checklists.find((c) => c.id === picked);
  async function save() {
    if (!checklist) return;
    const results = checklist.items.map((item) => ({
      item,
      ...(answers[item] ?? { result: 'pass' as const }),
    }));
    if (
      await act.run(() =>
        sendJson('POST', `jobs/${job}/inspections`, { checklist_id: checklist.id, results }),
      )
    ) {
      setPicked(null);
      setAnswers({});
      void queryClient.invalidateQueries({ queryKey: ['site', job, 'inspections'] });
    }
  }
  return (
    <div className="flex flex-col gap-3 text-sm">
      {data.can_write ? (
        <div className="flex flex-wrap gap-2">
          {data.checklists.map((c) => (
            <Button
              key={c.id}
              type="button"
              variant={picked === c.id ? 'secondary' : 'ghost'}
              onClick={() => setPicked(c.id)}
            >
              <ShieldCheck aria-hidden className="h-4 w-4" /> {c.name}
            </Button>
          ))}
        </div>
      ) : null}
      {checklist ? (
        <div className="flex flex-col gap-2 rounded-lg bg-background p-3">
          {checklist.items.map((item) => {
            const a = answers[item] ?? { result: 'pass' as const };
            return (
              <div
                key={item}
                className="flex flex-col gap-1 border-b border-border pb-2 last:border-0"
              >
                <div className="flex flex-wrap items-center gap-2">
                  <span className="flex-1">{item}</span>
                  {(['pass', 'fail', 'na'] as const).map((r) => (
                    <button
                      key={r}
                      type="button"
                      aria-pressed={a.result === r}
                      aria-label={`${item}: ${r === 'na' ? 'not needed' : r === 'pass' ? 'okay' : 'not okay'}`}
                      onClick={() => setAnswers({ ...answers, [item]: { ...a, result: r } })}
                      className={`min-h-8 rounded-full border px-2.5 text-xs font-semibold ${a.result === r ? (r === 'fail' ? 'border-red-500 bg-red-50 text-red-900' : r === 'pass' ? 'border-emerald-500 bg-emerald-50 text-emerald-900' : 'border-slate-400 bg-slate-100') : 'border-border'}`}
                    >
                      {r === 'pass' ? 'Okay' : r === 'fail' ? 'Not okay' : 'N/A'}
                    </button>
                  ))}
                </div>
                {a.result === 'fail' ? (
                  <input
                    aria-label={`What’s wrong: ${item}`}
                    value={a.note ?? ''}
                    onChange={(e) =>
                      setAnswers({ ...answers, [item]: { ...a, note: e.target.value } })
                    }
                    placeholder="What’s wrong? It becomes a job."
                    className={input}
                  />
                ) : null}
              </div>
            );
          })}
          <Button
            type="button"
            onClick={() => void save()}
            loading={act.busy}
            className="self-start"
          >
            Save inspection
          </Button>
          <FormMessage message={act.message ?? Object.values(act.fieldErrors)[0]} />
        </div>
      ) : null}
      <ul className="flex flex-col divide-y divide-border">
        {data.inspections.map((i) => (
          <li key={i.id} className="py-2">
            <span className="font-semibold">{i.checklist}</span>{' '}
            <span className={i.failed ? 'font-semibold text-danger' : 'text-success'}>
              {i.failed ? `${i.failed} not okay, made into jobs` : 'all okay'}
            </span>
            <span className="block text-xs text-text-muted">
              {dayLabel(i.done_at.slice(0, 10))}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
