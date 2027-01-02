import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  Camera,
  CheckCircle2,
  ChevronRight,
  CloudOff,
  MessageCircle,
  Printer,
  X,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { getJson } from '../../lib/jobs';
import {
  conditionLabel,
  conditions,
  type Condition,
  type InspectionReport,
  type ShareLink,
} from '../../lib/property';
import { sendForm, sendJson } from '../../lib/quotes';

interface LocalPhoto {
  path?: string;
  url: string;
  file?: File;
  key?: string;
}
interface LocalItem {
  name: string;
  condition: Condition | null;
  note: string | null;
  photos: LocalPhoto[];
  was: InspectionReport['rooms'][number]['items'][number]['was'];
}
interface LocalRoom {
  name: string;
  items: LocalItem[];
}

function toLocal(r: InspectionReport): LocalRoom[] {
  return r.rooms.map((room) => ({
    name: room.name,
    items: room.items.map((i) => ({ ...i, photos: i.photos.map((p) => ({ ...p })) })),
  }));
}

let photoCount = 0;

/**
 * An ingoing or outgoing inspection on a phone, in one visit (Sprint 28A):
 * one room at a time, a tap per item, a note and photos where something isn't
 * good. At move-out each item shows what was found at move-in. Saves as you
 * go; then the agent signs and the tenant signs here or from a WhatsApp link.
 */
export function InspectionPage() {
  const { id = '' } = useParams();
  const queryClient = useQueryClient();
  const q = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['property', 'inspection', id],
    queryFn: async () =>
      (await getJson<{ data: InspectionReport }>(`property/inspections/${id}`)).data,
  });
  const report = q.data;
  if (q.isError) return <p className="text-sm text-text-muted">This inspection isn’t available.</p>;
  if (!report) return <p className="text-sm text-text-muted">Loading…</p>;
  if (report.status !== 'draft' || !report.can_inspect) {
    return (
      <SignAndReport
        report={report}
        onBack={undefined}
        onChanged={() => void queryClient.invalidateQueries({ queryKey: ['property'] })}
      />
    );
  }
  return <InspectionEditor key={id} id={id} report={report} />;
}

