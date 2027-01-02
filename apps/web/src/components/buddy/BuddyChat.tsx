import { useEffect, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Check, Loader2, Mic, Send, Settings2, Sparkles, Square, X } from 'lucide-react';
import { Button } from '../ui';
import { avatarIcons } from './icons';
import { useSubmit } from '../../lib/forms';
import { useAiCredits } from '../../lib/aiCredits';
import { FormMessage } from '../../pages/auth/AuthLayout';
import { useCompanies } from '../../lib/branding-context';
import {
  buddyDecide,
  buddyInfo,
  buddyNickname,
  buddySay,
  buddySettings,
  buddyVoice,
  type BuddyConversation,
  type BuddyInfo,
  type BuddyPlan,
} from '../../lib/buddy';

const starters = [
  'What’s on my plate today?',
  'What’s waiting for my approval?',
  'Ask for leave next Friday',
];

/**
 * Talking to the assistant (Sprint 47B, ADR-0136): type or speak; it looks
 * things up and drafts changes, and nothing changes until you press "Yes, do
 * it". It always shows that it's an AI.
 */
export function BuddyChat({ companyId: startIn }: { companyId?: string }) {
  const queryClient = useQueryClient();
  // Sprint 47B-2: a company's assistant, or the whole group's; it hands over between companies by itself.
  const companies = useCompanies().data?.data ?? [];
  const [scope, setScope] = useState<string | undefined>(startIn);
  const companyId = scope;
  const info = useQuery({
    queryKey: ['buddy', companyId],
    queryFn: () => buddyInfo(companyId),
    retry: false,
  });
  const [conversation, setConversation] = useState<BuddyConversation | null>(null);
  const [text, setText] = useState('');
  const [heard, setHeard] = useState<string>();
  const [setup, setSetup] = useState(false);
  const form = useSubmit();
  const credits = useAiCredits(info.isSuccess);
  const [recording, setRecording] = useState(false);
  const recorder = useRef<MediaRecorder | null>(null);
  const chunks = useRef<Blob[]>([]);
  const bottom = useRef<HTMLDivElement>(null);
  const canRecord =
    typeof window !== 'undefined' && 'MediaRecorder' in window && !!navigator.mediaDevices;
  const persona = info.data?.persona;
  const Avatar = avatarIcons[persona?.avatar ?? 'sparkles'] ?? Sparkles;
  const called = persona?.nickname ?? persona?.name ?? 'Buddy';

  useEffect(() => {
    bottom.current?.scrollIntoView?.({ block: 'end' });
  }, [conversation?.messages.length]);

  async function send(words: string) {
    const said = words.trim();
    if (!said) return;
    setText('');
    setHeard(undefined);
    const c = await form.run(() => buddySay(said, conversation?.id ?? null, companyId));
    void queryClient.invalidateQueries({ queryKey: ['ai-credits'] });
    if (c) {
      setConversation(c);
      setScope(c.company_id ?? undefined);
    }
  }

  async function decide(plan: BuddyPlan, yes: boolean) {
    const c = await form.run(() => buddyDecide(plan.id, yes));
    if (c) {
      setConversation(c);
      // Whatever it changed should show straight away on the page behind.
      if (yes) void queryClient.invalidateQueries();
    }
  }

  async function startRecording() {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    const r = new MediaRecorder(stream);
    chunks.current = [];
    r.ondataavailable = (e) => chunks.current.push(e.data);
    r.onstop = () => {
      stream.getTracks().forEach((t) => t.stop());
      const blob = new Blob(chunks.current, { type: r.mimeType || 'audio/webm' });
      void form
        .run(() => buddyVoice(blob, conversation?.id ?? null, companyId))
        .then((c) => {
          if (c) {
            setHeard(c.heard);
            setConversation(c);
          }
        });
    };
    recorder.current = r;
    r.start();
    setRecording(true);
  }

  function stopRecording() {
    recorder.current?.stop();
    setRecording(false);
  }

  const messages = conversation?.messages ?? [];

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-3 text-sm">
      <div className="flex items-center gap-2">
        <span className="flex h-9 w-9 items-center justify-center rounded-full bg-brand/10 text-brand">
          <Avatar aria-hidden className="h-5 w-5" />
        </span>
        <div className="min-w-0 flex-1">
          <p className="font-semibold">
            {called}{' '}
            <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-slate-700 uppercase dark:bg-slate-800 dark:text-slate-200">
              AI
            </span>
          </p>
          <p className="text-xs text-text-muted">
            Drafts things for you; nothing changes until you say yes.
          </p>
        </div>
        {info.data ? (
          <button
            type="button"
            aria-label="Assistant settings"
            onClick={() => setSetup((v) => !v)}
            className="flex h-9 w-9 items-center justify-center rounded-md hover:bg-slate-100 dark:hover:bg-slate-800"
          >
            <Settings2 aria-hidden className="h-4 w-4" />
          </button>
        ) : null}
      </div>

      {companies.length > 1 ? (
        <label className="flex items-center gap-2 text-xs text-text-muted">
          Working in
          <select
            value={scope ?? ''}
            onChange={(e) => {
              setScope(e.target.value || undefined);
              setConversation(null);
            }}
            className="min-h-8 flex-1 rounded-md border border-border bg-surface px-2 text-sm text-text"
          >
            {companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
            <option value="">The whole group</option>
          </select>
        </label>
      ) : null}
      {setup && info.data ? (
        <BuddySetup info={info.data} companyId={companyId} onDone={() => setSetup(false)} />
      ) : null}

      <div
        role="log"
        aria-label={`Conversation with ${called}`}
        className="flex min-h-24 flex-col gap-2 overflow-y-auto"
      >
        {messages.length === 0 ? (
          <div className="flex flex-col gap-2">
            <p>
              Hi! I’m {persona?.name ?? 'Buddy'}, an AI assistant. Ask me anything about your work,
              or ask me to do something.
            </p>
            <div className="flex flex-wrap gap-1.5">
              {starters.map((s) => (
                <button
                  key={s}
                  type="button"
                  onClick={() => void send(s)}
                  className="rounded-full border border-border px-3 py-1 text-xs hover:bg-slate-50 dark:hover:bg-slate-800"
                >
                  {s}
                </button>
              ))}
            </div>
          </div>
        ) : null}
        {messages.map((m) => (
          <div
            key={m.id}
            className={`flex flex-col gap-1.5 ${m.role === 'person' ? 'items-end' : 'items-start'}`}
          >
            <p
              className={`max-w-[90%] rounded-2xl px-3 py-2 whitespace-pre-wrap ${m.role === 'person' ? 'rounded-br-sm bg-brand text-brand-contrast' : 'rounded-bl-sm bg-slate-100 dark:bg-slate-800'}`}
            >
              {m.text}
            </p>
            {m.role === 'buddy' && m.looked_at.length > 0 ? (
              <p className="text-[11px] text-text-muted">
                Looked at {m.looked_at.length === 1 ? 'one thing' : `${m.looked_at.length} things`}{' '}
                you can see
              </p>
            ) : null}
            {m.plan && m.plan.status === 'waiting' ? (
              <PlanCard
                plan={m.plan}
                busy={form.busy}
                onDecide={(yes) => void decide(m.plan as BuddyPlan, yes)}
              />
            ) : null}
          </div>
        ))}
        {form.busy ? (
          <p className="flex items-center gap-1.5 text-text-muted">
            <Loader2 aria-hidden className="h-4 w-4 animate-spin" /> {called} is thinking…
          </p>
        ) : null}
        <div ref={bottom} />
      </div>

      {heard ? <p className="text-xs text-text-muted">Heard: “{heard}”</p> : null}
      <FormMessage message={form.message} />
      {credits.data && credits.data.left !== null ? (
        <p className="text-xs text-text-muted">
          {credits.data.left === 0 ? (
            <>
              No AI credits left.{' '}
              {credits.data.can_buy ? (
                <Link to="/settings/plan" className="underline">
                  Buy more
                </Link>
              ) : (
                'Ask your owner to buy more.'
              )}
            </>
          ) : (
            `${credits.data.left.toLocaleString('en-ZA')} AI credits left`
          )}
        </p>
      ) : null}
      <form
        className="flex items-end gap-2"
        onSubmit={(e) => {
          e.preventDefault();
          void send(text);
        }}
      >
        <textarea
          aria-label={`Message ${called}`}
          rows={1}
          value={text}
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
              e.preventDefault();
              void send(text);
            }
          }}
          placeholder={`Ask ${called}…`}
          className="min-h-10 flex-1 resize-none rounded-md border border-border bg-surface px-3 py-2"
        />
        {canRecord ? (
          <button
            type="button"
            aria-label={recording ? 'Stop and send' : 'Speak instead'}
            onClick={() => (recording ? stopRecording() : void startRecording())}
            className={`flex h-10 w-10 items-center justify-center rounded-md border ${recording ? 'border-red-500 bg-red-50 text-red-700' : 'border-border'}`}
          >
            {recording ? (
              <Square aria-hidden className="h-4 w-4" />
            ) : (
              <Mic aria-hidden className="h-4 w-4" />
            )}
          </button>
        ) : null}
        <button
          type="submit"
          aria-label="Send"
          disabled={!text.trim() || form.busy}
          className="flex h-10 w-10 items-center justify-center rounded-md bg-brand text-brand-contrast disabled:opacity-50"
        >
          <Send aria-hidden className="h-4 w-4" />
        </button>
      </form>
    </div>
  );
}

