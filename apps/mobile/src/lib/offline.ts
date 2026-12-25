import AsyncStorage from '@react-native-async-storage/async-storage';
import type { ApiClient } from '@uwh/api-client';
import type { Card, CardDraft, MyVisit } from './field';
import { reportForm } from './field';
import type { Job, JobDetail, JobTask, Status } from './jobs';

/**
 * Offline jobs, v1 (ADR-0027). The phone keeps "My work" and the details of
 * those jobs, so field staff can open them with no signal. Status changes and
 * comments made offline wait in an outbox and are sent, in order, when the
 * phone is back online. Comments carry the phone's own id, so a resend after
 * a lost reply adds them only once. For status, the last change sent wins
 * (the job's history keeps both).
 */
export interface KeyValue {
  getItem(key: string): Promise<string | null>;
  setItem(key: string, value: string): Promise<void>;
  removeItem(key: string): Promise<void>;
  getAllKeys(): Promise<readonly string[]>;
}

export type OutboxItem =
  | { id: string; kind: 'status'; jobId: string; status: string; statusName: string; at: string }
  | { id: string; kind: 'comment'; jobId: string; body: string; at: string }
  | {
      id: string;
      kind: 'site_log';
      jobId: string;
      fields: SiteLogFields;
      photos: PhotoFile[];
      at: string;
    }
  | {
      id: string;
      kind: 'stop_proof';
      stopId: string;
      label: string;
      proof: StopProof;
      at: string;
    }
  | {
      id: string;
      kind: 'inspection';
      leaseId: string;
      inspection: InspectionDraft;
      at: string;
    }
  | {
      id: string;
      kind: 'task';
      jobId: string;
      taskId: string;
      title: string;
      done: boolean;
      at: string;
    }
  | {
      id: string;
      kind: 'parts';
      jobId: string;
      locationId: string | null;
      lines: { item_id: string; name: string; quantity_milli: number }[];
      at: string;
    }
  | { id: string; kind: 'trip'; assetId: string; label: string; trip: TripDraft; at: string }
  | {
      id: string;
      kind: 'visit_step';
      visitId: string;
      label: string;
      step: VisitStep;
      outcome: string | null;
      at: string;
    }
  | {
      id: string;
      kind: 'visit_report';
      visitId: string;
      label: string;
      report: CardDraft;
      at: string;
    }
  | {
      id: string;
      kind: 'check';
      checklistId: string;
      companyId: string;
      label: string;
      check: CheckDraft;
      at: string;
    };

/** A compliance check done on the phone (Sprint 44A): answers by item, with photos kept as files until sent. */
export interface CheckDraft {
  answers: Record<
    string,
    { answer: string | number | null; note: string | null; photo: PhotoFile | null }
  >;
}

/** A step on a field visit (Sprint 42B). */
export type VisitStep = 'on_the_way' | 'arrived' | 'done' | 'not_done';

/** A trip in a company vehicle (Sprint 41C), logged on the phone and sent now or when there's signal. */
export interface TripDraft {
  trip_on: string;
  from_place: string;
  to_place: string;
  purpose: 'business' | 'private';
  reason: string | null;
  odometer_start: number | null;
  odometer_end: number;
}

/** A daily site log (Sprint 27B): filled in on site, sent now or when there's signal. */
export interface SiteLogFields {
  weather: string | null;
  work_done: string;
  deliveries: string;
  issues: string;
  log_date: string;
}

export interface PhotoFile {
  uri: string;
  name: string;
  type: string;
}

/**
 * An ingoing or outgoing inspection filled in on the phone (Sprint 28A): kept
 * whole until it reaches the server, then sent once (the phone's id makes a
 * resend count once). Photos are files on the phone, keyed per item.
 */
export interface InspectionDraft {
  kind: 'ingoing' | 'outgoing';
  unit: string;
  rooms: {
    name: string;
    items: { name: string; condition: string | null; note: string | null; photos: PhotoFile[] }[];
  }[];
  sign: boolean;
  tenantName: string | null;
}