function InspectionEditor({ id, report }: { id: string; report: InspectionReport }) {
  const queryClient = useQueryClient();
  const [rooms, setRooms] = useState<LocalRoom[]>(() => toLocal(report));
  const [roomIx, setRoomIx] = useState(0);
  const [reviewing, setReviewing] = useState(false);
  const [saveState, setSaveState] = useState<'saved' | 'saving' | 'offline' | 'idle'>('idle');
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const latest = useRef<LocalRoom[] | null>(null);

  const save = useCallback(async () => {
    const current = latest.current;
    if (!current) return;
    const form = new FormData();
    const sent: LocalPhoto[] = [];
    form.append(
      'rooms',
      JSON.stringify(
        current.map((r) => ({
          name: r.name,
          items: r.items.map((i) => ({
            name: i.name,
            condition: i.condition,
            note: i.note,
            photos: i.photos.map((p) => {
              if (p.path) return p.path;
              if (p.file && p.key) {
                form.append(`photos[${p.key}]`, p.file);
                sent.push(p);
                return `new:${p.key}`;
              }
              return '';
            }),
          })),
        })),
      ),
    );
    setSaveState('saving');
    try {
      const r = await sendForm<{ data: InspectionReport }>(`property/inspections/${id}/save`, form);
      // Uploaded photos now have paths; keep what the person changed since.
      setRooms((now) =>
        now.map((room, ri) => ({
          ...room,
          items: room.items.map((item, ii) => ({
            ...item,
            photos: item.photos.map((p) => {
              if (!p.key || !sent.includes(p)) return p;
              const index = item.photos.filter((x) => x.path || x.key).indexOf(p);
              const server = r.data.rooms[ri]?.items[ii]?.photos[index];
              return server ? { path: server.path, url: p.url } : p;
            }),
          })),
        })),
      );
      setSaveState('saved');
      void queryClient.setQueryData(['property', 'inspection', id], r.data);
    } catch (e) {
      const status = (e as { status?: number }).status;
      setSaveState(status === undefined || status >= 500 ? 'offline' : 'idle');
    }
  }, [id, queryClient]);

  useEffect(() => {
    const retry = () => void save();
    window.addEventListener('online', retry);
    return () => window.removeEventListener('online', retry);
  }, [save]);

  function change(next: LocalRoom[]) {
    setRooms(next);
    latest.current = next;
    clearTimeout(timer.current);
    timer.current = setTimeout(() => void save(), 700);
  }
  function update(ii: number, patch: Partial<LocalItem>) {
    change(
      rooms.map((r, ri) =>
        ri === roomIx
          ? { ...r, items: r.items.map((it, j) => (j === ii ? { ...it, ...patch } : it)) }
          : r,
      ),
    );
  }
  function restGood() {
    change(
      rooms.map((r, ri) =>
        ri === roomIx
          ? { ...r, items: r.items.map((it) => (it.condition ? it : { ...it, condition: 'good' })) }
          : r,
      ),
    );
  }

  if (reviewing) {
    return (
      <SignAndReport
        report={report}
        onBack={() => setReviewing(false)}
        onChanged={() => void queryClient.invalidateQueries({ queryKey: ['property'] })}
      />
    );
  }
  const room = rooms[roomIx]!;
  const done = rooms.reduce((n, r) => n + r.items.filter((i) => i.condition).length, 0);
  const total = rooms.reduce((n, r) => n + r.items.length, 0);
  const roomDone = room.items.every((i) => i.condition);
  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-3 pb-6">
      <Link
        to={`/properties/${report.unit_id ?? ''}`}
        className="inline-flex items-center gap-1 text-sm text-text-muted"
      >
        <ArrowLeft aria-hidden className="h-4 w-4" /> {report.unit}
      </Link>
      <header className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h1 className="text-xl font-bold">
            {report.kind === 'outgoing' ? 'Outgoing inspection' : 'Ingoing inspection'}
          </h1>
          <p className="text-sm text-text-muted">
            {report.tenant_name}
            {report.kind === 'outgoing'
              ? report.compared_with
                ? ' · compared with the ingoing inspection'
                : ' · no ingoing inspection to compare with'
              : ''}
          </p>
        </div>
        <SaveBadge state={saveState} />
      </header>
      <div>
        <div
          className="h-2 overflow-hidden rounded-full bg-background"
          role="progressbar"
          aria-label="Items checked"
          aria-valuenow={done}
          aria-valuemax={total}
        >
          <div
            className="h-full bg-brand"
            style={{ width: `${total ? (done / total) * 100 : 0}%` }}
          />
        </div>
        <p className="mt-1 text-xs text-text-muted">
          {done} of {total} checked
        </p>
      </div>
      <nav aria-label="Rooms" className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1">
        {rooms.map((r, i) => {
          const complete = r.items.every((it) => it.condition);
          return (
            <button
              key={r.name}
              type="button"
              aria-current={i === roomIx ? 'step' : undefined}
              onClick={() => setRoomIx(i)}
              className={`inline-flex min-h-10 shrink-0 items-center gap-1 rounded-full px-3 text-sm font-semibold ${i === roomIx ? 'bg-brand text-white' : 'bg-surface text-text shadow-sm'}`}
            >
              {complete ? <CheckCircle2 aria-hidden className="h-4 w-4" /> : null}
              {r.name}
            </button>
          );
        })}
      </nav>
      <section aria-label={room.name} className="flex flex-col gap-2">
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">{room.name}</h2>
          {!roomDone ? (
            <button type="button" onClick={restGood} className="text-sm font-semibold text-brand">
              Mark the rest good
            </button>
          ) : null}
        </div>
        {room.items.map((item, ii) => (
          <ItemCard key={item.name} item={item} onChange={(p) => update(ii, p)} />
        ))}
      </section>
      <div className="mt-1">
        <div className="flex gap-2">
          {roomIx < rooms.length - 1 ? (
            <Button className="min-h-12 flex-1" onClick={() => setRoomIx(roomIx + 1)}>
              Next: {rooms[roomIx + 1]!.name} <ChevronRight aria-hidden className="h-4 w-4" />
            </Button>
          ) : (
            <Button
              className="min-h-12 flex-1"
              onClick={() => {
                void save();
                setReviewing(true);
              }}
            >
              Check and sign
            </Button>
          )}
        </div>
      </div>
    </div>
  );
}

