import type { ReactNode } from 'react';
import { Briefcase, CheckCircle2, MapPin, Receipt, ShieldCheck } from 'lucide-react';
import { t } from '@uwh/i18n';
import { CompanyMark } from '../../lib/branding';
import { useBranding } from '../../lib/branding-context';
import { BrandMark } from '../../components/brand/BrandMark';

export type AuthAside = 'signin' | 'signup' | 'reset' | 'join';

/**
 * Account pages (Sprint 55B): the form on the left, and on wide screens a panel on the right
 * that says what is waiting for you. On a company's own address the panel wears the company's
 * colours and name and never advertises Unified Work Hub to its clients (UX principles).
 */
export function AuthLayout({
  title,
  intro,
  children,
  footer,
  aside,
}: {
  title: string;
  intro?: ReactNode;
  children?: ReactNode;
  footer?: ReactNode;
  aside?: AuthAside;
}) {
  const { company } = useBranding();
  const kind: AuthAside = aside ?? guessAside(title);
  return (
    <div className="grid min-h-screen bg-background lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
      <div className="flex flex-col px-5 py-6 sm:px-10">
        {/* Clients see the company, not Unified Work Hub (UX principles). */}
        <p className="flex items-center gap-2 font-bold">
          <CompanyMark company={company} />
          {company?.name ?? t('app.name')}
        </p>
        <main className="uwh-auth mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
          <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
          {intro ? <div className="mt-2 text-text-muted">{intro}</div> : null}
          {children ? <div className="mt-7">{children}</div> : null}
          {footer ? <div className="mt-6 text-sm">{footer}</div> : null}
        </main>
        <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-text-muted">
          <span className="inline-flex items-center gap-1">
            <ShieldCheck aria-hidden className="h-3.5 w-3.5" /> Protected with two-step sign-in
          </span>
          <span className="inline-flex items-center gap-1">
            <MapPin aria-hidden className="h-3.5 w-3.5" /> Hosted in South Africa · POPIA
          </span>
        </p>
      </div>
      {company ? <CompanyAside name={company.name} kind={kind} /> : <PlatformAside kind={kind} />}
    </div>
  );
}

function guessAside(title: string): AuthAside {
  const t = title.toLowerCase();
  if (t.includes('password')) return 'reset';
  if (t.startsWith('join')) return 'join';
  if (t.includes('business') || t.includes('how do you want')) return 'signup';
  return 'signin';
}

const asideCopy: Record<AuthAside, { eyebrow: string; title: string; body: string }> = {
  signin: {
    eyebrow: 'Welcome back',
    title: 'Your whole business, right where you left it.',
    body: 'Jobs, messages, approvals and money for every company you run, on the web, your phone and WhatsApp.',
  },
  signup: {
    eyebrow: 'Your hub in a minute',
    title: 'Tell us what you do. We’ll set it up for you.',
    body: 'Your words, job forms, workflows and roles, ready in a minute. Nothing changes until you approve it.',
  },
  reset: {
    eyebrow: 'It happens to everyone',
    title: 'Back in in a minute, safely.',
    body: 'We email a link that works once and expires soon. Your work is safe and waiting.',
  },
  join: {
    eyebrow: 'Your team is waiting',
    title: 'Everything you need for work, in one place.',
    body: 'See your jobs, reply to clients, ask for leave and get paid, from your phone or computer.',
  },
};

function PlatformAside({ kind }: { kind: AuthAside }) {
  const copy = asideCopy[kind];
  return (
    <aside className="relative hidden overflow-hidden bg-[#071a2f] text-white lg:flex lg:flex-col lg:justify-center lg:px-14">
      <div
        aria-hidden
        className="pointer-events-none absolute -right-24 -top-24 h-[480px] w-[480px] rounded-full bg-[radial-gradient(closest-side,rgba(16,185,129,0.35),transparent)]"
      />
      <div
        aria-hidden
        className="pointer-events-none absolute -bottom-32 -left-20 h-[420px] w-[420px] rounded-full bg-[radial-gradient(closest-side,rgba(99,102,241,0.3),transparent)]"
      />
      <div className="relative max-w-lg">
        <p className="mb-10 flex items-center gap-2 text-lg font-bold">
          <BrandMark className="h-9 w-9" /> Unified Work Hub
        </p>
        <p className="text-sm font-semibold text-emerald-300">{copy.eyebrow}</p>
        <p className="mt-3 text-4xl font-extrabold leading-tight tracking-tight">{copy.title}</p>
        <p className="mt-4 text-slate-300">{copy.body}</p>
        {kind === 'signup' ? <SignUpPromises /> : <TodayCards />}
      </div>
    </aside>
  );
}