/** What it will do, in plain words, with the exact details, and the two choices. */
function PlanCard({
  plan,
  busy,
  onDecide,
}: {
  plan: BuddyPlan;
  busy: boolean;
  onDecide: (yes: boolean) => void;
}) {
  return (
    <section
      aria-label="Waiting for your yes"
      className="w-full rounded-lg border-2 border-brand/40 bg-surface p-3"
    >
      <p className="mb-1.5 text-xs font-semibold tracking-wide text-brand uppercase">
        Waiting for your yes
      </p>
      <ol className="flex flex-col gap-2">
        {plan.steps.map((s, i) => (
          <li key={i} className="flex flex-col">
            <span className="font-semibold">{s.summary}</span>
            <span className="text-xs text-text-muted">{s.label}</span>
            {s.details.length > 0 ? (
              <dl className="mt-1 grid grid-cols-[auto_1fr] gap-x-2 text-xs">
                {s.details.map((d) => (
                  <div key={d.name} className="contents">
                    <dt className="text-text-muted">{d.name}</dt>
                    <dd>{d.value}</dd>
                  </div>
                ))}
              </dl>
            ) : null}
          </li>
        ))}
      </ol>
      <div className="mt-3 flex gap-2">
        <Button loading={busy} onClick={() => onDecide(true)}>
          <Check aria-hidden className="h-4 w-4" /> Yes, do it
        </Button>
        <Button variant="secondary" disabled={busy} onClick={() => onDecide(false)}>
          <X aria-hidden className="h-4 w-4" /> Not now
        </Button>
      </div>
    </section>
  );
}

