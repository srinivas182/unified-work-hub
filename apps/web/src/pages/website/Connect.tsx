import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import {
  ArrowRight,
  BadgeCheck,
  Banknote,
  CalendarCheck2,
  Check,
  Clock3,
  Download,
  FileWarning,
  HandCoins,
  MessageCircle,
  MessagesSquare,
  PhoneCall,
  ShieldCheck,
  Sparkles,
  Truck,
  UserRoundX,
  type LucideIcon,
} from 'lucide-react';

/**
 * Sprint 55A: the parts of the home page that meet owners where they are: their daily
 * frustrations, what the chaos costs them, and a trial with no risk.
 */

/** "Tell us what your business does" right in the hero: a hub in a minute, no email first. */
export function HeroBuildBox() {
  const [words, setWords] = useState('');
  const navigate = useNavigate();
  function go(e: FormEvent) {
    e.preventDefault();
    navigate(`/build?words=${encodeURIComponent(words.trim())}`);
  }
  return (
    <form
      onSubmit={go}
      className="flex max-w-xl flex-col gap-2 rounded-2xl bg-white/10 p-2 ring-1 ring-white/20 backdrop-blur sm:flex-row"
    >
      <label htmlFor="hero-words" className="sr-only">
        What does your business do?
      </label>
      <input
        id="hero-words"
        value={words}
        onChange={(e) => setWords(e.target.value)}
        placeholder="What does your business do? e.g. we fix networks in Soweto"
        className="min-h-12 flex-1 rounded-xl bg-white px-4 text-slate-900 placeholder:text-slate-400"
      />
      <button
        type="submit"
        className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 px-5 font-semibold text-white shadow-lg shadow-emerald-500/25"
      >
        <Sparkles aria-hidden className="h-5 w-5" /> See my hub
      </button>
    </form>
  );
}

const frustrations: { key: string; icon: LucideIcon; pain: string; fix: string; words: string }[] =
  [
    {
      key: 'whatsapp',
      icon: MessagesSquare,
      pain: 'WhatsApps get lost or forgotten',
      fix: 'Every WhatsApp lands in one shared inbox and becomes a job with an owner. Nothing is left on someone’s personal phone.',
      words: 'client requests on WhatsApp',
    },
    {
      key: 'chasing',
      icon: PhoneCall,
      pain: 'I phone staff all day to find out where things are',
      fix: 'A live board shows every job, who has it and whether it’s on time. Your morning summary arrives on WhatsApp.',
      words: 'jobs for my team',
    },
    {
      key: 'approvals',
      icon: Clock3,
      pain: 'Everything waits for me to approve',
      fix: 'Quotes, purchases and leave come to you on WhatsApp. One tap approves. Small amounts can approve themselves.',
      words: 'approvals',
    },
    {
      key: 'invoices',
      icon: Banknote,
      pain: 'Invoices go out late and clients pay late',
      fix: 'The job closes, the invoice goes out with a payment link, and polite reminders follow on WhatsApp until it’s paid.',
      words: 'quotes and invoices',
    },
    {
      key: 'payroll',
      icon: HandCoins,
      pain: 'Month-end, VAT and payroll stress me out',
      fix: 'Books update themselves, VAT201 is ready from your invoices, and payroll uses the current SARS tables.',
      words: 'VAT, books and payroll',
    },
    {
      key: 'staff',
      icon: UserRoundX,
      pain: 'Things fall apart when someone is off sick',
      fix: 'Leave shows who’s away, work is handed over with notes, and nothing depends on one person’s memory.',
      words: 'staff and leave',
    },
    {
      key: 'field',
      icon: Truck,
      pain: 'I don’t know what’s happening on site',
      fix: 'Technicians and drivers update jobs on their phones, with photos and signatures, even with no signal.',
      words: 'work on site',
    },
    {
      key: 'paper',
      icon: FileWarning,
      pain: 'Spreadsheets, paper and five different apps',
      fix: 'One hub for inbox, jobs, money and people, for every company you run. One login.',
      words: 'everything in one place',
    },
  ];

