import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import { Button } from '../ui';
import { api, useMe } from '../../lib/api';
import { can } from '../../lib/permissions';
import { getJson } from '../../lib/jobs';
import { readThemeChoice, setThemeChoice } from '../../lib/theme-mode';
import { FeedbackForm } from '../../pages/feedback/IdeasPage';
import { highlight, topicsFor, tourRole, tours, type GuideTopic } from './topics';
import { BuddyChat } from '../buddy/BuddyChat';
import { avatarIcons } from '../buddy/icons';
import { buddyInfo } from '../../lib/buddy';
import { useBranding } from '../../lib/branding-context';

interface Prefs {
  theme: 'system' | 'light' | 'dark';
  language: string;
  tours_done: string[];
}

/** The built-in guide: help for the page you're on, a tour per role, and "do it for me" with your yes. */
export function Guide() {
  const me = useMe();
  const location = useLocation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [topic, setTopic] = useState<GuideTopic | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [step, setStep] = useState<number | null>(null);
  const [dismissed, setDismissed] = useState(false);
  const [feedback, setFeedback] = useState<'idea' | 'issue' | null>(null);
  // Sprint 47B: one assistant. "Ask" talks to My Buddy; "Help" is the guide's topics and tours.
  const { company } = useBranding();
  const buddy = useQuery({
    queryKey: ['buddy', company?.id],
    queryFn: () => buddyInfo(company?.id),
    retry: false,
    staleTime: 5 * 60_000,
  });
  const [tab, setTab] = useState<'ask' | 'help' | null>(null);
  const shown = tab ?? (buddy.isSuccess ? 'ask' : 'help');
  const persona = buddy.data?.persona;
  const BuddyIcon = avatarIcons[persona?.avatar ?? 'sparkles'] ?? Sparkles;
  // Opened from the quick bar with a question ("Ask the guide: …").
  useEffect(() => {
    function onAsk(e: Event) {
      setOpen(true);
      setTopic(null);
      setQuery((e as CustomEvent<{ query?: string }>).detail?.query ?? '');
    }
    window.addEventListener('uwh-guide', onAsk);
    return () => window.removeEventListener('uwh-guide', onAsk);
  }, []);
  const prefs = useQuery({
    queryKey: ['preferences'],
    queryFn: async () => (await getJson<{ data: Prefs }>('me/preferences')).data,
    staleTime: 5 * 60_000,
  });
  // Your saved light/dark choice follows you to every browser.
  const savedTheme = prefs.data?.theme;
  useEffect(() => {
    if (savedTheme && savedTheme !== readThemeChoice()) setThemeChoice(savedTheme);
  }, [savedTheme]);
  const role = tourRole(me.data);
  const tour = tours[role];
  const offerTour =
    !dismissed &&
    step === null &&
    prefs.data !== undefined &&
    !prefs.data.tours_done.includes(role);

  async function finishTour() {
    setStep(null);
    setDismissed(true);
    await api.PUT('/me/preferences', {
      body: { tours_done: [...(prefs.data?.tours_done ?? []), role] } as never,
    });
    void queryClient.invalidateQueries({ queryKey: ['preferences'] });
  }

  function goStep(i: number) {
    setStep(i);
    const s = tour[i];
    if (s) window.setTimeout(() => highlight(s.target), 50);
  }

  async function doIt(t: GuideTopic) {
    if (!t.doIt) return;
    setBusy(true);
    try {
      const result = await t.doIt.run(me.data);
      setMessage(result.text);
      if (result.go) navigate(result.go);
    } catch (e) {
      const problem = e as { detail?: string; message?: string };
      setMessage(`Not done: ${problem.detail ?? problem.message ?? 'something went wrong.'}`);
    } finally {
      setBusy(false);
      setConfirming(false);
    }
  }

  function showMe(t: GuideTopic) {
    if (!t.showMe) return;
    const target = t.showMe.target;
    if (t.showMe.page && !location.pathname.startsWith(t.showMe.page)) navigate(t.showMe.page);
    window.setTimeout(() => {
      if (!highlight(target))
        setMessage('I can’t see it on this page. Try the page it belongs to.');
    }, 150);
  }

  const list = topicsFor(location.pathname, (p) => can(me.data, p), query);

  return (
    <>
      {step !== null && tour[step] ? (
        <div
          role="dialog"
          aria-label="Tour"
          className="fixed bottom-36 right-4 z-50 w-80 md:bottom-24 md:right-6 rounded-lg border border-border bg-surface p-4 text-sm shadow-xl"
        >
          <p className="text-xs text-text-muted">
            Step {step + 1} of {tour.length}
          </p>
          <p className="font-semibold">{tour[step].title}</p>
          <p className="mt-1">{tour[step].text}</p>
          <div className="mt-3 flex gap-2">
            {step + 1 < tour.length ? (
              <Button onClick={() => goStep(step + 1)}>Next</Button>
            ) : (
              <Button onClick={() => void finishTour()}>Finish</Button>
            )}
            <Button variant="ghost" onClick={() => void finishTour()}>
              Skip
            </Button>
          </div>
        </div>
      ) : null}
      {offerTour && !open ? (
        <div className="fixed bottom-36 right-4 z-40 w-72 md:bottom-24 md:right-6 rounded-lg border border-border bg-surface p-3 text-sm shadow-lg">
          <p className="font-semibold">New here?</p>
          <p>A one-minute tour shows you around.</p>
          <div className="mt-2 flex gap-2">
            <Button onClick={() => goStep(0)}>Take the tour</Button>
            <Button variant="ghost" onClick={() => void finishTour()}>
              Not now
            </Button>
          </div>
        </div>
      ) : null}
      <button
        type="button"
        data-guide="guide"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className="fixed bottom-20 right-4 z-40 flex h-12 items-center gap-2 rounded-full md:bottom-6 md:right-6 md:h-14 bg-brand px-5 font-semibold text-brand-contrast shadow-lg"
      >
        <BuddyIcon aria-hidden className="h-5 w-5" />{' '}
        {persona ? (persona.nickname ?? persona.name) : 'Guide'}
      </button>
      {open ? (
        <aside
          aria-label="Guide"
          className="fixed bottom-36 right-4 z-50 flex max-h-[75vh] w-[calc(100vw-2rem)] md:bottom-24 md:right-6 md:w-[26rem] flex-col gap-3 overflow-auto rounded-lg border border-border bg-surface p-4 shadow-xl"
        >
          {buddy.isSuccess ? (
            <div
              role="tablist"
              className="flex gap-1 rounded-md bg-slate-100 p-1 text-sm dark:bg-slate-800"
            >
              {(['ask', 'help'] as const).map((t) => (
                <button
                  key={t}
                  type="button"
                  role="tab"
                  aria-selected={shown === t}
                  onClick={() => setTab(t)}
                  className={`flex-1 rounded px-2 py-1 font-semibold ${shown === t ? 'bg-surface shadow-sm' : 'text-text-muted'}`}
                >
                  {t === 'ask'
                    ? `Ask ${persona?.nickname ?? persona?.name ?? 'Buddy'}`
                    : 'Help and tours'}
                </button>
              ))}
            </div>
          ) : null}
          {shown === 'ask' ? (
            <BuddyChat companyId={company?.id} />
          ) : feedback ? (
            <div className="flex flex-col gap-2">
              <button
                type="button"
                className="self-start text-xs underline"
                onClick={() => setFeedback(null)}
              >
                ← All help
              </button>
              <FeedbackForm kind={feedback} page={location.pathname} onDone={() => undefined} />
            </div>
          ) : topic ? (
            <div className="flex flex-col gap-3 text-sm">
              <button
                type="button"
                className="self-start text-xs underline"
                onClick={() => {
                  setTopic(null);
                  setConfirming(false);
                  setMessage(null);
                }}
              >
                ← All help
              </button>
              <h2 className="text-base font-semibold">{topic.title}</h2>
              <p>{topic.explain}</p>
              {message ? (
                <p role="status" className="rounded-md bg-slate-50 p-2">
                  {message}
                </p>
              ) : null}
              {confirming && topic.doIt ? (
                <div className="rounded-md border border-brand p-3">
                  <p>{topic.doIt.confirm}</p>
                  <div className="mt-2 flex gap-2">
                    <Button loading={busy} onClick={() => void doIt(topic)}>
                      Yes, do it
                    </Button>
                    <Button variant="ghost" onClick={() => setConfirming(false)}>
                      Cancel
                    </Button>
                  </div>
                </div>
              ) : (
                <div className="flex flex-wrap gap-2">
                  {topic.showMe ? (
                    <Button variant="secondary" onClick={() => showMe(topic)}>
                      Show me
                    </Button>
                  ) : null}
                  {topic.doIt ? (
                    <Button onClick={() => setConfirming(true)}>Do it for me</Button>
                  ) : null}
                  {topic.go ? (
                    <Button
                      variant="secondary"
                      onClick={() => {
                        setOpen(false);
                        navigate(topic.go ?? '/');
                      }}
                    >
                      Take me there
                    </Button>
                  ) : null}
                </div>
              )}
            </div>
          ) : (
            <>
              <h2 className="text-base font-semibold">How can I help?</h2>
              <input
                aria-label="Search help"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="For example: approvals, WhatsApp, dark mode"
                className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
              />
              <ul className="flex flex-col gap-1">
                {list.map((t) => (
                  <li key={t.id}>
                    <button
                      type="button"
                      className="w-full rounded-md px-2 py-1.5 text-left text-sm hover:bg-slate-100"
                      onClick={() => {
                        setTopic(t);
                        setMessage(null);
                      }}
                    >
                      {t.title}
                    </button>
                  </li>
                ))}
                {list.length === 0 ? (
                  <li className="text-sm text-text-muted">Nothing found. Try other words.</li>
                ) : null}
              </ul>
              <a
                href="/help-centre"
                target="_blank"
                rel="noreferrer"
                className="text-sm font-semibold text-brand underline"
              >
                Open the help centre: step-by-step articles
              </a>
              <div className="flex flex-wrap gap-2 border-t border-border pt-3">
                <Button variant="secondary" onClick={() => setFeedback('idea')}>
                  Suggest an idea
                </Button>
                <Button variant="secondary" onClick={() => setFeedback('issue')}>
                  Report an issue
                </Button>
                <Button
                  variant="ghost"
                  onClick={() => {
                    setOpen(false);
                    goStep(0);
                  }}
                >
                  Take the tour again
                </Button>
              </div>
            </>
          )}
        </aside>
      ) : null}
    </>
  );
}
