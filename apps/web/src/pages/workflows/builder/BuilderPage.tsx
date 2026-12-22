import {
  useCallback,
  useEffect,
  useMemo,
  useReducer,
  useRef,
  useState,
  type DragEvent,
  type PointerEvent as ReactPointerEvent,
} from 'react';
import { Link, useLocation, useParams } from 'react-router';
import { DescribeCard } from '../DescribeCard';
import { ConditionFieldsContext } from './fieldsContext';
import { conditionFields } from './steps';
import { useJobTypes } from '../../../lib/jobs';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button } from '../../../components/ui';
import { api, unwrap } from '../../../lib/api';
import { useCompanies } from '../../../lib/branding-context';
import { useSubmit } from '../../../lib/forms';
import { getJson } from '../../../lib/jobs';
import {
  describe,
  ordered,
  type Definition,
  type StepType,
  type TraceLine,
  type WorkflowDetail,
} from '../../../lib/workflows';
import { FormMessage } from '../../auth/AuthLayout';
import { RunPicture } from '../RunPicture';
import {
  links,
  newStep,
  nextId,
  palette,
  removeStep,
  typeLabel,
  withLayout,
  type PlacedStep,
} from './steps';
import { StepSettings } from './StepSettings';

type Def = { steps: PlacedStep[] };
interface History {
  past: Def[];
  present: Def;
  future: Def[];
}
type Action =
  | { type: 'load'; def: Def }
  | { type: 'change'; def: Def }
  | { type: 'move'; def: Def }
  | { type: 'checkpoint' }
  | { type: 'undo' }
  | { type: 'redo' };

/** Undo history: every change is a step back; moving a box is one step however far it travels. */
function history(state: History, action: Action): History {
  switch (action.type) {
    case 'load':
      return { past: [], present: action.def, future: [] };
    case 'change':
      return { past: [...state.past, state.present].slice(-100), present: action.def, future: [] };
    case 'checkpoint':
      return {
        past: [...state.past, state.present].slice(-100),
        present: state.present,
        future: [],
      };
    case 'move':
      return { ...state, present: action.def };
    case 'undo':
      return state.past.length
        ? {
            past: state.past.slice(0, -1),
            present: state.past[state.past.length - 1]!,
            future: [state.present, ...state.future],
          }
        : state;
    case 'redo':
      return state.future.length
        ? {
            past: [...state.past, state.present],
            present: state.future[0]!,
            future: state.future.slice(1),
          }
        : state;
  }
}

const W = 240;
const H = 92;