function SaveBadge({ state }: { state: 'saved' | 'saving' | 'offline' | 'idle' }) {
  if (state === 'offline')
    return (
      <span
        className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-900"
        role="status"
      >
        <CloudOff aria-hidden className="h-3 w-3" /> No signal: kept here, sends when you’re back
        online
      </span>
    );
  if (state === 'idle') return null;
  return (
    <span className="text-xs text-text-muted" role="status">
      {state === 'saving' ? 'Saving…' : 'Saved'}
    </span>
  );
}

function ItemCard({
  item,
  onChange,
}: {
  item: LocalItem;
  onChange: (p: Partial<LocalItem>) => void;
}) {
  const input = useRef<HTMLInputElement>(null);
  const needsNote = item.condition !== null && item.condition !== 'good';
  const worse =
    item.was?.condition && item.condition
      ? conditions.findIndex((c) => c.key === item.condition) >
        conditions.findIndex((c) => c.key === item.was!.condition)
      : false;
  return (
    <div
      className={`flex flex-col gap-2 rounded-xl border bg-surface p-3 shadow-sm ${worse ? 'border-red-300' : 'border-border'}`}
    >
      <div className="flex flex-wrap items-start gap-3">
        <h3 className="min-w-32 flex-1 font-semibold">{item.name}</h3>
        {item.was ? (
          <div className="flex items-center gap-2 rounded-lg bg-background px-2 py-1 text-xs">
            {item.was.photos[0] ? (
              <img
                src={item.was.photos[0]}
                alt={`${item.name} at move-in`}
                className="h-10 w-10 rounded object-cover"
              />
            ) : null}
            <span>
              <span className="block font-semibold">
                At move-in: {conditionLabel(item.was.condition)}
              </span>
              {item.was.note ? <span className="text-text-muted">{item.was.note}</span> : null}
            </span>
          </div>
        ) : null}
      </div>
      <div
        role="radiogroup"
        aria-label={`${item.name} condition`}
        className="grid grid-cols-4 gap-1"
      >
        {conditions.map((c) => (
          <button
            key={c.key}
            type="button"
            role="radio"
            aria-checked={item.condition === c.key}
            onClick={() => onChange({ condition: c.key })}
            className={`min-h-11 rounded-lg text-sm font-semibold ${item.condition === c.key ? c.on : `bg-background ${c.tone}`}`}
          >
            {c.label}
          </button>
        ))}
      </div>
      {needsNote || item.note ? (
        <input
          aria-label={`${item.name} note`}
          value={item.note ?? ''}
          onChange={(e) => onChange({ note: e.target.value })}
          placeholder="What’s wrong? e.g. cracked, stained, missing"
          className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
        />
      ) : null}
      <div className="flex flex-wrap items-center gap-2">
        {item.photos.map((p, i) => (
          <span key={p.path ?? p.key ?? i} className="relative">
            <img
              src={p.url}
              alt={`${item.name} photo ${i + 1}`}
              className="h-14 w-14 rounded-md object-cover"
            />
            <button
              type="button"
              aria-label={`Remove photo ${i + 1}`}
              onClick={() => onChange({ photos: item.photos.filter((_, j) => j !== i) })}
              className="absolute -top-1 -right-1 rounded-full bg-slate-900 p-0.5 text-white"
            >
              <X aria-hidden className="h-3 w-3" />
            </button>
          </span>
        ))}
        {item.photos.length < 8 ? (
          <button
            type="button"
            onClick={() => input.current?.click()}
            className={`inline-flex min-h-11 items-center gap-1 rounded-lg border border-dashed px-3 text-sm ${needsNote && item.photos.length === 0 ? 'border-amber-400 text-amber-900' : 'border-border text-text-muted'}`}
          >
            <Camera aria-hidden className="h-4 w-4" />{' '}
            {needsNote && item.photos.length === 0 ? 'Add a photo' : 'Photo'}
          </button>
        ) : null}
        <input
          ref={input}
          type="file"
          accept="image/*"
          capture="environment"
          className="hidden"
          aria-label={`${item.name} photo`}
          onChange={(e) => {
            const file = e.target.files?.[0];
            e.target.value = '';
            if (!file) return;
            let url = '';
            try {
              url = URL.createObjectURL(file);
            } catch {
              url = '';
            }
            photoCount += 1;
            onChange({
              photos: [...item.photos, { file, url, key: `p${Date.now()}${photoCount}` }],
            });
          }}
        />
      </div>
    </div>
  );
}

