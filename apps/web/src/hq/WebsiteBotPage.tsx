import { useState } from 'react';
import { Pencil, Trash2 } from 'lucide-react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card } from '../components/ui';
import { hq } from './client';
import { useHqCan } from './hooks';

interface Answer {
  id: string;
  question: string;
  answer: string;
}

interface Question {
  id: string;
  question: string;
  times: number;
  last_asked_at: string;
}

interface Demo {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  company: string | null;
  day: string;
  part: 'morning' | 'afternoon';
  status: 'new' | 'booked' | 'done' | 'no_show';
}

const demoStatus: Record<Demo['status'], string> = {
  new: 'New',
  booked: 'Time confirmed',
  done: 'Done',
  no_show: 'Didn’t come',
};

/**
 * The website bot (Sprint 30E, ADR-0081): what it may say, the questions it
 * couldn't answer (answer them here and every cell has it in minutes), and
 * demos booked on the website.
 */
export function WebsiteBotPage() {
  const [tab, setTab] = useState<'answers' | 'demos'>('answers');
  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">Website bot</h1>
        <p className="text-sm text-text-muted">
          The bot only says what’s written here and the prices on sale. When it can’t answer, it
          says so, offers WhatsApp or a demo, and the question lands below.
        </p>
      </div>
      <div className="flex gap-2">
        {(['answers', 'demos'] as const).map((t) => (
          <button
            key={t}
            onClick={() => setTab(t)}
            className={`rounded-md px-3 py-1.5 text-sm font-semibold ${tab === t ? 'bg-brand text-brand-contrast' : 'border border-border'}`}
          >
            {t === 'answers' ? 'Answers' : 'Demo requests'}
          </button>
        ))}
      </div>
      {tab === 'answers' ? <Answers /> : <Demos />}
    </div>
  );
}

function Answers() {
  const canEdit = useHqCan('features.manage');
  const queryClient = useQueryClient();
  const state = useQuery({
    queryKey: ['hq-website-bot'],
    queryFn: () => hq<{ data: { answers: Answer[]; questions: Question[] } }>('GET', 'website/bot'),
  });
  const [draft, setDraft] = useState<{
    id?: string;
    from?: string;
    question: string;
    answer: string;
  }>();
  const set = (data: { data: { answers: Answer[]; questions: Question[] } }) =>
    queryClient.setQueryData(['hq-website-bot'], data);

  async function save() {
    if (!draft) return;
    const body = {
      question: draft.question,
      answer: draft.answer,
      ...(draft.from ? { from_question: draft.from } : {}),
    };
    set(
      draft.id
        ? await hq('PUT', `website/answers/${draft.id}`, body)
        : await hq('POST', 'website/answers', body),
    );
    setDraft(undefined);
  }

  const questions = state.data?.data.questions ?? [];
  return (
    <>
      <Card title={`Asked but not answered (${questions.length})`}>
        <ul className="flex flex-col divide-y divide-border text-sm">
          {questions.map((q) => (
            <li key={q.id} className="flex flex-wrap items-center gap-2 py-2">
              <span className="min-w-0 flex-1">
                {q.question}{' '}
                <span className="text-xs text-text-muted">
                  · asked {q.times} {q.times === 1 ? 'time' : 'times'}
                </span>
              </span>
              {canEdit ? (
                <>
                  <Button
                    onClick={() => setDraft({ from: q.id, question: q.question, answer: '' })}
                  >
                    Answer this
                  </Button>
                  <Button
                    variant="ghost"
                    onClick={() =>
                      void hq<{ data: { answers: Answer[]; questions: Question[] } }>(
                        'PUT',
                        `website/questions/${q.id}/ignore`,
                      ).then(set)
                    }
                  >
                    Not for the bot
                  </Button>
                </>
              ) : null}
            </li>
          ))}
          {state.data && questions.length === 0 ? (
            <li className="py-2 text-text-muted">
              Nothing waiting. The bot answered everything it was asked.
            </li>
          ) : null}
        </ul>
      </Card>
      {draft ? (
        <Card title={draft.id ? 'Change the answer' : 'New answer'}>
          <div className="flex flex-col gap-2 text-sm">
            <input
              aria-label="Question"
              value={draft.question}
              onChange={(e) => setDraft({ ...draft, question: e.target.value })}
              className="min-h-10 rounded-md border border-border bg-surface px-2"
            />
            <textarea
              aria-label="Answer"
              rows={3}
              value={draft.answer}
              onChange={(e) => setDraft({ ...draft, answer: e.target.value })}
              placeholder="One to three plain sentences. Only what’s true today."
              className="rounded-md border border-border bg-surface p-2"
            />
            <div className="flex gap-2">
              <Button
                disabled={draft.question.trim().length < 4 || draft.answer.trim().length < 4}
                onClick={() => void save()}
              >
                Save for the bot
              </Button>
              <Button variant="ghost" onClick={() => setDraft(undefined)}>
                Cancel
              </Button>
            </div>
          </div>
        </Card>
      ) : null}
      <Card title="What the bot may say">
        <ul className="flex flex-col divide-y divide-border text-sm">
          {(state.data?.data.answers ?? []).map((a) => (
            <li key={a.id} className="flex items-start gap-3 py-3">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{a.question}</p>
                <p className="text-text-muted">{a.answer}</p>
              </div>
              {canEdit ? (
                <>
                  <button
                    type="button"
                    aria-label={`Change ${a.question}`}
                    onClick={() => setDraft({ id: a.id, question: a.question, answer: a.answer })}
                    className="grid h-9 w-9 place-items-center rounded-md hover:bg-slate-100 dark:hover:bg-slate-800"
                  >
                    <Pencil aria-hidden className="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    aria-label={`Remove ${a.question}`}
                    onClick={() =>
                      void hq<{ data: { answers: Answer[]; questions: Question[] } }>(
                        'DELETE',
                        `website/answers/${a.id}`,
                      ).then(set)
                    }
                    className="grid h-9 w-9 place-items-center rounded-md hover:bg-slate-100 dark:hover:bg-slate-800"
                  >
                    <Trash2 aria-hidden className="h-4 w-4" />
                  </button>
                </>
              ) : null}
            </li>
          ))}
        </ul>
        {canEdit && !draft ? (
          <Button
            className="mt-3"
            variant="secondary"
            onClick={() => setDraft({ question: '', answer: '' })}
          >
            Add an answer
          </Button>
        ) : null}
      </Card>
    </>
  );
}