/** "What drives you mad?": pick your frustrations and see how each one is fixed. */
export function FrustrationPicker() {
  const [picked, setPicked] = useState<string[]>(['whatsapp', 'chasing']);
  const chosen = frustrations.filter((f) => picked.includes(f.key));
  const toggle = (k: string) =>
    setPicked((p) => (p.includes(k) ? p.filter((x) => x !== k) : [...p, k]));
  const words = `We need help with ${chosen.map((c) => c.words).join(', ') || 'running our business'}.`;
  return (
    <section className="bg-slate-50" id="frustrations">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <span className="inline-flex rounded-full bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700 ring-1 ring-rose-200">
            Be honest
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            What drives you mad every day?
          </h2>
          <p className="mt-3 text-slate-600">
            Tap the ones that sound like your week. We’ll show you how each one goes away.
          </p>
        </div>
        <div className="mt-10 grid gap-8 lg:grid-cols-[1fr_1.1fr]">
          <div
            className="flex flex-wrap content-start gap-2.5"
            role="group"
            aria-label="Your frustrations"
          >
            {frustrations.map((f) => {
              const on = picked.includes(f.key);
              return (
                <button
                  key={f.key}
                  type="button"
                  aria-pressed={on}
                  onClick={() => toggle(f.key)}
                  className={`inline-flex min-h-11 items-center gap-2 rounded-full px-4 py-2 text-left text-sm font-semibold transition ${
                    on
                      ? 'bg-rose-500 text-white shadow-md shadow-rose-500/30'
                      : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:ring-rose-300'
                  }`}
                >
                  <f.icon aria-hidden className="h-4 w-4 shrink-0" /> {f.pain}
                </button>
              );
            })}
          </div>
          <div className="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            {chosen.length === 0 ? (
              <p className="text-slate-500">Tap a frustration to see the fix.</p>
            ) : (
              <ul className="flex flex-col gap-4">
                {chosen.map((c) => (
                  <li key={c.key} className="flex gap-3">
                    <span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-700">
                      <Check aria-hidden className="h-5 w-5" />
                    </span>
                    <div>
                      <p className="text-sm font-semibold text-slate-400 line-through decoration-rose-400">
                        {c.pain}
                      </p>
                      <p className="text-slate-800">{c.fix}</p>
                    </div>
                  </li>
                ))}
              </ul>
            )}
            <Link
              to={`/build?words=${encodeURIComponent(words)}`}
              className="mt-6 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 font-semibold text-white shadow-lg shadow-emerald-500/25"
            >
              Fix {chosen.length > 1 ? `these ${chosen.length}` : 'this'} in my free trial{' '}
              <ArrowRight aria-hidden className="h-5 w-5" />
            </Link>
          </div>
        </div>
      </div>
    </section>
  );
}

/** What chasing costs: hours lost a month, in rand. A rough guide from the visitor's own numbers. */
export function ChaosCost() {
  const [people, setPeople] = useState(12);
  const [minutes, setMinutes] = useState(45);
  const [rate, setRate] = useState(250);
  const hours = Math.round(((people * minutes) / 60) * 21.7);
  const rands = hours * rate;
  const fmt = (n: number) => `R ${n.toLocaleString('en-ZA').replace(/,/g, ' ')}`;
  const slider = (
    label: string,
    value: number,
    set: (n: number) => void,
    min: number,
    max: number,
    step: number,
    unit: string,
  ) => (
    <label className="flex flex-col gap-2">
      <span className="flex justify-between text-sm font-medium text-slate-700">
        {label}
        <span className="font-bold text-slate-900">
          {value} {unit}
        </span>
      </span>
      <input
        type="range"
        min={min}
        max={max}
        step={step}
        value={value}
        onChange={(e) => set(Number(e.target.value))}
        className="accent-emerald-500"
      />
    </label>
  );
  return (
    <section className="bg-white">
      <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-20 lg:grid-cols-2">
        <div>
          <span className="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
            The cost of chasing
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            How much does “where are we with…?” cost you?
          </h2>
          <p className="mt-3 text-slate-600">
            Every follow-up call, voice note and “did you send it?” takes time from you and your
            team. Move the sliders to your numbers.
          </p>
          <div className="mt-8 flex flex-col gap-6">
            {slider('People in your team', people, setPeople, 2, 100, 1, 'people')}
            {slider('Time each spends chasing a day', minutes, setMinutes, 10, 120, 5, 'min')}
            {slider('Cost of an hour of their time', rate, setRate, 80, 800, 10, 'rand')}
          </div>
        </div>
        <div className="rounded-3xl bg-gradient-to-br from-[#071a2f] to-[#0b2b4a] p-8 text-white shadow-2xl">
          <p className="text-sm text-slate-300">Every month, your business loses about</p>
          <p className="mt-2 text-5xl font-extrabold text-amber-300">
            {hours.toLocaleString('en-ZA').replace(/,/g, ' ')} hours
          </p>
          <p className="mt-1 text-2xl font-bold">{fmt(rands)} of paid time</p>
          <p className="mt-4 text-sm text-slate-300">
            A rough guide from your own numbers ({people} × {minutes} minutes × 21.7 working days).
            Even winning back half is worth a free month to try.
          </p>
          <Link
            to="/sign-up"
            className="mt-6 inline-flex min-h-12 items-center gap-2 rounded-xl bg-white px-6 font-semibold text-slate-900"
          >
            Win that time back, free <ArrowRight aria-hidden className="h-5 w-5" />
          </Link>
        </div>
      </div>
    </section>
  );
}

