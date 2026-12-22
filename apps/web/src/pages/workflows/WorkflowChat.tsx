import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { FlaskConical, Mic, Power, Send, Sparkles, Square, Wrench } from 'lucide-react';
import { Button } from '../../components/ui';
import { api, useMe } from '../../lib/api';
import { useCompanies } from '../../lib/branding-context';
import { draftFromText, draftFromVoice, type DraftResult } from '../../lib/drafts';
import { getJson } from '../../lib/jobs';
import { companiesWhere } from '../../lib/permissions';
import { useRecorder } from '../../lib/useRecorder';
import type { Definition, TraceLine, WorkflowDetail } from '../../lib/workflows';
import { blankDefinition, changes, type Change } from './simple/flow';
import { SimpleFlow } from './simple/SimpleFlow';

interface Bubble {
  from: 'you' | 'claude';
  text: string;
  changes?: Change[];
  summary?: string | null;
}

const starters = [
  'When an urgent job comes in, give it to the least busy technician and tell the client we’re on it.',
  'If a quote is over R100 000, ask for approval before it goes to the client.',
  'If a job is still open after 4 working hours, tell the supervisor.',
  'When a job is done, thank the client and ask the owner to send the invoice.',
];

function problem(e: unknown): { code?: string; detail: string } {
  const p = e as { type?: string; code?: string; detail?: string } | undefined;
  return {
    code: p?.code ?? p?.type?.split('/').pop(),
    detail: p?.detail ?? 'That didn’t work. Please try again.',
  };
}

/**
 * Build a workflow by chatting (Sprint 20C): say or type what should happen,
 * watch the steps appear on the right, ask for changes in your own words,
 * fix any blank by clicking it, try it, then switch it on. Nothing runs until
 * a person switches it on (ADR-0011).
 */