/** Review the changes, sign, get the tenant's signature; afterwards the signed report. */
function SignAndReport({
  report,
  onBack,
  onChanged,
}: {
  report: InspectionReport;
  onBack: (() => void) | undefined;
  onChanged: () => void;
}) {
  const queryClient = useQueryClient();
  const [share, setShare] = useState<ShareLink | null>(null);
  const [tenant, setTenant] = useState(report.tenant_name ?? '');
  const [agree, setAgree] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  async function act(fn: () => Promise<void>) {
    setBusy(true);
    setError(null);
    try {
      await fn();
      await queryClient.invalidateQueries({ queryKey: ['property', 'inspection', report.id] });
      onChanged();
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t go through. Try again.');
    } finally {
      setBusy(false);
    }
  }
  const missing = report.total - report.done;
  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-3">
      <div className="flex items-center gap-2 print:hidden">
        {onBack ? (
          <button
            type="button"
            onClick={onBack}
            className="inline-flex items-center gap-1 text-sm text-text-muted"
          >
            <ArrowLeft aria-hidden className="h-4 w-4" /> Back to the rooms
          </button>
        ) : (
          <Link
            to={`/properties/${report.unit_id ?? ''}`}
            className="inline-flex items-center gap-1 text-sm text-text-muted"
          >
            <ArrowLeft aria-hidden className="h-4 w-4" /> {report.unit}
          </Link>
        )}
        <span className="flex-1" />
        {report.status === 'signed' ? (
          <Button variant="secondary" onClick={() => window.print()}>
            <Printer aria-hidden className="h-4 w-4" /> Print or save as PDF
          </Button>
        ) : null}
      </div>
      <InspectionReportView report={report} />
      {report.status === 'draft' ? (
        <section
          aria-label="Sign"
          className="flex flex-col gap-2 rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          {missing > 0 ? (
            <p role="alert" className="text-sm font-semibold text-danger">
              {missing === 1
                ? 'One item has no condition yet.'
                : `${missing} items have no condition yet.`}
            </p>
          ) : (
            <p className="text-sm">
              Sign first, then the tenant signs on this phone or from a link.
            </p>
          )}
          <Button
            disabled={missing > 0}
            loading={busy}
            onClick={() =>
              void act(async () => {
                const r = await sendJson<{ data: ShareLink }>(
                  'POST',
                  `property/inspections/${report.id}/sign`,
                );
                setShare(r.data);
              })
            }
          >
            Sign as the agent
          </Button>
        </section>
      ) : null}
      {report.status === 'agent_signed' ? (
        <section
          aria-label="Tenant signs"
          className="flex flex-col gap-3 rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <h2 className="font-semibold">The tenant signs</h2>
          <div className="flex flex-col gap-2 rounded-lg bg-background p-3">
            <p className="text-sm font-semibold">Here, on this phone</p>
            <input
              aria-label="Tenant’s full name"
              value={tenant}
              onChange={(e) => setTenant(e.target.value)}
              className="min-h-11 rounded-md border border-border bg-surface px-3 text-sm"
            />
            <label className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                checked={agree}
                onChange={(e) => setAgree(e.target.checked)}
                className="mt-1 h-4 w-4"
              />
              I’ve checked this report and agree it’s a true record of the unit today.
            </label>
            <Button
              disabled={!agree || tenant.trim().length < 2}
              loading={busy}
              onClick={() =>
                void act(async () => {
                  await sendJson('POST', `property/inspections/${report.id}/tenant-sign`, {
                    name: tenant,
                  });
                })
              }
            >
              Tenant signs
            </Button>
          </div>
          <div className="flex flex-col gap-2 rounded-lg bg-background p-3">
            <p className="text-sm font-semibold">Or later, from a link</p>
            {share ? (
              <a
                href={share.whatsapp}
                target="_blank"
                rel="noreferrer"
                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-emerald-600 px-4 text-sm font-semibold text-white"
              >
                <MessageCircle aria-hidden className="h-4 w-4" /> Send on WhatsApp
              </a>
            ) : (
              <p className="text-sm text-text-muted">
                They open it in any browser (no app, no account), check it and sign.
              </p>
            )}
          </div>
        </section>
      ) : null}
      {error ? (
        <p role="alert" className="text-sm font-semibold text-danger">
          {error}
        </p>
      ) : null}
    </div>
  );
}