/** The visual workflow builder: drag steps from the palette, connect them, set them up, test, switch on. */
export function BuilderPage() {
  const { id = '' } = useParams();
  const location = useLocation();
  const drafted = (location.state as { drafted?: string; at?: number } | null) ?? null;
  const [askOpen, setAskOpen] = useState(false);
  const queryClient = useQueryClient();
  const companies = useCompanies();
  const form = useSubmit();
  const wf = useQuery({
    queryKey: ['workflow', id],
    queryFn: async () => (await getJson<{ data: WorkflowDetail }>(`workflows/${id}`)).data,
  });
  const [state, dispatch] = useReducer(history, { past: [], present: { steps: [] }, future: [] });
  const [selected, setSelected] = useState<string | null>(null);
  const [connecting, setConnecting] = useState<{ from: string; key: string } | null>(null);
  const [panel, setPanel] = useState<'step' | 'test' | 'versions' | 'suggest'>('step');
  const [saved, setSaved] = useState(true);
  const [trace, setTrace] = useState<{ starts: boolean; trace: TraceLine[] } | null>(null);
  const canvas = useRef<HTMLDivElement>(null);
  const loadedFor = useRef<string | null>(null);
  const w = wf.data;
  const def = state.present;
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  const canEdit = !!w?.can?.manage;
  const canLock = !!w?.can?.lock;
  const types = useJobTypes(w?.company_id ?? companies.data?.data[0]?.id);
  const fieldChoices = useMemo(() => {
    const extra = new Map<string, string>();
    for (const t of types.data ?? [])
      for (const f of t.fields ?? [])
        extra.set(`job.custom.${f.key}`, f.type === 'money' ? `${f.label} (rand)` : f.label);
    return [
      ...conditionFields.filter((f) => !extra.has(f.value)),
      ...[...extra].map(([value, label]) => ({ value, label })),
    ];
  }, [types.data]);

  useEffect(() => {
    if (!w || loadedFor.current === w.id) return;
    loadedFor.current = w.id;
    dispatch({
      type: 'load',
      def: withLayout(w.draft?.definition ?? w.active?.definition ?? { steps: [] }),
    });
  }, [w]);

  // A new draft from Claude (first draft or "ask for a change") reloads the canvas from the server.
  const draftedAt = drafted?.at;
  useEffect(() => {
    if (!draftedAt) return;
    loadedFor.current = null;
    void queryClient.invalidateQueries({ queryKey: ['workflow', id] });
  }, [draftedAt, id, queryClient]);

  const change = useCallback((next: Def) => {
    dispatch({ type: 'change', def: next });
    setSaved(false);
  }, []);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (
        !(e.ctrlKey || e.metaKey) ||
        e.key.toLowerCase() !== 'z' ||
        (e.target as HTMLElement).closest('input,textarea,select')
      )
        return;
      e.preventDefault();
      dispatch({ type: e.shiftKey ? 'redo' : 'undo' });
      setSaved(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  function add(type: StepType, x?: number, y?: number) {
    const sid = nextId(def, type);
    const maxY = Math.max(0, ...def.steps.map((s) => s.ui?.y ?? 0));
    change({ steps: [...def.steps, newStep(type, sid, x ?? 340, y ?? maxY + 160)] });
    setSelected(sid);
    setPanel('step');
  }

  function onDrop(e: DragEvent<HTMLDivElement>) {
    e.preventDefault();
    const type = e.dataTransfer.getData('application/x-uwh-step') as StepType;
    const rect = canvas.current?.getBoundingClientRect();
    if (!type || !rect) return;
    add(
      type,
      Math.max(0, e.clientX - rect.left + (canvas.current?.scrollLeft ?? 0) - W / 2),
      Math.max(0, e.clientY - rect.top + (canvas.current?.scrollTop ?? 0) - 20),
    );
  }

  function startDrag(e: ReactPointerEvent, sid: string) {
    if ((e.target as HTMLElement).closest('button')) return;
    const step = def.steps.find((s) => s.id === sid);
    if (!step?.ui) return;
    const start = { x: e.clientX, y: e.clientY, ox: step.ui.x, oy: step.ui.y };
    let moved = false;
    const base = def;
    const move = (ev: PointerEvent) => {
      if (!moved) dispatch({ type: 'checkpoint' });
      moved = true;
      const x = Math.max(0, start.ox + ev.clientX - start.x);
      const y = Math.max(0, start.oy + ev.clientY - start.y);
      dispatch({
        type: 'move',
        def: { steps: base.steps.map((s) => (s.id === sid ? { ...s, ui: { x, y } } : s)) },
      });
    };
    const up = () => {
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', up);
      if (moved) setSaved(false);
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
  }

  function clickNode(sid: string) {
    if (connecting && connecting.from !== sid) {
      const target = def.steps.find((s) => s.id === sid);
      if (target && target.type !== 'trigger') {
        change({
          steps: def.steps.map((s) =>
            s.id === connecting.from ? { ...s, [connecting.key]: sid } : s,
          ),
        });
      }
      setConnecting(null);
      return;
    }
    setSelected(sid);
    setPanel('step');
  }

  async function save() {
    const ok = await form.run(async () =>
      unwrap(
        await api.PUT('/workflows/{workflow}/draft', {
          params: { path: { workflow: id } },
          body: { definition: def } as never,
        }),
      ),
    );
    if (ok) {
      setSaved(true);
      void queryClient.invalidateQueries({ queryKey: ['workflow', id] });
    }
    return !!ok;
  }

  async function publish() {
    if (!saved && !(await save())) return;
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/workflows/{workflow}/publish', {
            params: { path: { workflow: id } },
            body: {} as never,
          }),
        ),
      )
    ) {
      void queryClient.invalidateQueries({ queryKey: ['workflow', id] });
    }
  }

  async function test(sample: Record<string, unknown>) {
    if (canEdit && !saved && !(await save())) return;
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/workflows/{workflow}/test', {
          params: { path: { workflow: id } },
          body: { version: w?.draft || !saved ? 'draft' : 'active', ...sample } as never,
        }),
      ),
    );
    if (r) setTrace((r as { data: { starts: boolean; trace: TraceLine[] } }).data);
  }

  async function suggest(note: string) {
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/workflows/{workflow}/suggestions', {
          params: { path: { workflow: id } },
          body: { definition: def, note } as never,
        }),
      ),
    );
    if (ok) {
      setSaved(true);
      setPanel('step');
    }
  }

  async function restore(number: number) {
    if (
      await form.run(async () =>
        unwrap(
          await api.POST('/workflows/{workflow}/restore', {
            params: { path: { workflow: id } },
            body: { version: number } as never,
          }),
        ),
      )
    ) {
      loadedFor.current = null;
      void queryClient.invalidateQueries({ queryKey: ['workflow', id] });
    }
  }

  if (!w) return <p className="text-text-muted">Loading…</p>;
  const byId = new Map(def.steps.map((s) => [s.id, s]));
  const sel = selected ? byId.get(selected) : undefined;
  const width = Math.max(900, ...def.steps.map((s) => (s.ui?.x ?? 0) + W + 80));
  const height = Math.max(640, ...def.steps.map((s) => (s.ui?.y ?? 0) + H + 120));

  return (
    <ConditionFieldsContext.Provider value={fieldChoices}>
      <div className="flex h-[calc(100vh-5rem)] flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <Link to={`/workflows/${id}`} className="text-sm underline">
              ← {w.name}
            </Link>
            <h1 className="text-xl font-bold">Builder</h1>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="ghost"
              onClick={() => dispatch({ type: 'undo' })}
              disabled={!state.past.length}
              aria-keyshortcuts="Control+Z"
            >
              Undo
            </Button>
            <Button
              variant="ghost"
              onClick={() => dispatch({ type: 'redo' })}
              disabled={!state.future.length}
              aria-keyshortcuts="Control+Shift+Z"
            >
              Redo
            </Button>
            <Button variant="secondary" onClick={() => setPanel('test')}>
              Test
            </Button>
            <Button variant="secondary" onClick={() => setPanel('versions')}>
              Versions
            </Button>
            {canEdit ? (
              <Button
                variant="secondary"
                onClick={() => void save()}
                disabled={saved}
                loading={form.busy}
              >
                {saved ? 'Saved' : 'Save draft'}
              </Button>
            ) : null}
            {w.can?.publish ? (
              <Button
                onClick={() => void publish()}
                disabled={saved && !w.draft}
                loading={form.busy}
              >
                Switch on
              </Button>
            ) : w.can?.suggest ? (
              <Button onClick={() => setPanel('suggest')}>Suggest this change</Button>
            ) : null}
          </div>
        </div>
        {drafted?.drafted !== undefined ? (
          <div role="status" className="rounded-md border border-brand bg-surface p-3 text-sm">
            <p className="font-semibold">
              Drafted from your words. Check every step, test it, then switch it on.
            </p>
            <p className="text-text-muted">“{drafted.drafted}”</p>
          </div>
        ) : null}
        {canEdit ? (
          askOpen ? (
            <DescribeCard workflowId={id} companyId={w.company_id ?? undefined} compact />
          ) : (
            <button
              type="button"
              className="self-start text-sm underline"
              onClick={() => setAskOpen(true)}
            >
              Ask Claude for a change
            </button>
          )
        ) : null}
        <FormMessage message={form.message} />
        {connecting ? (
          <p role="status" className="rounded-md bg-amber-50 p-2 text-sm">
            Click the step it should go to.{' '}
            <button className="underline" onClick={() => setConnecting(null)}>
              Cancel
            </button>
          </p>
        ) : null}

        <div className="grid min-h-0 flex-1 grid-cols-[160px_1fr_320px] gap-3">
          <aside aria-label="Steps you can add" className="flex flex-col gap-2 overflow-auto">
            <p className="text-xs font-semibold uppercase text-text-muted">Drag onto the canvas</p>
            {palette.map((p) => (
              <button
                key={p.type}
                type="button"
                draggable={canEdit || !!w.can?.suggest}
                disabled={!canEdit && !w.can?.suggest}
                onDragStart={(e) => e.dataTransfer.setData('application/x-uwh-step', p.type)}
                onClick={() => add(p.type)}
                className="flex cursor-grab flex-col rounded-md border border-border bg-surface p-2 text-left text-sm hover:border-brand"
                title="Drag onto the canvas, or click to add"
              >
                <span className="font-semibold">{p.label}</span>
                <span className="text-xs text-text-muted">{p.hint}</span>
              </button>
            ))}
          </aside>

          <div
            ref={canvas}
            aria-label="Workflow canvas"
            className="relative overflow-auto rounded-lg border border-border bg-[radial-gradient(circle,_#cbd5e1_1px,_transparent_1px)] [background-size:20px_20px]"
            onDragOver={(e) => e.preventDefault()}
            onDrop={onDrop}
          >
            <svg
              width={width}
              height={height}
              className="pointer-events-none absolute left-0 top-0"
              aria-hidden
            >
              <defs>
                <marker
                  id="arrow"
                  markerWidth="10"
                  markerHeight="10"
                  refX="8"
                  refY="5"
                  orient="auto"
                >
                  <path d="M0,0 L10,5 L0,10 z" fill="#64748b" />
                </marker>
              </defs>
              {def.steps.flatMap((s) =>
                links[s.type].map((l, i) => {
                  const to = s[l.key] ? byId.get(s[l.key] as string) : undefined;
                  if (!to?.ui || !s.ui) return null;
                  const fx =
                    s.ui.x + (links[s.type].length > 1 ? (i === 0 ? W * 0.3 : W * 0.7) : W / 2);
                  const fy = s.ui.y + H;
                  const tx = to.ui.x + W / 2;
                  const ty = to.ui.y;
                  const mid = (fy + ty) / 2;
                  return (
                    <g key={`${s.id}-${l.key}`}>
                      <path
                        d={`M${fx},${fy} C${fx},${mid} ${tx},${mid} ${tx},${ty - 6}`}
                        fill="none"
                        stroke="#64748b"
                        strokeWidth="2"
                        markerEnd="url(#arrow)"
                      />
                      {links[s.type].length > 1 ? (
                        <text x={(fx + tx) / 2 + 4} y={mid - 4} fontSize="12" fill="#334155">
                          {l.label.replace('If ', '')}
                        </text>
                      ) : null}
                    </g>
                  );
                }),
              )}
            </svg>
            <div style={{ width, height }} className="relative">
              {def.steps.map((s) => (
                <div
                  key={s.id}
                  role="button"
                  tabIndex={0}
                  aria-pressed={selected === s.id}
                  aria-label={`${typeLabel[s.type]}: ${describe(s, names)}`}
                  onPointerDown={(e) => startDrag(e, s.id)}
                  onClick={() => clickNode(s.id)}
                  onKeyDown={(e) => (e.key === 'Enter' || e.key === ' ') && clickNode(s.id)}
                  style={{ left: s.ui?.x ?? 0, top: s.ui?.y ?? 0, width: W, minHeight: H }}
                  className={`absolute flex cursor-move select-none flex-col gap-1 rounded-lg border-2 bg-surface p-2 text-xs shadow-sm ${
                    selected === s.id
                      ? 'border-brand'
                      : s.type === 'trigger'
                        ? 'border-slate-400'
                        : 'border-border'
                  } ${connecting && connecting.from !== s.id && s.type !== 'trigger' ? 'ring-2 ring-amber-300' : ''}`}
                >
                  <span className="flex items-center justify-between font-semibold uppercase tracking-wide text-text-muted">
                    {typeLabel[s.type]} {s.locked ? <span title="Group rule">🔒</span> : null}
                  </span>
                  <span className="line-clamp-3 text-sm">{describe(s, names)}</span>
                  <span className="mt-auto flex gap-1">
                    {links[s.type].map((l) => (
                      <button
                        key={l.key}
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          setConnecting({ from: s.id, key: l.key });
                        }}
                        className="rounded border border-border px-1.5 py-0.5 text-[11px] hover:border-brand"
                        title={`Connect “${l.label}” to another step`}
                      >
                        {l.label} →
                      </button>
                    ))}
                  </span>
                </div>
              ))}
            </div>
          </div>

          <aside className="flex min-h-0 flex-col gap-3 overflow-auto rounded-lg border border-border bg-surface p-3">
            {panel === 'step' && sel ? (
              <StepSettings
                step={sel}
                steps={def.steps}
                companies={(companies.data?.data ?? []).map((c) => ({ id: c.id, name: c.name }))}
                canLock={canLock}
                onChange={(next) =>
                  change({ steps: def.steps.map((s) => (s.id === next.id ? next : s)) })
                }
                onDelete={() => {
                  change(removeStep(def as Definition, sel.id) as Def);
                  setSelected(null);
                }}
              />
            ) : null}
            {panel === 'step' && !sel ? (
              <p className="text-sm text-text-muted">
                Click a step to set it up. Drag steps from the left to add them.
              </p>
            ) : null}
            {panel === 'test' ? (
              <TestPanel onRun={(s) => void test(s)} trace={trace} busy={form.busy} />
            ) : null}
            {panel === 'versions' ? (
              <div className="flex flex-col gap-2 text-sm">
                <h2 className="text-base font-semibold">Versions</h2>
                {w.versions.map((v) => (
                  <div key={v.id} className="flex items-center justify-between gap-2">
                    <span>
                      Version {v.number}
                      {v.id === w.active?.id ? ' (on)' : ''} · {v.published_by}
                    </span>
                    {canEdit ? (
                      <button className="underline" onClick={() => void restore(v.number ?? 0)}>
                        Restore as draft
                      </button>
                    ) : null}
                  </div>
                ))}
                {w.versions.length === 0 ? (
                  <p className="text-text-muted">Not switched on yet.</p>
                ) : null}
              </div>
            ) : null}
            {panel === 'suggest' ? (
              <SuggestPanel onSend={(note) => void suggest(note)} busy={form.busy} />
            ) : null}
            <div className="mt-auto border-t border-border pt-3">
              <h2 className="mb-1 text-sm font-semibold">In plain words</h2>
              <ol className="flex flex-col gap-1 text-xs">
                {ordered(def).map(({ step, depth, via }) => (
                  <li key={step.id} style={{ marginLeft: depth * 12 }}>
                    {via ? <strong>{via}: </strong> : null}
                    {describe(step, names)}
                  </li>
                ))}
              </ol>
            </div>
          </aside>
        </div>
      </div>
    </ConditionFieldsContext.Provider>
  );
}