export function WorkflowChat() {
  const { id } = useParams();
  const me = useMe();
  const navigate = useNavigate();
  const location = useLocation();
  const queryClient = useQueryClient();
  const companies = useCompanies();
  const names = Object.fromEntries((companies.data?.data ?? []).map((c) => [c.id, c.name]));
  const companyId = companiesWhere(me.data, 'workflows.workflow.manage')[0];
  const [text, setText] = useState(
    () => (location.state as { prompt?: string } | null)?.prompt ?? '',
  );
  const [bubbles, setBubbles] = useState<Bubble[]>([
    {
      from: 'claude',
      text: 'Tell me what should happen, in your own words. I’ll draft the steps on the right. You can change anything by asking me, or by clicking it. Nothing runs until you switch it on.',
    },
  ]);
  const [busy, setBusy] = useState(false);
  const [noAi, setNoAi] = useState(false);
  const [highlight, setHighlight] = useState<Set<string>>(new Set());
  const [tried, setTried] = useState<{
    starts: boolean;
    status: string;
    trace: TraceLine[];
  } | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [notice, setNotice] = useState<string>();
  const end = useRef<HTMLDivElement>(null);

  const wf = useQuery({
    queryKey: ['workflow', id],
    queryFn: async () => (await getJson<{ data: WorkflowDetail }>(`workflows/${id}`)).data,
    enabled: Boolean(id),
  });
  const w = wf.data;
  const definition: Definition | null = w
    ? (w.draft?.definition ?? w.active?.definition ?? null)
    : null;

  // Effects must return nothing: newer browsers return a promise from smooth scrolling.
  useEffect(() => {
    end.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' });
  }, [bubbles]);

  // Arrived with words from the workflows page: draft them straight away.
  const sentPrompt = useRef(false);
  useEffect(() => {
    const prompt = (location.state as { prompt?: string } | null)?.prompt;
    if (!id && prompt && prompt.trim().length >= 10 && !sentPrompt.current && me.data) {
      sentPrompt.current = true;
      send();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [me.data]);

  async function drafted(run: () => Promise<DraftResult>, said: string) {
    setBusy(true);
    setNotice(undefined);
    setTried(null);
    setBubbles((b) => [...b, { from: 'you', text: said }]);
    try {
      const before = definition;
      const result = await run();
      const after = result.data.draft?.definition ??
        result.data.active?.definition ?? { steps: [] };
      const diff = changes(before, after, names);
      setHighlight(new Set(diff.filter((c) => c.kind !== 'removed').map((c) => c.id)));
      setBubbles((b) => [
        ...b,
        {
          from: 'claude',
          text: before
            ? 'Done. Here’s what changed:'
            : `I drafted “${result.data.name}”. Here’s what it does:`,
          changes: before ? diff : undefined,
          summary: before ? null : result.data.draft_summary,
        },
      ]);
      queryClient.setQueryData(['workflow', result.data.id], result.data);
      if (!id) navigate(`/workflows/${result.data.id}/chat`, { replace: true });
    } catch (e) {
      const p = problem(e);
      if (p.code === 'ai-unavailable') {
        setNoAi(true);
        setBubbles((b) => [
          ...b,
          {
            from: 'claude',
            text: `${p.detail} Build it step by step on the right instead: click “+” to add a step and click any blank to change it.`,
          },
        ]);
        if (!id) await startBlank(said);
      } else {
        setBubbles((b) => [...b, { from: 'claude', text: p.detail }]);
      }
    } finally {
      setBusy(false);
    }
  }

  /** Without AI: a new workflow with only its trigger, named from the words typed. */
  async function startBlank(words: string) {
    const created = await api.POST('/workflows', {
      body: { name: words.slice(0, 60) || 'New workflow', company_id: companyId ?? null } as never,
    });
    const made = (created.data as unknown as { data?: WorkflowDetail } | undefined)?.data;
    if (!made) return;
    const saved = await api.PUT('/workflows/{workflow}/draft', {
      params: { path: { workflow: made.id } },
      body: { definition: blankDefinition() } as never,
    });
    const fresh = (saved.data as unknown as { data?: WorkflowDetail } | undefined)?.data;
    if (fresh) queryClient.setQueryData(['workflow', made.id], fresh);
    navigate(`/workflows/${made.id}/chat`, { replace: true });
  }

  function send() {
    const said = text.trim();
    if (said.length < 10) return setNotice('Say a little more: who should do what, and when.');
    setText('');
    void drafted(
      () => draftFromText(said, { companyId: w?.company_id ?? companyId, workflowId: id }),
      said,
    );
  }

  const recorder = useRecorder(
    (audio) =>
      void drafted(
        () => draftFromVoice(audio, { companyId: w?.company_id ?? companyId, workflowId: id }),
        '🎙 Voice note',
      ),
  );

  async function edit(next: Definition) {
    if (!id) return;
    queryClient.setQueryData(['workflow', id], (old: WorkflowDetail | undefined) =>
      old
        ? { ...old, draft: { ...(old.draft ?? { id: 'draft', number: 0 }), definition: next } }
        : old,
    );
    const saved = await api.PUT('/workflows/{workflow}/draft', {
      params: { path: { workflow: id } },
      body: { definition: next } as never,
    });
    if (saved.error) setNotice(problem(saved.error).detail);
    else {
      setNotice(undefined);
      await queryClient.invalidateQueries({ queryKey: ['workflow', id] });
    }
  }

  async function tryIt() {
    if (!id) return;
    const r = await api.POST('/workflows/{workflow}/test', {
      params: { path: { workflow: id } },
      body: {
        version: 'draft',
        job: { title: 'Sample job', priority: 'urgent' },
        assume: { approval: 'approved', still_open: true },
      } as never,
    });
    const data = (
      r.data as unknown as
        { data?: { starts: boolean; status: string; trace: TraceLine[] } } | undefined
    )?.data;
    if (data) setTried(data);
    else setNotice(problem(r.error).detail);
  }

  async function switchOn() {
    if (!id) return;
    const r = await api.POST('/workflows/{workflow}/publish', {
      params: { path: { workflow: id } },
      body: { notes: 'Built by chat' } as never,
    });
    if (r.error) setNotice(problem(r.error).detail);
    else {
      setConfirming(false);
      setBubbles((b) => [
        ...b,
        {
          from: 'claude',
          text: 'It’s on. I’ll run it from now on; you can switch it off or change it any time.',
        },
      ]);
      await queryClient.invalidateQueries({ queryKey: ['workflow', id] });
    }
  }

  return (
    <div className="mx-auto grid max-w-7xl gap-4 lg:h-[calc(100vh-5rem)] lg:grid-cols-[26rem_1fr]">
      <section
        aria-label="Chat"
        className="flex min-h-[28rem] flex-col overflow-hidden rounded-xl border border-border bg-surface"
      >
        <header className="flex items-center gap-2 border-b border-border p-3">
          <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand/10">
            <Sparkles aria-hidden className="h-4 w-4 text-brand" />
          </span>
          <div className="min-w-0 flex-1">
            <h1 className="truncate font-bold">{w?.name ?? 'New workflow'}</h1>
            <p className="text-xs text-text-muted">
              Build it by chatting{noAi ? ' (step by step: AI isn’t on here)' : ''}
            </p>
          </div>
        </header>
        <div className="flex-1 space-y-3 overflow-y-auto p-3" aria-live="polite">
          {bubbles.map((b, i) => (
            <div key={i} className={`flex ${b.from === 'you' ? 'justify-end' : 'justify-start'}`}>
              <div
                className={`max-w-[85%] rounded-2xl px-3 py-2 text-sm ${b.from === 'you' ? 'rounded-br-sm bg-brand text-brand-contrast' : 'rounded-bl-sm bg-background'}`}
              >
                <p>{b.text}</p>
                {b.summary ? (
                  <p className="mt-1 whitespace-pre-line text-text-muted">{b.summary}</p>
                ) : null}
                {b.changes ? (
                  b.changes.length === 0 ? (
                    <p className="mt-1 text-text-muted">Nothing needed changing.</p>
                  ) : (
                    <ul className="mt-1 space-y-1">
                      {b.changes.map((c) => (
                        <li key={c.id + c.kind} className="flex gap-1.5">
                          <span
                            className={`shrink-0 rounded px-1 text-[11px] font-bold ${c.kind === 'added' ? 'bg-green-100 text-green-800' : c.kind === 'removed' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800'}`}
                          >
                            {c.kind === 'added'
                              ? 'Added'
                              : c.kind === 'removed'
                                ? 'Removed'
                                : 'Changed'}
                          </span>
                          <span className={c.kind === 'removed' ? 'line-through' : ''}>
                            {c.text}
                          </span>
                        </li>
                      ))}
                    </ul>
                  )
                ) : null}
              </div>
            </div>
          ))}
          {busy ? (
            <div role="status" className="flex items-center gap-2 text-sm text-text-muted">
              <Sparkles aria-hidden className="h-4 w-4 animate-pulse text-brand" /> Drafting…
            </div>
          ) : null}
          {!definition && !busy ? (
            <div className="flex flex-col gap-2">
              <p className="text-xs font-semibold text-text-muted">Or start from one of these:</p>
              {starters.map((s) => (
                <button
                  key={s}
                  type="button"
                  onClick={() => setText(s)}
                  className="rounded-lg border border-border p-2 text-left text-sm hover:border-brand"
                >
                  {s}
                </button>
              ))}
            </div>
          ) : null}
          <div ref={end} />
        </div>
        <form
          className="border-t border-border p-3"
          onSubmit={(e) => {
            e.preventDefault();
            send();
          }}
        >
          {notice ? (
            <p role="alert" className="mb-2 text-sm text-danger">
              {notice}
            </p>
          ) : null}
          <div className="flex items-end gap-2">
            <textarea
              aria-label={definition ? 'What should change?' : 'What should happen?'}
              rows={2}
              value={text}
              onChange={(e) => setText(e.currentTarget.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                  e.preventDefault();
                  send();
                }
              }}
              placeholder={
                definition
                  ? 'e.g. also tell the client when it’s closed'
                  : 'e.g. When an urgent job comes in…'
              }
              className="min-h-11 flex-1 resize-none rounded-lg border border-border bg-surface p-2 text-sm"
            />
            {recorder.available ? (
              <button
                type="button"
                aria-label={recorder.recording ? 'Stop and draft' : 'Say it'}
                onClick={() => void (recorder.recording ? recorder.stop() : recorder.start())}
                className={`flex h-11 w-11 items-center justify-center rounded-lg border ${recorder.recording ? 'border-danger bg-red-50 text-danger' : 'border-border'}`}
              >
                {recorder.recording ? (
                  <Square aria-hidden className="h-4 w-4" />
                ) : (
                  <Mic aria-hidden className="h-5 w-5" />
                )}
              </button>
            ) : null}
            <button
              type="submit"
              aria-label="Send"
              disabled={busy}
              className="flex h-11 w-11 items-center justify-center rounded-lg bg-brand text-brand-contrast disabled:opacity-50"
            >
              <Send aria-hidden className="h-4 w-4" />
            </button>
          </div>
          <p className="mt-1 text-[11px] text-text-muted">
            Only your words and your company’s terms are sent to the AI, never client details.
          </p>
        </form>
      </section>

      <section
        aria-label="The workflow"
        className="flex min-h-[28rem] flex-col overflow-hidden rounded-xl border border-border bg-background"
      >
        <header className="flex flex-wrap items-center gap-2 border-b border-border bg-surface p-3">
          <h2 className="flex-1 font-semibold">
            {definition ? 'What it does' : 'Your steps appear here'}
          </h2>
          {id ? (
            <>
              <Button
                type="button"
                variant="secondary"
                onClick={() => void tryIt()}
                disabled={!definition}
              >
                <FlaskConical aria-hidden className="h-4 w-4" /> Try it
              </Button>
              {w?.can?.publish ? (
                <Button type="button" onClick={() => setConfirming(true)} disabled={!w?.draft}>
                  <Power aria-hidden className="h-4 w-4" /> Switch on
                </Button>
              ) : null}
              <Link
                to={`/workflows/${id}/builder`}
                className="flex items-center gap-1 px-2 text-sm text-text-muted underline"
              >
                <Wrench aria-hidden className="h-4 w-4" /> Advanced
              </Link>
            </>
          ) : null}
        </header>
        {confirming && w ? (
          <div
            role="dialog"
            aria-label="Switch it on?"
            className="m-3 rounded-lg border border-brand bg-surface p-3 text-sm"
          >
            <p className="font-semibold">Switch on “{w.name}”?</p>
            <p className="mt-1 whitespace-pre-line text-text-muted">{w.draft_summary}</p>
            <div className="mt-2 flex gap-2">
              <Button type="button" onClick={() => void switchOn()}>
                Yes, switch it on
              </Button>
              <Button type="button" variant="ghost" onClick={() => setConfirming(false)}>
                Not yet
              </Button>
            </div>
          </div>
        ) : null}
        {tried ? (
          <div role="status" className="m-3 rounded-lg border border-border bg-surface p-3 text-sm">
            <p className="font-semibold">
              {tried.starts
                ? 'A test run with a sample urgent job:'
                : 'It wouldn’t start for a sample urgent job.'}
            </p>
            <ol className="mt-1 list-decimal pl-5">
              {tried.trace.map((t, i) => (
                <li key={i}>{t.summary}</li>
              ))}
            </ol>
            <p className="mt-1 text-xs text-text-muted">Nothing was sent: this was a test.</p>
          </div>
        ) : null}
        <div className="flex-1 overflow-y-auto p-4">
          {definition ? (
            <SimpleFlow
              definition={definition}
              onChange={w?.can?.manage ? (d) => void edit(d) : undefined}
              companies={names}
              highlight={highlight}
            />
          ) : (
            <div className="flex h-full flex-col items-center justify-center gap-2 text-center text-sm text-text-muted">
              <Sparkles aria-hidden className="h-8 w-8 text-brand" />
              <p>Describe it on the left, or say it with the microphone.</p>
            </div>
          )}
        </div>
      </section>
    </div>
  );
}