function Demos() {
  const queryClient = useQueryClient();
  const demos = useQuery({
    queryKey: ['hq-demos'],
    queryFn: () => hq<{ data: Demo[] }>('GET', 'website/demos'),
  });

  async function move(id: string, status: Demo['status']) {
    await hq('PUT', `website/demos/${id}`, { status });
    await queryClient.invalidateQueries({ queryKey: ['hq-demos'] });
  }

  return (
    <Card title="Booked on the website">
      <ul className="flex flex-col divide-y divide-border text-sm">
        {(demos.data?.data ?? []).map((d) => (
          <li key={d.id} className="flex flex-wrap items-center gap-3 py-3">
            <div className="min-w-0 flex-1">
              <p className="font-semibold">
                {d.name}
                {d.company ? ` · ${d.company}` : ''}
              </p>
              <p className="text-xs text-text-muted">
                {new Date(d.day).toLocaleDateString('en-ZA', {
                  weekday: 'short',
                  day: 'numeric',
                  month: 'short',
                })}
                , {d.part === 'morning' ? 'morning (9–12)' : 'afternoon (13–16)'} ·{' '}
                {[d.email, d.phone].filter(Boolean).join(' · ')}
              </p>
            </div>
            <select
              aria-label={`Status of ${d.name}’s demo`}
              value={d.status}
              onChange={(e) => void move(d.id, e.target.value as Demo['status'])}
              className="min-h-9 rounded-md border border-border bg-surface px-2 text-xs"
            >
              {Object.entries(demoStatus).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </li>
        ))}
        {demos.data?.data.length === 0 ? (
          <li className="py-2 text-text-muted">No demos booked yet.</li>
        ) : null}
      </ul>
      <p className="mt-2 text-xs text-text-muted">
        Bookings are deleted 90 days after the day (POPIA).
      </p>
    </Card>
  );
}
