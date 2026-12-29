import { useEffect, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import {
  ArrowRight,
  BadgeCheck,
  Building2,
  CalendarDays,
  Check,
  CheckCircle2,
  ChevronDown,
  CircleDollarSign,
  Clock3,
  HardHat,
  Inbox,
  Laptop,
  Lock,
  MapPin,
  MessageCircle,
  Network,
  PhoneOff,
  PlayCircle,
  Receipt,
  Scale,
  ShieldCheck,
  Smartphone,
  Sparkles,
  Stethoscope,
  Store,
  Truck,
  UserCheck,
  Users,
  Wallet,
  Workflow,
  X,
  type LucideIcon,
} from 'lucide-react';
import { rand } from '../../lib/plan';
import { bookDemo, faqs } from './landingContent';

/**
 * The marketing home page (Sprint 55A): a result-first promise, the product shown working,
 * proof that it fits South Africa, and a clear next step in every section.
 * No invented customer quotes or logos: real ones come from the pilot.
 */

export interface LandingPackage {
  key: string;
  name: string;
  description: string | null;
  price_per_seat: number;
  min_seats: number;
}

const primaryBtn =
  'inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 px-6 font-semibold text-white shadow-lg shadow-emerald-500/25 transition hover:brightness-110';
const ghostBtn =
  'inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 font-semibold text-white backdrop-blur transition hover:bg-white/20';
const darkBtn =
  'inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-6 font-semibold text-slate-900 transition hover:border-slate-400';

function Eyebrow({ children, tone = 'emerald' }: { children: ReactNode; tone?: string }) {
  const tones: Record<string, string> = {
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    indigo: 'bg-indigo-50 text-indigo-700 ring-indigo-200',
    amber: 'bg-amber-50 text-amber-800 ring-amber-200',
    rose: 'bg-rose-50 text-rose-700 ring-rose-200',
  };
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 ${tones[tone] ?? tones.emerald}`}
    >
      {children}
    </span>
  );
}

/* ---------------- Hero ---------------- */

const slides: { key: string; eyebrow: string; lead: string; accent: string; body: string }[] = [
  {
    key: 'see',
    eyebrow: 'For owners who are tired of chasing',
    lead: 'Know what every team is doing.',
    accent: 'Without a single phone call.',
    body: 'WhatsApp, email, jobs, approvals, invoices and payroll for every company you run, in one hub. Set up for you in a minute.',
  },
  {
    key: 'whatsapp',
    eyebrow: 'WhatsApp at the centre',
    lead: 'Every WhatsApp becomes a job.',
    accent: 'Nothing slips through.',
    body: 'Client messages land in one shared inbox, go to the right person by themselves, and are approved and invoiced from the same chat.',
  },
  {
    key: 'group',
    eyebrow: 'Built for groups of companies',
    lead: 'Run all your companies.',
    accent: 'From one hub.',
    body: 'Each company keeps its own brand, web address and invoices. You see every team, every job and every rand in one place.',
  },
  {
    key: 'money',
    eyebrow: 'Made for South Africa',
    lead: 'VAT, books and payroll.',
    accent: 'Done the South African way.',
    body: 'VAT invoices, VAT201, PAYE, UIF and SDL with current SARS tables, BCEA leave and payslips on the phone. Hosted in South Africa.',
  },
];

export function Hero({ trialDays }: { trialDays: number | null }) {
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  useEffect(() => {
    if (paused || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;
    const timer = window.setInterval(() => setIndex((i) => (i + 1) % slides.length), 7000);
    return () => window.clearInterval(timer);
  }, [paused]);
  const slide = slides[index] ?? slides[0]!;
  return (
    <section
      className="relative overflow-hidden bg-[#071a2f] text-white"
      aria-roledescription="carousel"
      aria-label="What Unified Work Hub does"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <div
        aria-hidden
        className="pointer-events-none absolute -top-40 left-1/2 h-[620px] w-[1100px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(16,185,129,0.35),transparent)]"
      />
      <div
        aria-hidden
        className="pointer-events-none absolute -bottom-48 -right-32 h-[520px] w-[520px] rounded-full bg-[radial-gradient(closest-side,rgba(99,102,241,0.35),transparent)]"
      />
      <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-14 lg:min-h-[640px] lg:grid-cols-[1.05fr_1fr] lg:pt-16">
        <div
          key={slide.key}
          className="flex flex-col gap-6 motion-safe:animate-[uwh-fade_0.6s_ease-out]"
          aria-live="polite"
        >
          <span className="inline-flex w-fit items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-emerald-200">
            <MapPin aria-hidden className="h-3.5 w-3.5" /> {slide.eyebrow}
          </span>
          <h1 className="text-4xl font-extrabold leading-[1.08] tracking-tight sm:text-5xl lg:text-6xl">
            {slide.lead}{' '}
            <span className="bg-gradient-to-r from-emerald-300 via-teal-200 to-sky-300 bg-clip-text text-transparent">
              {slide.accent}
            </span>
          </h1>
          <p className="max-w-xl text-lg text-slate-300">{slide.body}</p>
          <div className="flex flex-wrap gap-3">
            <Link to="/sign-up" className={primaryBtn}>
              Start free <ArrowRight aria-hidden className="h-5 w-5" />
            </Link>
            <button type="button" onClick={bookDemo} className={ghostBtn}>
              <PlayCircle aria-hidden className="h-5 w-5" /> Book a 20-minute demo
            </button>
          </div>
          <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-300">
            {[
              trialDays ? `${trialDays} days free` : 'Free to try',
              'No card needed',
              'Hosted in South Africa',
              'Set up in a day',
            ].map((t) => (
              <li key={t} className="flex items-center gap-1.5">
                <CheckCircle2 aria-hidden className="h-4 w-4 text-emerald-400" /> {t}
              </li>
            ))}
          </ul>
        </div>
        <div key={`v-${slide.key}`} className="motion-safe:animate-[uwh-fade_0.6s_ease-out]">
          {slide.key === 'see' ? <HeroVisual /> : null}
          {slide.key === 'whatsapp' ? <WhatsAppVisual /> : null}
          {slide.key === 'group' ? <GroupVisual /> : null}
          {slide.key === 'money' ? <MoneyVisual /> : null}
        </div>
      </div>
      <div
        className="relative mx-auto flex max-w-6xl items-center gap-2 px-4 pb-10"
        role="tablist"
        aria-label="Choose a slide"
      >
        {slides.map((sl, i) => (
          <button
            key={sl.key}
            type="button"
            role="tab"
            aria-selected={i === index}
            aria-label={sl.eyebrow}
            onClick={() => setIndex(i)}
            className={`h-2.5 rounded-full transition-all ${i === index ? 'w-10 bg-emerald-400' : 'w-2.5 bg-white/30 hover:bg-white/50'}`}
          />
        ))}
        <span className="ml-3 text-xs text-slate-400">{slide.eyebrow}</span>
      </div>
    </section>
  );
}

function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
  return (
    <div
      className={`rounded-2xl bg-white p-4 text-slate-900 shadow-xl ring-1 ring-black/5 ${className}`}
    >
      {children}
    </div>
  );
}

/** Slide 2: a client WhatsApp turns into a job, a quote approved in the chat. */
function WhatsAppVisual() {
  return (
    <div
      className="relative mx-auto grid w-full max-w-xl gap-4 sm:grid-cols-[1fr_1.05fr]"
      role="img"
      aria-label="A WhatsApp chat on a phone, and the job it became"
    >
      <div className="mx-auto w-64 rounded-[2.2rem] border-[10px] border-slate-900 bg-[#e5ddd5] text-slate-900 shadow-2xl">
        <div className="flex items-center gap-2 rounded-t-[1.5rem] bg-[#075e54] px-3 py-2.5 text-white">
          <span className="grid h-7 w-7 place-items-center rounded-full bg-white/20 text-xs font-bold">
            E
          </span>
          <div>
            <p className="text-xs font-semibold">Ekasi iT Solutions</p>
            <p className="text-[10px] text-emerald-100">online</p>
          </div>
        </div>
        <div className="flex flex-col gap-2 p-3 text-[11px]">
          <p className="max-w-[85%] rounded-lg rounded-tl-none bg-white p-2 shadow-sm">
            Hi, the Wi-Fi at our Soweto office is down again 😩
          </p>
          <p className="ml-auto max-w-[85%] rounded-lg rounded-tr-none bg-[#dcf8c6] p-2 shadow-sm">
            Thanks Thabo. Job #1042 is booked. Sipho is on his way, here by 14:00.
          </p>
          <p className="ml-auto max-w-[85%] rounded-lg rounded-tr-none bg-[#dcf8c6] p-2 shadow-sm">
            Quote Q-318 · R 4 600
            <span className="mt-1.5 block rounded-md bg-white py-1 text-center font-semibold text-[#075e54]">
              ✓ Approve
            </span>
          </p>
          <p className="max-w-[85%] rounded-lg rounded-tl-none bg-white p-2 shadow-sm">
            Approved 👍
          </p>
        </div>
      </div>
      <div className="flex flex-col justify-center gap-3">
        <Card>
          <p className="text-[11px] font-semibold uppercase tracking-wide text-emerald-600">
            New job
          </p>
          <p className="mt-1 font-semibold">#1042 · Wi-Fi down, Soweto office</p>
          <div className="mt-3 flex flex-wrap gap-1.5 text-[11px] font-semibold">
            <span className="rounded-full bg-indigo-50 px-2 py-1 text-indigo-700">Sipho</span>
            <span className="rounded-full bg-amber-50 px-2 py-1 text-amber-800">Due 14:00</span>
            <span className="rounded-full bg-emerald-50 px-2 py-1 text-emerald-700">On track</span>
          </div>
        </Card>
        <Card>
          <p className="flex items-center gap-1.5 text-xs font-semibold text-indigo-700">
            <UserCheck aria-hidden className="h-4 w-4" /> Quote approved in WhatsApp
          </p>
          <p className="mt-1 text-xs text-slate-600">
            Invoice sent automatically when the job is done.
          </p>
        </Card>
      </div>
    </div>
  );
}

/** Slide 3: three companies, each with its own numbers, under one group. */
function GroupVisual() {
  const companies: [string, string, string, string][] = [
    ['Ekasi iT Solutions', '24 open jobs', 'R 48k owed', 'from-indigo-500 to-violet-500'],
    ['Julocode', '9 projects', '93% on time', 'from-sky-500 to-cyan-500'],
    ['Gatsheni Build', '6 sites', '3 approvals', 'from-amber-500 to-orange-500'],
  ];
  return (
    <div
      className="mx-auto flex w-full max-w-xl flex-col gap-4"
      role="img"
      aria-label="A group dashboard with three companies"
    >
      <Card className="bg-gradient-to-br from-emerald-400 to-teal-500 text-slate-900">
        <p className="flex items-center gap-2 font-semibold">
          <Network aria-hidden className="h-5 w-5" /> Gatsheni Holdings · all companies
        </p>
        <div className="mt-3 grid grid-cols-3 gap-2 text-center">
          {[
            ['39', 'open jobs'],
            ['95%', 'on time'],
            ['R 1.2m', 'this month'],
          ].map(([v, l]) => (
            <div key={l} className="rounded-xl bg-white/70 p-2">
              <p className="text-xl font-bold">{v}</p>
              <p className="text-[11px] text-slate-700">{l}</p>
            </div>
          ))}
        </div>
      </Card>
      <div className="grid gap-3 sm:grid-cols-3">
        {companies.map(([n, a, b, g]) => (
          <div key={n} className={`rounded-2xl bg-gradient-to-br ${g} p-4 text-white shadow-lg`}>
            <p className="text-sm font-semibold">{n}</p>
            <p className="mt-3 text-lg font-bold">{a}</p>
            <p className="text-xs opacity-90">{b}</p>
          </div>
        ))}
      </div>
    </div>
  );
}

/** Slide 4: VAT201, a payslip and a paid invoice. */
function MoneyVisual() {
  return (
    <div
      className="mx-auto grid w-full max-w-xl gap-4 sm:grid-cols-2"
      role="img"
      aria-label="A VAT201 summary, a payslip and a paid invoice"
    >
      <Card className="sm:col-span-2">
        <div className="flex items-center justify-between">
          <p className="font-semibold">VAT201 · November</p>
          <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
            Ready to file
          </span>
        </div>
        <div className="mt-3 grid grid-cols-3 gap-2 text-center">
          {[
            ['Output VAT', 'R 41 300', 'text-indigo-600'],
            ['Input VAT', 'R 28 360', 'text-sky-600'],
            ['To pay', 'R 12 940', 'text-amber-600'],
          ].map(([l, v, c]) => (
            <div key={l} className="rounded-xl bg-slate-50 p-2">
              <p className="text-[11px] text-slate-500">{l}</p>
              <p className={`font-bold ${c}`}>{v}</p>
            </div>
          ))}
        </div>
      </Card>
      <Card>
        <p className="text-xs font-semibold text-slate-500">Payslip · January</p>
        <p className="mt-1 font-semibold">Lerato Mokoena</p>
        <ul className="mt-2 flex flex-col gap-1 text-xs">
          {[
            ['Gross', 'R 25 000'],
            ['PAYE', '− R 3 812'],
            ['UIF', '− R 177'],
            ['Net pay', 'R 21 011'],
          ].map(([l, v]) => (
            <li key={l} className="flex justify-between">
              <span className="text-slate-500">{l}</span>
              <span className={l === 'Net pay' ? 'font-bold text-emerald-600' : 'font-medium'}>
                {v}
              </span>
            </li>
          ))}
        </ul>
      </Card>
      <Card>
        <span className="grid h-9 w-9 place-items-center rounded-xl bg-amber-100 text-amber-700">
          <Receipt aria-hidden className="h-5 w-5" />
        </span>
        <p className="mt-2 text-sm font-semibold">INV-2207 paid</p>
        <p className="text-xs text-slate-500">
          R 4 600 incl. VAT · matched to the bank · books updated
        </p>
      </Card>
    </div>
  );
}

/** The product working: a WhatsApp message becomes a job, gets approved and is paid. */
function HeroVisual() {
  const jobs: [string, string, string][] = [
    ['Wi-Fi down · Soweto office', 'Sipho · due 14:00', 'bg-emerald-100 text-emerald-700'],
    ['12 laptops · Ndlovu Attorneys', 'Quote waiting for you', 'bg-indigo-100 text-indigo-700'],
    ['Server move · Midrand', 'Lerato · due tomorrow', 'bg-amber-100 text-amber-800'],
  ];
  return (
    <div
      className="relative mx-auto w-full max-w-xl px-2 pb-16 pt-2 sm:px-10 sm:pt-32"
      aria-label="A WhatsApp message becomes a job, is approved on WhatsApp and paid"
      role="img"
    >
      <div className="rounded-2xl border border-white/10 bg-white p-5 text-slate-900 shadow-2xl shadow-black/40">
        <div className="mb-4 flex items-center gap-2">
          <span className="h-2.5 w-2.5 rounded-full bg-rose-400" />
          <span className="h-2.5 w-2.5 rounded-full bg-amber-400" />
          <span className="h-2.5 w-2.5 rounded-full bg-emerald-400" />
          <span className="ml-2 text-xs font-medium text-slate-500">
            Ekasi iT Solutions · Today
          </span>
        </div>
        <div className="grid grid-cols-3 gap-2">
          {[
            ['Open jobs', '24', 'text-indigo-600', 'bg-indigo-50'],
            ['On time', '96%', 'text-emerald-600', 'bg-emerald-50'],
            ['Owed to you', 'R 48k', 'text-amber-600', 'bg-amber-50'],
          ].map(([l, v, c, b]) => (
            <div key={l} className={`rounded-xl ${b} p-3`}>
              <p className="text-[11px] font-medium text-slate-500">{l}</p>
              <p className={`text-2xl font-bold ${c}`}>{v}</p>
            </div>
          ))}
        </div>
        <div className="mt-4 flex items-end gap-1.5" aria-hidden>
          {[38, 52, 44, 66, 58, 74, 88].map((h, i) => (
            <div
              key={i}
              className="flex-1 rounded-t-md bg-gradient-to-t from-teal-500 to-emerald-300"
              style={{ height: `${h * 0.6}px` }}
            />
          ))}
        </div>
        <p className="mt-1 text-[11px] text-slate-500">Jobs finished this week</p>
        <ul className="mt-3 divide-y divide-slate-100 border-t border-slate-100">
          {jobs.map(([t, d, c]) => (
            <li key={t} className="flex items-center gap-3 py-2.5">
              <span
                className={`grid h-8 w-8 shrink-0 place-items-center rounded-lg text-xs font-bold ${c}`}
              >
                {t.charAt(0)}
              </span>
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold">{t}</p>
                <p className="truncate text-xs text-slate-500">{d}</p>
              </div>
            </li>
          ))}
        </ul>
      </div>

      <div className="absolute -left-2 top-0 w-64 rounded-2xl bg-white p-3 text-slate-900 shadow-xl ring-1 ring-black/5 motion-safe:animate-[uwh-float_6s_ease-in-out_infinite] max-sm:hidden lg:-left-10">
        <div className="flex items-center gap-2">
          <span className="grid h-8 w-8 place-items-center rounded-full bg-[#25D366] text-white">
            <MessageCircle aria-hidden className="h-4 w-4" />
          </span>
          <div>
            <p className="text-xs font-semibold">Thabo · WhatsApp</p>
            <p className="text-[11px] text-slate-500">2 min ago</p>
          </div>
        </div>
        <p className="mt-2 rounded-xl rounded-tl-sm bg-emerald-50 p-2 text-xs">
          The Wi-Fi at our Soweto office is down again. Can someone come today?
        </p>
        <p className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700">
          <Sparkles aria-hidden className="h-3 w-3" /> Turned into job #1042
        </p>
      </div>

      <div className="absolute -right-4 top-[62%] w-52 rounded-2xl bg-white p-3 text-slate-900 shadow-xl ring-1 ring-black/5 motion-safe:animate-[uwh-float_7s_ease-in-out_1s_infinite] max-sm:hidden lg:-right-16">
        <p className="flex items-center gap-1.5 text-xs font-semibold text-indigo-700">
          <UserCheck aria-hidden className="h-4 w-4" /> Approved on WhatsApp
        </p>
        <p className="mt-1 text-xs text-slate-600">Quote Q-318 · R 4 600</p>
        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
          <div className="h-full w-full rounded-full bg-indigo-500" />
        </div>
      </div>

      <div className="absolute bottom-0 left-6 flex w-60 items-center gap-3 rounded-2xl bg-white p-3 text-slate-900 shadow-xl ring-1 ring-black/5 motion-safe:animate-[uwh-float_8s_ease-in-out_2s_infinite] max-sm:hidden lg:-left-4">
        <span className="grid h-9 w-9 place-items-center rounded-xl bg-amber-100 text-amber-700">
          <Receipt aria-hidden className="h-5 w-5" />
        </span>
        <div>
          <p className="text-xs font-semibold">Invoice INV-2207 paid</p>
          <p className="text-[11px] text-slate-500">R 4 600 incl. VAT · books updated</p>
        </div>
      </div>
    </div>
  );
}

/* ---------------- Works with ---------------- */

export function WorksWith() {
  return (
    <section className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-8 gap-y-3 px-4 py-6 text-sm font-semibold text-slate-500">
        <span className="text-xs font-medium uppercase tracking-wider text-slate-400">
          Works with
        </span>
        {[
          'WhatsApp',
          'Microsoft 365',
          'Google Workspace',
          'Xero',
          'Sage',
          'QuickBooks',
          'Paystack',
          'PayFast',
        ].map((n) => (
          <span key={n}>{n}</span>
        ))}
      </div>
    </section>
  );
}

/* ---------------- Problem ---------------- */

export function Problem() {
  const pains: [LucideIcon, string, string, string][] = [
    [
      MessageCircle,
      'Requests lost in WhatsApp groups',
      'Clients message five different phones. Nobody knows who said yes.',
      'from-rose-500 to-orange-400',
    ],
    [
      PhoneOff,
      'You phone around to find out',
      'Every “where are we with…” is a call, a voice note, a wait.',
      'from-amber-500 to-yellow-400',
    ],
    [
      Clock3,
      'Approvals wait for you',
      'Quotes, purchases and leave sit until the owner is free.',
      'from-indigo-500 to-violet-400',
    ],
    [
      Building2,
      'Every company works differently',
      'Own spreadsheets, own tools, no single view of the group.',
      'from-sky-500 to-cyan-400',
    ],
  ];
  return (
    <section className="bg-slate-50">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <Eyebrow tone="rose">Sound familiar?</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Growing businesses run on chats, spreadsheets and phone calls
          </h2>
          <p className="mt-3 text-slate-600">
            It works at five people. At fifty, or across three companies, things slip through the
            cracks.
          </p>
        </div>
        <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {pains.map(([Icon, t, d, g]) => (
            <div key={t} className="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
              <span
                className={`grid h-11 w-11 place-items-center rounded-xl bg-gradient-to-br ${g} text-white shadow-md`}
              >
                <Icon aria-hidden className="h-5 w-5" />
              </span>
              <h3 className="mt-4 font-semibold text-slate-900">{t}</h3>
              <p className="mt-1 text-sm text-slate-600">{d}</p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/* ---------------- How it works ---------------- */

export function HowItWorks() {
  const steps: [string, string, string, LucideIcon, string][] = [
    [
      '1',
      'Describe your business',
      '“We fix laptops and networks for offices in Soweto.” One sentence, or tap an example.',
      Sparkles,
      'bg-emerald-500',
    ],
    [
      '2',
      'Check your hub',
      'Your words, job forms, workflows and roles, ready in a minute. Nothing changes until you approve.',
      BadgeCheck,
      'bg-indigo-500',
    ],
    [
      '3',
      'Work from day one',
      'WhatsApp and email land in one inbox, become jobs, get approved on the phone and invoiced.',
      Smartphone,
      'bg-amber-500',
    ],
  ];
  return (
    <section className="bg-white" id="how">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <Eyebrow>How it works</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Set up by you, in a day. No consultants.
          </h2>
        </div>
        <ol className="mt-12 grid gap-6 md:grid-cols-3">
          {steps.map(([n, t, d, Icon, c]) => (
            <li key={n} className="relative rounded-2xl border border-slate-200 p-6">
              <span
                className={`absolute -top-4 left-6 grid h-8 w-8 place-items-center rounded-full ${c} text-sm font-bold text-white shadow`}
              >
                {n}
              </span>
              <Icon aria-hidden className="mt-2 h-7 w-7 text-slate-700" />
              <h3 className="mt-3 text-lg font-semibold text-slate-900">{t}</h3>
              <p className="mt-1 text-sm text-slate-600">{d}</p>
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}

/* ---------------- Feature tabs ---------------- */

const tabs: {
  key: string;
  label: string;
  icon: LucideIcon;
  title: string;
  points: string[];
  tone: string;
}[] = [
  {
    key: 'inbox',
    label: 'Inbox',
    icon: Inbox,
    title: 'Every WhatsApp and email in one shared inbox',
    points: [
      'Requests go to the right company and person by themselves',
      'One tap turns a message into a job',
      'Saved replies, templates and the cost of a WhatsApp before you send',
    ],
    tone: 'from-emerald-500 to-teal-500',
  },
  {
    key: 'work',
    label: 'Jobs & approvals',
    icon: Workflow,
    title: 'Every job has an owner, a deadline and a next step',
    points: [
      'Workflows you build by dragging, typing or talking',
      'Approve quotes, purchases and leave from WhatsApp',
      'Warnings before a deadline slips, then escalation with a summary',
    ],
    tone: 'from-indigo-500 to-violet-500',
  },
  {
    key: 'money',
    label: 'Money',
    icon: CircleDollarSign,
    title: 'Quotes, invoices and the books, without retyping',
    points: [
      'Quotes clients accept and sign on WhatsApp',
      'VAT invoices, payment links and polite reminders',
      'Books, bank matching and VAT201 that update themselves',
    ],
    tone: 'from-amber-500 to-orange-500',
  },
  {
    key: 'people',
    label: 'People & payroll',
    icon: Users,
    title: 'Leave, timesheets and payroll for South Africa',
    points: [
      'Leave with the BCEA built in, approved in one tap',
      'PAYE, UIF and SDL with current SARS tables',
      'Payslips, EMP201 and IRP5 on web and phone',
    ],
    tone: 'from-sky-500 to-cyan-500',
  },
];

export function FeatureTabs() {
  const [active, setActive] = useState('inbox');
  const tab = tabs.find((t) => t.key === active) ?? tabs[0]!;
  return (
    <section className="bg-slate-50" id="product">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <Eyebrow tone="indigo">One hub, 44 modules</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Replace five tools with one you’ll actually use
          </h2>
        </div>
        <div
          role="tablist"
          aria-label="What it does"
          className="mx-auto mt-10 flex max-w-2xl flex-wrap justify-center gap-2"
        >
          {tabs.map((t) => (
            <button
              key={t.key}
              role="tab"
              type="button"
              aria-selected={t.key === active}
              onClick={() => setActive(t.key)}
              className={`inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold transition ${
                t.key === active
                  ? 'bg-slate-900 text-white shadow'
                  : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:ring-slate-300'
              }`}
            >
              <t.icon aria-hidden className="h-4 w-4" /> {t.label}
            </button>
          ))}
        </div>
        <div
          role="tabpanel"
          className="mt-8 grid items-center gap-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200 md:grid-cols-2 md:p-10"
        >
          <div>
            <h3 className="text-2xl font-bold text-slate-900">{tab.title}</h3>
            <ul className="mt-5 flex flex-col gap-3">
              {tab.points.map((p) => (
                <li key={p} className="flex gap-3 text-slate-700">
                  <Check aria-hidden className="mt-0.5 h-5 w-5 shrink-0 text-emerald-500" /> {p}
                </li>
              ))}
            </ul>
            <Link
              to="/sign-up"
              className="mt-6 inline-flex items-center gap-1 font-semibold text-emerald-700 hover:underline"
            >
              Try it free <ArrowRight aria-hidden className="h-4 w-4" />
            </Link>
          </div>
          <TabVisual tone={tab.tone} kind={tab.key} />
        </div>
      </div>
    </section>
  );
}

function TabVisual({ tone, kind }: { tone: string; kind: string }) {
  const rows: Record<string, [string, string, string][]> = {
    inbox: [
      ['Thabo · WhatsApp', 'Wi-Fi down at the Soweto office', 'New'],
      ['Lerato · Email', 'Quote for 12 laptops', 'Job #1043'],
      ['Sipho · WhatsApp', 'Printer jammed again', 'Assigned'],
    ],
    work: [
      ['Install network · Rosebank', 'Due today 14:00', 'On track'],
      ['Quote Q-318 · R 4 600', 'Waiting for Muzi', 'Approve'],
      ['Server move · Midrand', 'Due tomorrow', 'At risk'],
    ],
    money: [
      ['INV-2207 · Ndlovu Attorneys', 'R 4 600', 'Paid'],
      ['INV-2208 · Mokoena Build', 'R 18 250', 'Due in 3 days'],
      ['VAT201 · November', 'R 12 940', 'Ready'],
    ],
    people: [
      ['Lerato M. · Annual leave', '2–6 Feb', 'Approved'],
      ['Pay run · January', '14 people', 'Finalised'],
      ['Sipho D. · Timesheet', '41.5 h', 'Submitted'],
    ],
  };
  return (
    <div className={`rounded-2xl bg-gradient-to-br ${tone} p-1.5 shadow-xl`}>
      <div className="rounded-xl bg-white p-4">
        <ul className="flex flex-col divide-y divide-slate-100">
          {(rows[kind] ?? []).map(([a, b, c]) => (
            <li key={a} className="flex items-center gap-3 py-3">
              <span
                className={`grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-to-br ${tone} text-sm font-bold text-white`}
                aria-hidden
              >
                {a.charAt(0)}
              </span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-semibold text-slate-900">{a}</p>
                <p className="truncate text-xs text-slate-500">{b}</p>
              </div>
              <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                {c}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}

/* ---------------- Groups ---------------- */

export function Groups() {
  return (
    <section className="relative overflow-hidden bg-[#071a2f] text-white">
      <div
        aria-hidden
        className="pointer-events-none absolute -left-40 top-0 h-[480px] w-[480px] rounded-full bg-[radial-gradient(closest-side,rgba(20,184,166,0.3),transparent)]"
      />
      <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 py-20 lg:grid-cols-2">
        <div>
          <Eyebrow>Built for groups of companies</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">
            Run three companies like one. Each still looks like itself.
          </h2>
          <p className="mt-4 text-slate-300">
            Every company keeps its own brand, web address, inbox, invoice numbers and staff. The
            group shares clients, sets the rules and sees everything on one dashboard, with the
            books consolidated.
          </p>
          <ul className="mt-6 grid gap-3 sm:grid-cols-2">
            {[
              'One sign-in for every company',
              'Work sent between companies',
              'Group rules and approvals',
              'Consolidated books',
            ].map((t) => (
              <li key={t} className="flex items-center gap-2 text-slate-200">
                <CheckCircle2 aria-hidden className="h-5 w-5 text-emerald-400" /> {t}
              </li>
            ))}
          </ul>
        </div>
        <div
          className="relative mx-auto w-full max-w-md"
          role="img"
          aria-label="A holding company with three companies, all connected"
        >
          <div className="mx-auto w-56 rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-500 p-4 text-center font-semibold text-slate-900 shadow-xl">
            <Network aria-hidden className="mx-auto mb-1 h-6 w-6" /> Your group
          </div>
          <div className="mx-auto h-8 w-px bg-white/30" />
          <div className="grid grid-cols-3 gap-3">
            {[
              ['IT services', 'from-indigo-400 to-violet-500', Laptop],
              ['Software', 'from-sky-400 to-cyan-500', Workflow],
              ['Construction', 'from-amber-400 to-orange-500', HardHat],
            ].map(([n, g, Icon]) => {
              const I = Icon as LucideIcon;
              return (
                <div
                  key={n as string}
                  className={`rounded-2xl bg-gradient-to-br ${g as string} p-3 text-center text-sm font-semibold text-white shadow-lg`}
                >
                  <I aria-hidden className="mx-auto mb-1 h-5 w-5" /> {n as string}
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
}

/* ---------------- Industries ---------------- */

export function Industries() {
  const list: [LucideIcon, string, string, string][] = [
    [
      Laptop,
      'IT support',
      'Tickets from WhatsApp, client devices, support hours left',
      'bg-indigo-100 text-indigo-700',
    ],
    [
      HardHat,
      'Construction',
      'Variations approved on WhatsApp, site logs, snags',
      'bg-amber-100 text-amber-800',
    ],
    [
      Building2,
      'Property',
      'Leases, repairs approved by owners in one tap',
      'bg-sky-100 text-sky-700',
    ],
    [
      Truck,
      'Logistics',
      'Dispatch board, driver app, proof of delivery',
      'bg-emerald-100 text-emerald-700',
    ],
    [
      Scale,
      'Professional services',
      'Key dates, FICA documents, time billing',
      'bg-violet-100 text-violet-700',
    ],
    [Store, 'Retail', 'Stock per shop, reorders, staff leave', 'bg-rose-100 text-rose-700'],
    [
      Stethoscope,
      'Healthcare practices',
      'Bookings, compliance checks, documents',
      'bg-teal-100 text-teal-700',
    ],
    [
      Wallet,
      'Any business',
      'Inbox, jobs, approvals, quotes and invoices',
      'bg-slate-200 text-slate-700',
    ],
  ];
  return (
    <section className="bg-white" id="industries">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div className="max-w-xl">
            <Eyebrow tone="amber">16 industries ready</Eyebrow>
            <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
              Set up for how your trade works
            </h2>
          </div>
          <Link
            to="/build"
            className="inline-flex items-center gap-1 font-semibold text-emerald-700 hover:underline"
          >
            Build a hub for my business <ArrowRight aria-hidden className="h-4 w-4" />
          </Link>
        </div>
        <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {list.map(([Icon, t, d, c]) => (
            <div
              key={t}
              className="group rounded-2xl border border-slate-200 p-5 transition hover:-translate-y-0.5 hover:shadow-lg"
            >
              <span className={`grid h-11 w-11 place-items-center rounded-xl ${c}`}>
                <Icon aria-hidden className="h-5 w-5" />
              </span>
              <h3 className="mt-4 font-semibold text-slate-900">{t}</h3>
              <p className="mt-1 text-sm text-slate-600">{d}</p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/* ---------------- Comparison ---------------- */

export function Comparison() {
  const rows: [string, boolean, boolean][] = [
    ['Every WhatsApp and email in one place', false, true],
    ['Each job has one owner and a deadline', false, true],
    ['Approvals from your phone or WhatsApp', false, true],
    ['Warned before work runs late', false, true],
    ['VAT invoices, books and payroll for SA', false, true],
    ['One view across all your companies', false, true],
  ];
  return (
    <section className="bg-slate-50">
      <div className="mx-auto max-w-4xl px-4 py-20">
        <div className="text-center">
          <Eyebrow tone="indigo">Before and after</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Chats and spreadsheets vs one hub
          </h2>
        </div>
        <div className="mt-10 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="bg-slate-900 text-white">
                <th className="p-4 font-semibold">What you need</th>
                <th className="p-4 text-center font-semibold">WhatsApp groups + spreadsheets</th>
                <th className="p-4 text-center font-semibold text-emerald-300">Unified Work Hub</th>
              </tr>
            </thead>
            <tbody>
              {rows.map(([t, a, b]) => (
                <tr key={t} className="border-t border-slate-100">
                  <td className="p-4 font-medium text-slate-800">{t}</td>
                  <td className="p-4 text-center">
                    {a ? (
                      <Check className="mx-auto h-5 w-5 text-emerald-500" />
                    ) : (
                      <X aria-label="No" className="mx-auto h-5 w-5 text-rose-400" />
                    )}
                  </td>
                  <td className="p-4 text-center">
                    {b ? (
                      <Check aria-label="Yes" className="mx-auto h-5 w-5 text-emerald-500" />
                    ) : null}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </section>
  );
}

/* ---------------- Prices ---------------- */

export function Prices({ packages }: { packages: LandingPackage[] }) {
  return (
    <section className="bg-white" id="prices">
      <div className="mx-auto max-w-6xl px-4 py-20">
        <div className="mx-auto max-w-2xl text-center">
          <Eyebrow>Prices in rand</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Simple prices. Guests are free.
          </h2>
          <p className="mt-3 text-slate-600">
            Per person a month, plus VAT. Clients, suppliers and contractors never pay. Change or
            stop any time.
          </p>
        </div>
        {packages.length > 0 ? (
          <div className="mt-12 grid gap-6 md:grid-cols-3">
            {packages.map((p, i) => {
              const featured = packages.length > 1 && i === 1;
              return (
                <div
                  key={p.key}
                  className={`relative flex flex-col gap-3 rounded-3xl p-7 ${
                    featured
                      ? 'bg-slate-900 text-white shadow-2xl ring-2 ring-emerald-400'
                      : 'bg-white ring-1 ring-slate-200'
                  }`}
                >
                  {featured ? (
                    <span className="absolute -top-3 left-7 rounded-full bg-emerald-400 px-3 py-1 text-xs font-bold text-slate-900">
                      Most popular
                    </span>
                  ) : null}
                  <h3 className="text-lg font-semibold">{p.name}</h3>
                  <p>
                    <span className="text-4xl font-extrabold">{rand(p.price_per_seat)}</span>
                    <span className={featured ? 'text-slate-300' : 'text-slate-500'}>
                      {' '}
                      /person/month
                    </span>
                  </p>
                  {p.description ? (
                    <p className={`text-sm ${featured ? 'text-slate-300' : 'text-slate-600'}`}>
                      {p.description}
                    </p>
                  ) : null}
                  {p.min_seats > 1 ? (
                    <p className="text-xs opacity-75">From {p.min_seats} people.</p>
                  ) : null}
                  <Link to="/sign-up" className={`mt-auto ${featured ? primaryBtn : darkBtn}`}>
                    Start free
                  </Link>
                </div>
              );
            })}
          </div>
        ) : (
          <div className="mx-auto mt-10 max-w-md rounded-2xl bg-slate-50 p-6 text-center ring-1 ring-slate-200">
            <p className="font-semibold text-slate-900">Prices are on their way.</p>
            <p className="mt-1 text-sm text-slate-600">Start free meanwhile: no card needed.</p>
            <Link to="/sign-up" className={`mt-4 ${primaryBtn}`}>
              Start free
            </Link>
          </div>
        )}
      </div>
    </section>
  );
}

/* ---------------- Trust ---------------- */

export function Trust() {
  const items: [LucideIcon, string, string][] = [
    [MapPin, 'Hosted in South Africa', 'Your data stays in the country.'],
    [ShieldCheck, 'POPIA by design', 'See, export or delete personal information in the app.'],
    [Lock, 'Protected by design', 'Two-step sign-in, encryption, each customer kept apart.'],
    [Sparkles, 'AI drafts, people approve', 'Nothing you write is used to train AI.'],
  ];
  return (
    <section className="bg-gradient-to-br from-emerald-50 via-white to-indigo-50">
      <div className="mx-auto max-w-6xl px-4 py-16">
        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
          {items.map(([Icon, t, d]) => (
            <div key={t} className="flex gap-3">
              <span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white text-emerald-600 shadow-sm ring-1 ring-slate-200">
                <Icon aria-hidden className="h-5 w-5" />
              </span>
              <div>
                <h3 className="font-semibold text-slate-900">{t}</h3>
                <p className="text-sm text-slate-600">{d}</p>
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/* ---------------- FAQ ---------------- */

export function Faq() {
  return (
    <section className="bg-white" id="faq">
      <div className="mx-auto max-w-3xl px-4 py-20">
        <div className="text-center">
          <Eyebrow>Questions</Eyebrow>
          <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
            Frequently asked questions
          </h2>
        </div>
        <div className="mt-10 flex flex-col gap-3">
          {faqs.map(([q, a]) => (
            <details
              key={q}
              className="group rounded-2xl border border-slate-200 p-5 open:shadow-sm"
            >
              <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-slate-900">
                {q}
                <ChevronDown
                  aria-hidden
                  className="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-180"
                />
              </summary>
              <p className="mt-3 text-slate-600">{a}</p>
            </details>
          ))}
        </div>
      </div>
    </section>
  );
}

/* ---------------- Final CTA ---------------- */

export function FinalCta({ whatsapp }: { whatsapp: string | null }) {
  return (
    <section className="bg-white px-4 pb-20">
      <div className="relative mx-auto max-w-6xl overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-500 via-teal-500 to-indigo-600 px-6 py-14 text-center text-white shadow-2xl sm:px-12">
        <div
          aria-hidden
          className="pointer-events-none absolute -right-20 -top-20 h-72 w-72 rounded-full bg-white/10"
        />
        <div
          aria-hidden
          className="pointer-events-none absolute -bottom-24 -left-16 h-72 w-72 rounded-full bg-white/10"
        />
        <h2 className="relative text-3xl font-extrabold tracking-tight sm:text-4xl">
          Stop chasing. Start seeing.
        </h2>
        <p className="relative mx-auto mt-3 max-w-xl text-emerald-50">
          Your hub is ready in a minute. Free to try, no card, and you can bring your team in today.
        </p>
        <div className="relative mt-8 flex flex-wrap justify-center gap-3">
          <Link
            to="/sign-up"
            className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-white px-6 font-semibold text-slate-900 shadow-lg"
          >
            Start free <ArrowRight aria-hidden className="h-5 w-5" />
          </Link>
          <button type="button" onClick={bookDemo} className={ghostBtn}>
            <CalendarDays aria-hidden className="h-5 w-5" /> Book a demo
          </button>
          {whatsapp ? (
            <a href={whatsapp} target="_blank" rel="noopener noreferrer" className={ghostBtn}>
              <MessageCircle aria-hidden className="h-5 w-5" /> WhatsApp us
            </a>
          ) : null}
        </div>
        <p className="relative mt-6 flex flex-wrap justify-center gap-x-5 gap-y-1 text-sm text-emerald-50">
          {['No card needed', 'Set up in a day', 'Cancel any time'].map((t) => (
            <span key={t} className="inline-flex items-center gap-1">
              <Check aria-hidden className="h-4 w-4" /> {t}
            </span>
          ))}
        </p>
      </div>
    </section>
  );
}