function TodayCards() {
  const cards: [ReactNode, string, string, string][] = [
    [
      <Briefcase key="j" className="h-5 w-5" />,
      '6 jobs today',
      '1 needs attention',
      'bg-indigo-100 text-indigo-700',
    ],
    [
      <CheckCircle2 key="a" className="h-5 w-5" />,
      '2 approvals waiting',
      'Approve from WhatsApp',
      'bg-emerald-100 text-emerald-700',
    ],
    [
      <Receipt key="v" className="h-5 w-5" />,
      'VAT201 ready',
      'R 12 940 for November',
      'bg-amber-100 text-amber-700',
    ],
  ];
  return (
    <ul className="mt-10 flex flex-col gap-3" aria-hidden>
      {cards.map(([icon, t1, t2, c], i) => (
        <li
          key={t1}
          className="flex items-center gap-3 rounded-2xl bg-white p-4 text-slate-900 shadow-xl"
          style={{ marginLeft: `${i * 28}px` }}
        >
          <span className={`grid h-10 w-10 place-items-center rounded-xl ${c}`}>{icon}</span>
          <div>
            <p className="font-semibold">{t1}</p>
            <p className="text-sm text-slate-500">{t2}</p>
          </div>
        </li>
      ))}
    </ul>
  );
}

function SignUpPromises() {
  return (
    <ul className="mt-10 grid gap-3 sm:grid-cols-2">
      {[
        'Free trial, no card',
        'Money back on your first month',
        'We move your data in, free',
        'Cancel in one click',
      ].map((p) => (
        <li
          key={p}
          className="flex items-center gap-2 rounded-xl bg-white/10 px-4 py-3 text-sm font-medium ring-1 ring-white/15"
        >
          <CheckCircle2 aria-hidden className="h-5 w-5 shrink-0 text-emerald-400" /> {p}
        </li>
      ))}
    </ul>
  );
}

/** A company's own sign-in: its colour and name, plain words, no advertising. */
function CompanyAside({ name, kind }: { name: string; kind: AuthAside }) {
  const title =
    kind === 'reset'
      ? 'Back in in a minute.'
      : kind === 'join'
        ? `Welcome to ${name}.`
        : `Welcome back to ${name}.`;
  return (
    <aside className="relative hidden overflow-hidden bg-brand text-brand-contrast lg:flex lg:flex-col lg:justify-center lg:px-14">
      <div
        aria-hidden
        className="pointer-events-none absolute -right-24 -top-24 h-[420px] w-[420px] rounded-full bg-white/10"
      />
      <div
        aria-hidden
        className="pointer-events-none absolute -bottom-28 -left-16 h-[360px] w-[360px] rounded-full bg-black/10"
      />
      <div className="relative max-w-lg">
        <p className="text-4xl font-extrabold leading-tight tracking-tight">{title}</p>
        <p className="mt-4 opacity-90">Your jobs, messages and approvals, all in one place.</p>
      </div>
    </aside>
  );
}

/** Message for the whole form, read out by screen readers. */
export function FormMessage({
  message,
  tone = 'danger',
}: {
  message?: string | undefined;
  tone?: 'danger' | 'success';
}) {
  if (!message) return null;
  return (
    <p
      role={tone === 'danger' ? 'alert' : 'status'}
      className={`rounded-md px-3 py-2 text-sm ${tone === 'danger' ? 'bg-red-50 text-danger' : 'bg-green-50 text-success'}`}
    >
      {message}
    </p>
  );
}