/** A day before and after: the owner's real day, hour by hour. */
export function DayBeforeAfter() {
  const rows: [string, string, string][] = [
    [
      '07:00',
      '43 unread WhatsApps across three groups. Which ones are urgent?',
      'Your morning summary: 6 jobs today, 2 approvals waiting, 1 job at risk.',
    ],
    [
      '09:30',
      'A client calls: “Nobody came yesterday.” You didn’t know.',
      'The job warned Sipho at 08:00 and you at 09:00. It was rebooked before the client noticed.',
    ],
    [
      '12:00',
      'Three staff wait outside your office to get quotes signed.',
      'You approve three quotes on WhatsApp between meetings.',
    ],
    [
      '15:00',
      'You phone around to find out if the Midrand install is done.',
      'The job is green: photos, signature, done at 14:40. The invoice has already gone out.',
    ],
    [
      '18:00',
      'Invoices still to do. VAT is due next week. You go home late.',
      'Invoices went out by themselves. VAT201 is ready. You go home.',
    ],
  ];
  return (
    <section className="bg-slate-50">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <span className="inline-flex rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-200">
            A day in your life
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Your Tuesday, before and after
          </h2>
        </div>
        <div className="mt-10 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200">
          <div className="grid grid-cols-[4.5rem_1fr_1fr] bg-slate-900 text-sm font-semibold text-white">
            <span className="p-4" />
            <span className="p-4 text-rose-300">Today</span>
            <span className="p-4 text-emerald-300">With Unified Work Hub</span>
          </div>
          {rows.map(([t, before, after]) => (
            <div
              key={t}
              className="grid grid-cols-[4.5rem_1fr_1fr] border-t border-slate-100 text-sm"
            >
              <span className="p-4 font-bold text-slate-900">{t}</span>
              <span className="bg-rose-50/50 p-4 text-slate-600">{before}</span>
              <span className="bg-emerald-50/50 p-4 font-medium text-slate-800">{after}</span>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/** Try it with no risk: the promises, in plain words. */
export function RiskFree({ trialDays, whatsapp }: { trialDays: number; whatsapp: string | null }) {
  const promises: [LucideIcon, string, string][] = [
    [CalendarCheck2, `${trialDays} days free`, 'Everything included. No card needed to start.'],
    [
      BadgeCheck,
      'Money back on your first month',
      'Not for you after your first paid month? Tell us and we refund it. No forms, no arguments.',
    ],
    [
      Sparkles,
      'Bring your spreadsheets in',
      'Staff, clients and open jobs from a spreadsheet saved as CSV. Every row is checked before it’s saved.',
    ],
    [Download, 'Your data is always yours', 'Download everything, any time. Cancel in one click.'],
    [
      MessageCircle,
      'A real person on WhatsApp',
      'A South African team that answers in minutes, not a ticket queue.',
    ],
    [
      ShieldCheck,
      'Hosted in South Africa',
      'POPIA by design. Rand prices with VAT, no dollar surprises.',
    ],
  ];
  return (
    <section className="relative overflow-hidden bg-[#071a2f] text-white" id="risk-free">
      <div
        aria-hidden
        className="pointer-events-none absolute -right-32 -top-32 h-[460px] w-[460px] rounded-full bg-[radial-gradient(closest-side,rgba(16,185,129,0.3),transparent)]"
      />
      <div className="relative mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <span className="inline-flex rounded-full bg-emerald-400/15 px-3 py-1 text-xs font-semibold text-emerald-300 ring-1 ring-emerald-400/30">
            Zero risk
          </span>
          <h2 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">
            We take the risk, so you don’t have to
          </h2>
          <p className="mt-3 text-slate-300">
            We’re new, and we know switching feels risky. So try everything, with your real team,
            before you pay a cent.
          </p>
        </div>
        <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {promises.map(([Icon, t, d]) => (
            <div key={t} className="rounded-2xl bg-white/5 p-6 ring-1 ring-white/10">
              <span className="grid h-11 w-11 place-items-center rounded-xl bg-gradient-to-br from-emerald-400 to-teal-500 text-slate-900">
                <Icon aria-hidden className="h-5 w-5" />
              </span>
              <h3 className="mt-4 text-lg font-semibold">{t}</h3>
              <p className="mt-1 text-sm text-slate-300">{d}</p>
            </div>
          ))}
        </div>
        <div className="mt-10 flex flex-wrap justify-center gap-3">
          <Link
            to="/sign-up"
            className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 px-6 font-semibold text-white shadow-lg shadow-emerald-500/25"
          >
            Start my {trialDays}-day free trial <ArrowRight aria-hidden className="h-5 w-5" />
          </Link>
          {whatsapp ? (
            <a
              href={whatsapp}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex min-h-12 items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 font-semibold"
            >
              <MessageCircle aria-hidden className="h-5 w-5" /> Ask a real person first
            </a>
          ) : null}
        </div>
      </div>
    </section>
  );
}