/** The report both people sign: changes first (outgoing), then every room. */
export function InspectionReportView({ report }: { report: InspectionReport }) {
  return (
    <article className="flex flex-col gap-3">
      <header className="rounded-xl border border-border bg-surface p-4 shadow-sm">
        <h1 className="text-xl font-bold">
          {report.kind === 'outgoing' ? 'Outgoing' : 'Ingoing'} inspection · {report.unit}
        </h1>
        <p className="text-sm text-text-muted">Tenant: {report.tenant_name}</p>
        <div className="mt-2 flex flex-wrap gap-2 text-xs">
          <span
            className={`rounded-full px-2 py-1 font-semibold ${report.agent_signed_at ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-100 text-slate-700'}`}
          >
            {report.agent_signed_at
              ? `Agent: ${report.agent_name}, ${new Date(report.agent_signed_at).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' })}`
              : 'Agent hasn’t signed'}
          </span>
          <span
            className={`rounded-full px-2 py-1 font-semibold ${report.tenant_signed_at ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-100 text-slate-700'}`}
          >
            {report.tenant_signed_at
              ? `Tenant: ${report.tenant_signed_name}, ${new Date(report.tenant_signed_at).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' })}${report.tenant_signed_how === 'phone' ? ' (in person)' : ''}`
              : 'Tenant hasn’t signed'}
          </span>
        </div>
        {report.tenant_comment ? (
          <p className="mt-2 text-sm">Tenant’s comment: “{report.tenant_comment}”</p>
        ) : null}
      </header>
      {report.kind === 'outgoing' ? (
        <section
          aria-label="What changed"
          className="rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <h2 className="font-semibold">What changed since move-in</h2>
          {report.changes.length ? (
            <ul className="mt-2 flex flex-col divide-y divide-border text-sm">
              {report.changes.map((c) => (
                <li key={`${c.room}-${c.item}`} className="flex flex-wrap gap-2 py-2">
                  <span className="w-40 font-medium">
                    {c.room}: {c.item}
                  </span>
                  <span className="text-text-muted">
                    {conditionLabel(c.was)} →{' '}
                    <strong className="text-red-800">{conditionLabel(c.now)}</strong>
                  </span>
                  {c.note ? <span className="w-full text-text-muted">{c.note}</span> : null}
                </li>
              ))}
            </ul>
          ) : (
            <p className="mt-1 text-sm text-text-muted">Nothing is worse than at move-in.</p>
          )}
        </section>
      ) : null}
      {report.rooms.map((room) => (
        <section
          key={room.name}
          aria-label={room.name}
          className="rounded-xl border border-border bg-surface p-4 shadow-sm"
        >
          <h2 className="font-semibold">{room.name}</h2>
          <ul className="mt-1 flex flex-col divide-y divide-border text-sm">
            {room.items.map((i) => (
              <li key={i.name} className="flex flex-wrap items-center gap-2 py-2">
                <span className="w-40 font-medium">{i.name}</span>
                {i.was ? (
                  <span className="text-xs text-text-muted">
                    Move-in: {conditionLabel(i.was.condition)}
                  </span>
                ) : null}
                <span
                  className={`font-semibold ${conditions.find((c) => c.key === i.condition)?.tone ?? ''}`}
                >
                  {conditionLabel(i.condition)}
                </span>
                {i.note ? <span className="text-text-muted">· {i.note}</span> : null}
                {i.photos.length ? (
                  <span className="flex w-full gap-1">
                    {i.photos.map((p, n) => (
                      <img
                        key={p.path}
                        src={p.url}
                        alt={`${i.name} photo ${n + 1}`}
                        className="h-16 w-16 rounded object-cover"
                      />
                    ))}
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        </section>
      ))}
    </article>
  );
}