/** Your nickname for it; and, for admins, its name, picture, tone and language. */
function BuddySetup({
  info,
  companyId,
  onDone,
}: {
  info: BuddyInfo;
  companyId?: string;
  onDone: () => void;
}) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const [nickname, setNickname] = useState(info.persona.nickname ?? '');
  const [name, setName] = useState(info.persona.name);
  const [avatar, setAvatar] = useState(info.persona.avatar);
  const [tone, setTone] = useState(info.persona.tone);
  const [language, setLanguage] = useState(info.persona.language);
  const [whatsapp, setWhatsapp] = useState(info.persona.whatsapp);

  async function save() {
    const ok = await form.run(async () => {
      await buddyNickname(nickname.trim() || null);
      if (info.can_manage)
        await buddySettings({
          company_id: companyId ?? null,
          name,
          avatar,
          tone,
          language,
          whatsapp,
        });
      return true;
    });
    if (ok) {
      await queryClient.invalidateQueries({ queryKey: ['buddy'] });
      onDone();
    }
  }

  return (
    <section
      aria-label="Assistant settings"
      className="flex flex-col gap-2 rounded-lg border border-border p-3"
    >
      <label className="flex flex-col gap-1">
        What do you call it? <span className="text-xs text-text-muted">Only you see this.</span>
        <input
          value={nickname}
          onChange={(e) => setNickname(e.target.value)}
          maxLength={40}
          placeholder={info.persona.name}
          className="min-h-9 rounded-md border border-border bg-surface px-2"
        />
      </label>
      {info.can_manage ? (
        <>
          <p className="mt-1 text-xs font-semibold text-text-muted">For everyone in this company</p>
          <label className="flex flex-col gap-1">
            Name
            <input
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={40}
              className="min-h-9 rounded-md border border-border bg-surface px-2"
            />
          </label>
          <fieldset className="flex flex-col gap-1">
            <legend>Picture</legend>
            <div className="flex flex-wrap gap-1.5">
              {info.options.avatars.map((a) => {
                const Icon = avatarIcons[a] ?? Sparkles;
                return (
                  <button
                    key={a}
                    type="button"
                    aria-label={a}
                    aria-pressed={avatar === a}
                    onClick={() => setAvatar(a)}
                    className={`flex h-9 w-9 items-center justify-center rounded-full border ${avatar === a ? 'border-brand bg-brand/10 text-brand ring-2 ring-brand' : 'border-border'}`}
                  >
                    <Icon aria-hidden className="h-4 w-4" />
                  </button>
                );
              })}
            </div>
          </fieldset>
          <div className="grid grid-cols-2 gap-2">
            <label className="flex flex-col gap-1">
              Tone
              <select
                value={tone}
                onChange={(e) => setTone(e.target.value)}
                className="min-h-9 rounded-md border border-border bg-surface px-2"
              >
                {info.options.tones.map((t) => (
                  <option key={t} value={t}>
                    {t.charAt(0).toUpperCase() + t.slice(1)}
                  </option>
                ))}
              </select>
            </label>
            <label className="flex flex-col gap-1">
              Answers in
              <select
                value={language}
                onChange={(e) => setLanguage(e.target.value)}
                className="min-h-9 rounded-md border border-border bg-surface px-2"
              >
                {Object.entries(info.options.languages).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </select>
            </label>
          </div>
          <label className="flex items-start gap-2">
            <input
              type="checkbox"
              className="mt-0.5 h-4 w-4"
              checked={whatsapp}
              onChange={(e) => setWhatsapp(e.target.checked)}
            />
            <span>
              Staff can talk to it on the company’s WhatsApp number{' '}
              <span className="text-xs text-text-muted">(from their own verified cell number)</span>
            </span>
          </label>
          <p className="text-xs text-text-muted">It always tells people it’s an AI.</p>
        </>
      ) : null}
      <FormMessage message={form.message} />
      <div className="flex gap-2">
        <Button loading={form.busy} onClick={() => void save()}>
          Save
        </Button>
        <Button variant="secondary" onClick={onDone}>
          Cancel
        </Button>
      </div>
    </section>
  );
}