function TestPanel({
  onRun,
  trace,
  busy,
}: {
  onRun: (sample: Record<string, unknown>) => void;
  trace: { starts: boolean; trace: TraceLine[] } | null;
  busy: boolean;
}) {
  return (
    <form
      className="flex flex-col gap-2 text-sm"
      onSubmit={(e) => {
        e.preventDefault();
        const d = new FormData(e.currentTarget);
        const amount = String(d.get('amount') ?? '').replace(/[^\d.]/g, '');
        onRun({
          job: {
            priority: String(d.get('priority')),
            source: String(d.get('source')) || null,
            custom: amount ? { quote_amount: Number(amount) } : {},
          },
          event: { to: String(d.get('to')) || undefined },
          assume: { approval: String(d.get('approval')), still_open: true },
        });
      }}
    >
      <h2 className="text-base font-semibold">Test with a sample job</h2>
      <label className="flex flex-col gap-1">
        Priority
        <select
          name="priority"
          defaultValue="urgent"
          className="min-h-10 rounded-md border border-border px-2"
        >
          {['urgent', 'high', 'normal', 'low'].map((p) => (
            <option key={p}>{p}</option>
          ))}
        </select>
      </label>
      <label className="flex flex-col gap-1">
        Came in
        <select name="source" className="min-h-10 rounded-md border border-border px-2">
          <option value="">Made in the app</option>
          <option value="inbox">By email or WhatsApp</option>
        </select>
      </label>
      <label className="flex flex-col gap-1">
        Quote amount (rand)
        <input
          name="amount"
          inputMode="decimal"
          className="min-h-10 rounded-md border border-border px-2"
          placeholder="185000"
        />
      </label>
      <label className="flex flex-col gap-1">
        New status (status triggers)
        <input
          name="to"
          className="min-h-10 rounded-md border border-border px-2"
          placeholder="waiting"
        />
      </label>
      <label className="flex flex-col gap-1">
        Approvals are
        <select name="approval" className="min-h-10 rounded-md border border-border px-2">
          <option value="approved">Approved</option>
          <option value="rejected">Not approved</option>
        </select>
      </label>
      <Button type="submit" variant="secondary" loading={busy}>
        Run test
      </Button>
      {trace ? (
        <div role="status" className="rounded-md border border-border p-2">
          <p className="mb-1 font-semibold">
            {trace.starts ? 'This would happen:' : 'It wouldn’t start.'}
          </p>
          <RunPicture lines={trace.trace} />
        </div>
      ) : null}
    </form>
  );
}

function SuggestPanel({ onSend, busy }: { onSend: (note: string) => void; busy: boolean }) {
  return (
    <form
      className="flex flex-col gap-2 text-sm"
      onSubmit={(e) => {
        e.preventDefault();
        onSend(String(new FormData(e.currentTarget).get('note') ?? ''));
      }}
    >
      <h2 className="text-base font-semibold">Suggest this change</h2>
      <p className="text-text-muted">
        An admin gets your suggestion with the steps as you’ve drawn them, tests it and switches it
        on.
      </p>
      <label htmlFor="suggest-note" className="font-semibold">
        What should change, and why?
      </label>
      <textarea
        id="suggest-note"
        name="note"
        required
        rows={4}
        className="rounded-md border border-border p-2"
      />
      <Button type="submit" loading={busy}>
        Send suggestion
      </Button>
    </form>
  );
}