function inspectionForm(id: string, d: InspectionDraft): FormData {
  const form = new FormData();
  form.append('client_ref', id);
  form.append('kind', d.kind);
  let n = 0;
  const rooms = d.rooms.map((r) => ({
    name: r.name,
    items: r.items.map((i) => ({
      name: i.name,
      condition: i.condition,
      note: i.note,
      photos: i.photos.map((p) => {
        const key = `p${n++}`;
        form.append(`photos[${key}]`, p as unknown as Blob);
        return `new:${key}`;
      }),
    })),
  }));
  form.append('rooms', JSON.stringify(rooms));
  if (d.sign) form.append('sign', '1');
  if (d.sign && d.tenantName) form.append('tenant_name', d.tenantName);
  return form;
}

async function postInspection(api: ApiClient, leaseId: string, id: string, d: InspectionDraft) {
  return api.POST(
    `/property/leases/${leaseId}/inspections/offline` as never,
    {
      body: inspectionForm(id, d) as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never,
  );
}

/** Saves an inspection: sent now with signal, otherwise kept (with its photos) and sent by `flush`. */
export async function saveInspection(
  api: ApiClient,
  leaseId: string,
  draft: InspectionDraft,
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const sent = await reached(() => postInspection(api, leaseId, id, draft));
  if (sent.ok) {
    const response = sent.value as {
      response?: { ok: boolean; status: number };
      error?: { detail?: string; errors?: Record<string, string[]> };
    };
    if (response.response && !response.response.ok && response.response.status < 500) {
      const e = response.error;
      return {
        queued: false,
        error:
          Object.values(e?.errors ?? {})[0]?.[0] ?? e?.detail ?? 'That wasn’t saved. Try again.',
      };
    }
    if (!response.response || response.response.ok) return { queued: false };
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'inspection', leaseId, inspection: draft, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

/** Proof at a stop (Sprint 28B): sent now, or kept with its photos and sent once there's signal. */
export interface StopProof {
  photos: PhotoFile[];
  signature: string | null;
  signed_by: string | null;
  code: string | null;
  note: string | null;
}

function proofForm(id: string, p: StopProof): FormData {
  const form = new FormData();
  form.append('client_ref', id);
  for (const photo of p.photos) form.append('photos[]', photo as unknown as Blob);
  if (p.signature) form.append('signature', p.signature);
  if (p.signed_by) form.append('signed_by', p.signed_by);
  if (p.code) form.append('code', p.code);
  if (p.note) form.append('note', p.note);
  return form;
}

async function postProof(api: ApiClient, stopId: string, id: string, p: StopProof) {
  return api.POST(
    `/stops/${stopId}/done` as never,
    { body: proofForm(id, p) as never, bodySerializer: (b: unknown) => b as FormData } as never,
  );
}

export async function saveStopProof(
  api: ApiClient,
  stopId: string,
  label: string,
  proof: StopProof,
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const sent = await reached(() => postProof(api, stopId, id, proof));
  if (sent.ok) {
    const response = sent.value as {
      response?: { ok: boolean; status: number };
      error?: { detail?: string; errors?: Record<string, string[]> };
    };
    if (response.response && !response.response.ok && response.response.status < 500) {
      const e = response.error;
      return {
        queued: false,
        error:
          Object.values(e?.errors ?? {})[0]?.[0] ?? e?.detail ?? 'That wasn’t saved. Try again.',
      };
    }
    if (!response.response || response.response.ok) return { queued: false };
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'stop_proof', stopId, label, proof, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

/** A stop on my run, as the phone keeps it. */
export interface RunStop {
  id: string;
  company_id: string | null;
  reference: string | null;
  title: string | null;
  kind: 'collect' | 'deliver';
  address: string;
  place: string | null;
  contact_name: string | null;
  contact_phone: string | null;
  window_from: string | null;
  window_to: string | null;
  status: 'pending' | 'arrived' | 'done' | 'failed';
}

export interface MyRun {
  date: string;
  rules: Record<string, { photo: boolean; signature: boolean; code: boolean }>;
  stops: RunStop[];
}

/** Today's run: fresh with signal (and saved), otherwise the saved copy with stops sent offline marked done. */
export async function myRunOffline(
  api: ApiClient,
): Promise<{ run: MyRun | null; offline: boolean }> {
  const r = await reached(() => api.GET('/delivery/my-run' as never, {} as never));
  const data = r.ok ? (r.value as { data?: { data: MyRun } }).data : undefined;
  let run: MyRun | null = data ? data.data : await read<MyRun>('uwh.run.today');
  if (data) await write('uwh.run.today', data.data);
  if (run) {
    const waiting = new Set(
      (await outbox()).flatMap((i) => (i.kind === 'stop_proof' ? [i.stopId] : [])),
    );
    run = {
      ...run,
      stops: run.stops.map((s) => (waiting.has(s.id) ? { ...s, status: 'done' } : s)),
    };
  }
  return { run, offline: !data };
}

/** What a new inspection starts with, saved so it opens with no signal (Sprint 28A). */
export interface InspectionTemplate {
  kind: 'ingoing' | 'outgoing';
  unit: string | null;
  lease: { id: string; tenant_name: string; tenant_phone: string | null };
  compared_with: string | null;
  rooms: {
    name: string;
    items: {
      name: string;
      was: { condition: string | null; note: string | null; photos: string[] } | null;
    }[];
  }[];
}

export async function inspectionTemplate(
  api: ApiClient,
  leaseId: string,
  kind: 'ingoing' | 'outgoing',
): Promise<{ template: InspectionTemplate | null; offline: boolean }> {
  const key = `uwh.inspection.${leaseId}.${kind}`;
  const r = await reached(() =>
    api.GET(
      `/property/leases/${leaseId}/inspection-template` as never,
      {
        params: { query: { kind } },
      } as never,
    ),
  );
  const data = r.ok ? (r.value as { data?: { data: InspectionTemplate } }).data : undefined;
  if (data) {
    await write(key, data.data);
    return { template: data.data, offline: false };
  }
  return { template: await read<InspectionTemplate>(key), offline: !r.ok };
}

function siteLogForm(id: string, fields: SiteLogFields, photos: PhotoFile[]): FormData {
  const form = new FormData();
  form.append('client_ref', id);
  for (const [k, v] of Object.entries(fields)) if (v) form.append(k, v);
  for (const p of photos) form.append('photos[]', p as unknown as Blob);
  return form;
}

async function postSiteLog(
  api: ApiClient,
  jobId: string,
  id: string,
  fields: SiteLogFields,
  photos: PhotoFile[],
) {
  return api.POST(
    `/jobs/${jobId}/site-logs` as never,
    {
      body: siteLogForm(id, fields, photos) as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never,
  );
}

/**
 * Saves today's site log: sent now when there's signal, otherwise kept (with
 * its photos) and sent by `flush` later. The phone's own id makes a resend count once.
 */
export async function saveSiteLog(
  api: ApiClient,
  jobId: string,
  fields: SiteLogFields,
  photos: PhotoFile[],
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const sent = await reached(() => postSiteLog(api, jobId, id, fields, photos));
  if (sent.ok) {
    const response = sent.value as {
      response?: { ok: boolean; status: number };
      error?: { detail?: string; errors?: Record<string, string[]> };
    };
    if (response.response && !response.response.ok && response.response.status < 500) {
      const e = response.error;
      return {
        queued: false,
        error:
          Object.values(e?.errors ?? {})[0]?.[0] ?? e?.detail ?? 'That wasn’t saved. Try again.',
      };
    }
    if (!response.response || response.response.ok) return { queued: false };
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'site_log', jobId, fields, photos, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

const K = {
  checks: (companyId: string) => `uwh.checks.${companyId}`,
  visits: (date: string) => `uwh.visits.${date}`,
  card: (visitId: string) => `uwh.visit-card.${visitId}`,
  mine: 'uwh.jobs.mine',
  job: (id: string) => `uwh.job.${id}`,
  statuses: (id: string) => `uwh.job.${id}.statuses`,
  outbox: 'uwh.outbox',
};

let store: KeyValue = AsyncStorage;
/** For tests. */
export function useStore(s: KeyValue): void {
  store = s;
}

async function read<T>(key: string): Promise<T | null> {
  const raw = await store.getItem(key);
  return raw === null ? null : (JSON.parse(raw) as T);
}
async function write(key: string, value: unknown): Promise<void> {
  await store.setItem(key, JSON.stringify(value));
}

export function newId(): string {
  // RFC 4122 v4 from Math.random is enough for an idempotency key.
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

/** True when the request never reached the server (no signal, server unreachable). */
async function reached<T>(call: () => Promise<T>): Promise<{ ok: true; value: T } | { ok: false }> {
  try {
    return { ok: true, value: await call() };
  } catch {
    return { ok: false };
  }
}

/** "My work": fresh when online (and saved), otherwise the last saved copy. */
export async function myJobsOffline(
  api: ApiClient,
): Promise<{ jobs: Job[]; offline: boolean; savedAt: string | null }> {
  const result = await reached(() =>
    api.GET('/jobs', { params: { query: { owner: 'me', open: true, sort: 'due' } as never } }),
  );
  if (result.ok && result.value.data) {
    const jobs = (result.value.data as unknown as { data: Job[] }).data;
    const savedAt = new Date().toISOString();
    await write(K.mine, { jobs, savedAt });
    return { jobs, offline: false, savedAt };
  }
  const saved = await read<{ jobs: Job[]; savedAt: string }>(K.mine);
  return { jobs: saved?.jobs ?? [], offline: !result.ok, savedAt: saved?.savedAt ?? null };
}

/** Saves the details (and possible statuses) of my jobs so they open offline. */
export async function keepForOffline(
  api: ApiClient,
  jobs: Job[],
  statusesFor: (job: Job) => Promise<Status[]>,
): Promise<number> {
  let kept = 0;
  for (const job of jobs.slice(0, 30)) {
    const detail = await reached(() =>
      api.GET('/jobs/{job}', { params: { path: { job: job.id } } }),
    );
    if (!detail.ok) break;
    if (detail.value.data) {
      await write(K.job(job.id), (detail.value.data as unknown as { data: JobDetail }).data);
      await write(K.statuses(job.id), await statusesFor(job));
      kept++;
    }
  }
  return kept;
}

export async function savedJob(id: string): Promise<{ job: JobDetail | null; statuses: Status[] }> {
  return {
    job: await read<JobDetail>(K.job(id)),
    statuses: (await read<Status[]>(K.statuses(id))) ?? [],
  };
}

export async function outbox(): Promise<OutboxItem[]> {
  return (await read<OutboxItem[]>(K.outbox)) ?? [];
}

/** Change status: sent now if possible, otherwise queued; the saved copy changes straight away. */
export async function changeStatus(
  api: ApiClient,
  job: JobDetail,
  status: Status,
): Promise<{ job: JobDetail; queued: boolean; error?: string }> {
  const sent = await reached(() =>
    api.PATCH('/jobs/{job}', {
      params: { path: { job: job.id } },
      body: { status: status.key } as never,
    }),
  );
  if (sent.ok) {
    if (sent.value.data) {
      const fresh = (sent.value.data as unknown as { data: JobDetail }).data;
      await write(K.job(job.id), fresh);
      return { job: fresh, queued: false };
    }
    return {
      job,
      queued: false,
      error: (sent.value.error as { detail?: string } | undefined)?.detail ?? 'That didn’t work.',
    };
  }
  const local: JobDetail = {
    ...job,
    status: status.key,
    status_name: status.name,
    status_category: status.category,
  };
  await write(K.job(job.id), local);
  await write(K.outbox, [
    ...(await outbox()),
    {
      id: newId(),
      kind: 'status',
      jobId: job.id,
      status: status.key,
      statusName: status.name,
      at: new Date().toISOString(),
    },
  ]);
  return { job: local, queued: true };
}

/** Add a comment: sent now if possible, otherwise queued (shown as "waiting to send"). */
export async function comment(
  api: ApiClient,
  job: JobDetail,
  body: string,
): Promise<{ queued: boolean; ok: boolean }> {
  const id = newId();
  const sent = await reached(() =>
    api.POST('/jobs/{job}/comments', {
      params: { path: { job: job.id } },
      body: { body, internal: false, client_ref: id } as never,
    }),
  );
  if (sent.ok) return { queued: false, ok: sent.value.error === undefined };
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'comment', jobId: job.id, body, at: new Date().toISOString() },
  ]);
  return { queued: true, ok: true };
}

/** Tick a task off (or back on): sent now if possible, otherwise queued; the saved copy changes straight away. */
export async function tickTask(
  api: ApiClient,
  job: JobDetail,
  task: JobTask,
  done: boolean,
): Promise<{ job: JobDetail; queued: boolean; error?: string }> {
  const local: JobDetail = {
    ...job,
    tasks: (job.tasks ?? []).map((t) => (t.id === task.id ? { ...t, done } : t)),
  };
  const sent = await reached(() =>
    api.PATCH('/job-tasks/{task}', {
      params: { path: { task: task.id } },
      body: { done } as never,
    }),
  );
  if (sent.ok) {
    const error = (sent.value.error as { detail?: string } | undefined)?.detail;
    if (error) return { job, queued: false, error };
    await write(K.job(job.id), local);
    return { job: local, queued: false };
  }
  await write(K.job(job.id), local);
  await write(K.outbox, [
    ...(await outbox()),
    {
      id: newId(),
      kind: 'task',
      jobId: job.id,
      taskId: task.id,
      title: task.title,
      done,
      at: new Date().toISOString(),
    },
  ]);
  return { job: local, queued: true };
}

/**
 * Sends what's waiting, oldest first. Stops at the first item that can't reach the
 * server (still offline). Items the server refuses (no longer allowed, job gone)
 * are dropped and reported, so one bad item never blocks the rest.
 */
export async function flush(
  api: ApiClient,
): Promise<{ sent: number; refused: string[]; left: number }> {
  const items = await outbox();
  let sent = 0;
  const refused: string[] = [];
  let i = 0;
  for (; i < items.length; i++) {
    const item = items[i]!;
    const result =
      item.kind === 'site_log'
        ? await reached(() => postSiteLog(api, item.jobId, item.id, item.fields, item.photos))
        : item.kind === 'stop_proof'
          ? await reached(() => postProof(api, item.stopId, item.id, item.proof))
          : item.kind === 'inspection'
            ? await reached(() => postInspection(api, item.leaseId, item.id, item.inspection))
            : item.kind === 'status'
              ? await reached(() =>
                  api.PATCH('/jobs/{job}', {
                    params: { path: { job: item.jobId } },
                    body: { status: item.status } as never,
                  }),
                )
              : item.kind === 'task'
                ? await reached(() =>
                    api.PATCH('/job-tasks/{task}', {
                      params: { path: { task: item.taskId } },
                      body: { done: item.done } as never,
                    }),
                  )
                : item.kind === 'parts'
                  ? await reached(() =>
                      postParts(api, item.jobId, item.locationId, item.lines, item.id),
                    )
                  : item.kind === 'trip'
                    ? await reached(() => postTrip(api, item.assetId, item.trip, item.id))
                    : item.kind === 'visit_step'
                      ? await reached(() =>
                          postStep(api, item.visitId, item.step, item.outcome, item.at),
                        )
                      : item.kind === 'visit_report'
                        ? await reached(() => postReport(api, item.visitId, item.id, item.report))
                        : item.kind === 'check'
                          ? await reached(() =>
                              postCheck(api, item.checklistId, item.companyId, item.id, item.check),
                            )
                          : await reached(() =>
                              api.POST('/jobs/{job}/comments', {
                                params: { path: { job: item.jobId } },
                                body: {
                                  body: item.body,
                                  internal: false,
                                  client_ref: item.id,
                                } as never,
                              }),
                            );
    if (!result.ok) break;
    const response = (result.value as { response?: { ok: boolean; status: number } }).response;
    if (response && !response.ok && response.status >= 500) break; // server trouble: try again later
    if (response && !response.ok)
      refused.push(
        item.kind === 'site_log'
          ? `The site log for ${item.fields.log_date} wasn’t saved.`
          : item.kind === 'stop_proof'
            ? `Proof for ${item.label} wasn’t saved.`
            : item.kind === 'inspection'
              ? `The ${item.inspection.kind} inspection of ${item.inspection.unit} wasn’t saved.`
              : item.kind === 'status'
                ? `Status “${item.statusName}” wasn’t saved.`
                : item.kind === 'task'
                  ? `Task “${item.title}” wasn’t saved.`
                  : item.kind === 'parts'
                    ? `Parts (${item.lines.map((l) => l.name).join(', ')}) weren’t saved.`
                    : item.kind === 'trip'
                      ? `The trip to ${item.trip.to_place} in ${item.label} wasn’t saved.`
                      : item.kind === 'visit_step'
                        ? `“${item.step === 'done' ? 'Done' : item.step === 'arrived' ? 'Arrived' : item.step === 'on_the_way' ? 'On my way' : 'Couldn’t do it'}” for ${item.label} wasn’t saved${detailOf(result.value)}.`
                        : item.kind === 'visit_report'
                          ? `The job card for ${item.label} wasn’t saved${detailOf(result.value)}.`
                          : item.kind === 'check'
                            ? `The ${item.label} check wasn’t saved${detailOf(result.value)}.`
                            : 'A comment wasn’t saved.',
      );
    else sent++;
  }
  const left = items.slice(i);
  if (left.length === 0) await store.removeItem(K.outbox);
  else await write(K.outbox, left);
  return { sent, refused, left: left.length };
}

function postParts(
  api: ApiClient,
  jobId: string,
  locationId: string | null,
  lines: { item_id: string; quantity_milli: number }[],
  clientRef: string,
) {
  return api.POST('/stock/jobs/{job}/parts', {
    params: { path: { job: jobId } },
    body: {
      location_id: locationId,
      client_ref: clientRef,
      lines: lines.map((l) => ({ item_id: l.item_id, quantity_milli: l.quantity_milli })),
    } as never,
  });
}

/**
 * Parts used on a job (Sprint 40C): sent now if possible, otherwise queued with the
 * phone's own reference, so sending again later takes them off the van only once.
 */
export async function sendParts(
  api: ApiClient,
  jobId: string,
  locationId: string | null,
  lines: { item_id: string; name: string; quantity_milli: number }[],
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const sent = await reached(() => postParts(api, jobId, locationId, lines, id));
  if (sent.ok) {
    const error = (sent.value.error as { detail?: string } | undefined)?.detail;
    return error ? { queued: false, error } : { queued: false };
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'parts', jobId, locationId, lines, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

function postTrip(api: ApiClient, assetId: string, trip: TripDraft, clientRef: string) {
  return api.POST('/assets/{asset}/trips', {
    params: { path: { asset: assetId } },
    body: { ...trip, client_ref: clientRef } as never,
  });
}

/**
 * Logs a trip now, or keeps it for when there's signal. The phone's own id
 * goes with it, so a resend after a lost reply still makes one trip.
 */
export async function sendTrip(
  api: ApiClient,
  assetId: string,
  label: string,
  trip: TripDraft,
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const sent = await reached(() => postTrip(api, assetId, trip, id));
  if (sent.ok) {
    const error = (sent.value.error as { detail?: string } | undefined)?.detail;
    return error ? { queued: false, error } : { queued: false };
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'trip', assetId, label, trip, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

/** Trips still waiting on this phone for a vehicle, so the odometer carries on from the last one. */
export async function waitingTrips(assetId: string): Promise<TripDraft[]> {
  return (await outbox()).flatMap((i) =>
    i.kind === 'trip' && i.assetId === assetId ? [i.trip] : [],
  );
}

function postStep(
  api: ApiClient,
  visitId: string,
  step: VisitStep,
  outcome: string | null,
  at: string,
) {
  return api.POST('/visits/{visit}/step', {
    params: { path: { visit: visitId } },
    body: { step, outcome, at } as never,
  });
}

function postReport(api: ApiClient, visitId: string, clientRef: string, report: CardDraft) {
  return api.POST(
    `/visits/${visitId}/report` as never,
    {
      body: reportForm(clientRef, report) as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never,
  );
}

/** ": the server's reason", for telling the technician why something they did offline wasn't kept. */
function detailOf(value: unknown): string {
  const d = (value as { error?: { detail?: string } }).error?.detail;
  return d ? `: ${d.replace(/\.$/, '')}` : '';
}

function problemOf(value: unknown): string | undefined {
  const r = value as {
    response?: { ok: boolean; status: number };
    error?: { detail?: string; errors?: Record<string, string[]> };
  };
  if (r.response && !r.response.ok && r.response.status < 500)
    return (
      Object.values(r.error?.errors ?? {})[0]?.[0] ??
      r.error?.detail ??
      'That wasn’t saved. Try again.'
    );
  if (r.error && !r.response) return Object.values(r.error.errors ?? {})[0]?.[0] ?? r.error.detail;
  return undefined;
}

/**
 * A step on a visit, now or when there's signal. The phone's time goes with it, so a step sent
 * later still shows when it happened. Steps for a visit wait behind anything already waiting for it.
 */
export async function sendStep(
  api: ApiClient,
  visitId: string,
  label: string,
  step: VisitStep,
  outcome: string | null = null,
): Promise<{ queued: boolean; error?: string }> {
  const at = new Date().toISOString();
  const id = newId();
  const waiting = (await outbox()).some(
    (i) => (i.kind === 'visit_step' || i.kind === 'visit_report') && i.visitId === visitId,
  );
  if (!waiting) {
    const sent = await reached(() => postStep(api, visitId, step, outcome, at));
    if (sent.ok) {
      const error = problemOf(sent.value);
      return error ? { queued: false, error } : { queued: false };
    }
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'visit_step', visitId, label, step, outcome, at },
  ]);
  return { queued: true };
}

/** The job card, now or when there's signal, with its photos kept on the phone until then. */
export async function sendReport(
  api: ApiClient,
  visitId: string,
  label: string,
  report: CardDraft,
): Promise<{ queued: boolean; error?: string }> {
  const id = newId();
  const waiting = (await outbox()).some(
    (i) => (i.kind === 'visit_step' || i.kind === 'visit_report') && i.visitId === visitId,
  );
  if (!waiting) {
    const sent = await reached(() => postReport(api, visitId, id, report));
    if (sent.ok) {
      const error = problemOf(sent.value);
      return error ? { queued: false, error } : { queued: false };
    }
  }
  await write(K.outbox, [
    ...(await outbox()),
    { id, kind: 'visit_report', visitId, label, report, at: new Date().toISOString() },
  ]);
  return { queued: true };
}

/** What's waiting on this phone for a visit, so its screen shows where it really is. */
export async function waitingForVisit(
  visitId: string,
): Promise<{ steps: VisitStep[]; report: boolean }> {
  const items = (await outbox()).filter(
    (i) => (i.kind === 'visit_step' || i.kind === 'visit_report') && i.visitId === visitId,
  );
  return {
    steps: items.flatMap((i) => (i.kind === 'visit_step' ? [i.step] : [])),
    report: items.some((i) => i.kind === 'visit_report'),
  };
}

/**
 * My visits for a day: fresh when online (and saved, with each open visit's job card, so the
 * day opens and the cards can be filled in with no signal), otherwise the last saved copy.
 */
export async function visitsOffline(
  api: ApiClient,
  date: string,
): Promise<{ visits: MyVisit[]; offline: boolean; savedAt: string | null }> {
  const result = await reached(() => api.GET(`/field/my-visits?date=${date}` as never));
  const fresh = result.ok
    ? (result.value as { data?: { data?: MyVisit[] } }).data?.data
    : undefined;
  if (fresh) {
    const savedAt = new Date().toISOString();
    await write(K.visits(date), { visits: fresh, savedAt });
    for (const v of fresh
      .filter((x) => x.status !== 'done' && x.status !== 'not_done')
      .slice(0, 20)) {
      const card = await reached(() => api.GET(`/visits/${v.id}/card` as never));
      const data = card.ok
        ? (card.value as { data?: { data?: { card: Card } } }).data?.data
        : undefined;
      if (!data) break;
      await write(K.card(v.id), data.card);
    }
    return { visits: fresh, offline: false, savedAt };
  }
  const saved = await read<{ visits: MyVisit[]; savedAt: string }>(K.visits(date));
  return { visits: saved?.visits ?? [], offline: true, savedAt: saved?.savedAt ?? null };
}

/** A visit's job card: fresh when online, otherwise the copy saved with the day. */
export async function cardOffline(
  api: ApiClient,
  visitId: string,
): Promise<{ card: Card | null; sent: boolean }> {
  const result = await reached(() => api.GET(`/visits/${visitId}/card` as never));
  const data = result.ok
    ? (result.value as { data?: { data?: { card: Card; report: unknown } } }).data?.data
    : undefined;
  if (data) {
    await write(K.card(visitId), data.card);
    return { card: data.card, sent: data.report !== null };
  }
  return { card: await read<Card>(K.card(visitId)), sent: false };
}

/** How many changes are waiting on this phone to be sent. */
export async function waitingCount(): Promise<number> {
  return (await outbox()).length;
}

/** Forget everything saved for offline use (on sign-out): jobs and anything not yet sent. */
export async function forgetOffline(): Promise<void> {
  const keys = (await store.getAllKeys()).filter(
    (k) =>
      k.startsWith('uwh.job') ||
      k.startsWith('uwh.inspection.') ||
      k.startsWith('uwh.visits.') ||
      k.startsWith('uwh.visit-card.') ||
      k === 'uwh.run.today' ||
      k === K.outbox,
  );
  await Promise.all(keys.map((k) => store.removeItem(k)));
}

/** A check that's due (Sprint 44A), as the phone keeps it. */
export interface DueCheck {
  id: string;
  company_id: string;
  name: string;
  place: string | null;
  every: string;
  items: {
    key: string;
    label: string;
    type: 'yes_no' | 'number' | 'text';
    min?: number | null;
    max?: number | null;
    unit?: string | null;
    photo?: boolean;
  }[];
  owner: string | null;
  late: boolean;
  until: string;
}

/** Today's checks: fresh when online (and saved), otherwise the last saved copy without the ones already done here. */
export async function checksOffline(
  api: ApiClient,
  companyId: string,
): Promise<{ checks: DueCheck[]; offline: boolean }> {
  const result = await reached(() => api.GET(`/compliance/due?company_id=${companyId}` as never));
  const fresh = result.ok
    ? (result.value as { data?: { data?: DueCheck[] } }).data?.data
    : undefined;
  const waiting = new Set(
    (await outbox()).flatMap((i) => (i.kind === 'check' ? [i.checklistId] : [])),
  );
  if (fresh) {
    await write(K.checks(companyId), fresh);
    return { checks: fresh.filter((c) => !waiting.has(c.id)), offline: false };
  }
  const saved = (await read<DueCheck[]>(K.checks(companyId))) ?? [];
  return { checks: saved.filter((c) => !waiting.has(c.id)), offline: true };
}

async function postCheck(
  api: ApiClient,
  checklistId: string,
  companyId: string,
  id: string,
  d: CheckDraft,
) {
  const answers: Record<
    string,
    { answer: string | number | null; note: string | null; photo: string | null }
  > = {};
  for (const [key, a] of Object.entries(d.answers)) {
    let photo: string | null = null;
    if (a.photo) {
      const form = new FormData();
      form.append('company_id', companyId);
      form.append('file', a.photo as unknown as Blob);
      const up = await api.POST(
        '/compliance/photos' as never,
        { body: form as never, bodySerializer: (b: unknown) => b as FormData } as never,
      );
      const r = up as {
        response?: { ok: boolean; status: number };
        data?: { data?: { photo: string } };
      };
      if (!r.response?.ok) return up; // the server's answer decides: retry later or report
      photo = r.data?.data?.photo ?? null;
    }
    answers[key] = { answer: a.answer, note: a.note, photo };
  }
  return api.POST(
    `/compliance/checklists/${checklistId}/runs` as never,
    { body: { answers, client_ref: id } as never } as never,
  );
}

/** Saves a check: sent now with signal, otherwise kept (with its photos) and sent once by `flush`. */
export async function saveCheck(
  api: ApiClient,
  check: { id: string; company_id: string; name: string },
  draft: CheckDraft,
): Promise<{ queued: boolean; failed?: number; error?: string }> {
  const id = newId();
  const sent = await reached(() => postCheck(api, check.id, check.company_id, id, draft));
  if (sent.ok) {
    const r = sent.value as {
      response?: { ok: boolean; status: number };
      data?: { data?: { failed?: number } };
      error?: { detail?: string; errors?: Record<string, string[]> };
    };
    if (r.response && !r.response.ok && r.response.status < 500) {
      return {
        queued: false,
        error:
          Object.values(r.error?.errors ?? {})[0]?.[0] ??
          r.error?.detail ??
          'That wasn’t saved. Try again.',
      };
    }
    if (!r.response || r.response.ok) return { queued: false, failed: r.data?.data?.failed ?? 0 };
  }
  await write(K.outbox, [
    ...(await outbox()),
    {
      id,
      kind: 'check',
      checklistId: check.id,
      companyId: check.company_id,
      label: check.name,
      check: draft,
      at: new Date().toISOString(),
    },
  ]);
  return { queued: true };
}
