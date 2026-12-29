import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Check, MessageCircle } from 'lucide-react';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { waLink } from '../../lib/whatsapp';
import { FormMessage } from '../auth/AuthLayout';
import { WebsiteBot } from './WebsiteBot';
import { bookDemo, faqJsonLd } from './landingContent';
import {
  Faq,
  FeatureTabs,
  FinalCta,
  Groups,
  Hero,
  HowItWorks,
  Industries,
  Prices,
  WorksWith,
} from './Landing';
import { ChaosCost, DayBeforeAfter, FrustrationPicker, RiskFree } from './Connect';
import { useHumanCheck } from '../../lib/humanCheck';

interface WebsitePackage {
  key: string;
  name: string;
  description: string | null;
  price_per_seat: number;
  min_seats: number;
  trial_days: number;
}

interface Options {
  trial: { on: boolean; days: number };
  packages?: WebsitePackage[];
  whatsapp?: { number: string; hours: string } | null;
}

function useOptions() {
  return useQuery({
    queryKey: ['sign-up-options'],
    retry: false,
    queryFn: async () => unwrap(await api.GET('/sign-up/options')).data as unknown as Options,
  });
}

const starters = [
  {
    label: 'IT support',
    text: 'We fix laptops, printers and networks for small offices in Soweto and Joburg.',
  },
  {
    label: 'Building',
    text: 'We build and renovate homes in Pretoria, with subcontractors on site.',
  },
  {
    label: 'Property',
    text: 'We manage 120 rental flats in Durban for owners: leases, repairs and inspections.',
  },
  {
    label: 'Deliveries',
    text: 'We deliver building materials across Gauteng with six bakkies and a truck.',
  },
  {
    label: 'Law firm',
    text: 'We’re a small law firm in Cape Town: conveyancing, estates and litigation.',
  },
];

function Shell({ children, dark = false }: { children: ReactNode; dark?: boolean }) {
  const options = useOptions();
  const wa = options.data?.whatsapp;
  return (
    <div className="min-h-screen bg-background text-text">
      <header
        className={`sticky top-0 z-20 border-b backdrop-blur ${
          dark ? 'border-white/10 bg-[#071a2f]/90 text-white' : 'border-border bg-surface/95'
        }`}
      >
        <nav aria-label="Website" className="mx-auto flex max-w-6xl items-center gap-5 px-4 py-3">
          <Link to="/" className="flex items-center gap-2 font-bold">
            <span className="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-emerald-400 to-teal-500 font-extrabold text-slate-900">
              U
            </span>
            Unified Work Hub
          </Link>
          <span className="flex-1" />
          {[
            ['/#product', 'Product'],
            ['/#industries', 'Industries'],
            ['/#prices', 'Prices'],
            ['/#faq', 'FAQ'],
          ].map(([href, label]) => (
            <a
              key={href}
              href={href}
              className="hidden text-sm font-medium opacity-90 hover:opacity-100 md:inline"
            >
              {label}
            </a>
          ))}
          <Link to="/find-workspace" className="hidden text-sm font-medium sm:inline">
            Sign in
          </Link>
          {wa ? (
            <a
              href={waLink(wa.number, 'Hi, I’d like to know more about Unified Work Hub.')}
              target="_blank"
              rel="noopener noreferrer"
              className="hidden items-center gap-1 text-sm font-medium lg:inline-flex"
            >
              <MessageCircle aria-hidden className="h-4 w-4" /> WhatsApp
            </a>
          ) : null}
          <button
            type="button"
            onClick={bookDemo}
            className="hidden text-sm font-semibold sm:inline"
          >
            Book a demo
          </button>
          <Link
            to="/sign-up"
            className="inline-flex min-h-10 items-center rounded-lg bg-gradient-to-r from-emerald-500 to-teal-500 px-4 text-sm font-semibold text-white shadow"
          >
            Start free
          </Link>
        </nav>
      </header>
      <main>{children}</main>
      <WebsiteBot whatsapp={wa} />
      <footer className="border-t border-border bg-surface">
        <div className="mx-auto flex max-w-6xl flex-wrap gap-4 px-4 py-6 text-sm text-text-muted">
          <span>Made in South Africa by Gatsheni Holdings.</span>
          <span className="flex-1" />
          <Link to="/sign-up">Start free</Link>
          <Link to="/find-workspace">Sign in</Link>
          <Link to="/status">Status</Link>
          <Link to="/privacy">Privacy</Link>
          <Link to="/security">Security</Link>
          <span>POPIA: your data stays yours; never used to train AI.</span>
        </div>
      </footer>
    </div>
  );
}

/**
 * The website (Sprint 30A, ADR-0078): what it does in plain words, South
 * African examples, rand prices with VAT, and "build my hub": a working hub
 * from a few sentences, with no email until you want to keep it.
 */
export function WebsiteHome() {
  const options = useOptions();
  const trial = options.data?.trial;
  const packages = (options.data?.packages ?? []).filter((p) => p.price_per_seat > 0);
  const wa = options.data?.whatsapp;
  // The trial length is set in HQ; 30 days is the launch recommendation when it is off.
  const trialDays = trial?.on ? trial.days : 30;
  const waUrl = wa ? waLink(wa.number, 'Hi, I’d like to know more about Unified Work Hub.') : null;
  useEffect(() => {
    document.title =
      'Unified Work Hub: WhatsApp, jobs, approvals, invoices and payroll for South African businesses';
    const script = document.createElement('script');
    script.type = 'application/ld+json';
    script.text = faqJsonLd();
    document.head.appendChild(script);
    return () => script.remove();
  }, []);
  return (
    <Shell dark>
      <Hero trialDays={trialDays} />
      <WorksWith />
      <FrustrationPicker />
      <DayBeforeAfter />
      <HowItWorks />
      <FeatureTabs />
      <ChaosCost />
      <Groups />
      <Industries />
      <RiskFree trialDays={trialDays} whatsapp={waUrl} />
      <Prices packages={packages} />
      <Faq />
      <FinalCta whatsapp={waUrl} />
    </Shell>
  );
}

/** "Build my hub": a working hub from a few sentences (Sprint 30A). */
export function BuildPage() {
  const initial =
    typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('words') : null;
  const [words, setWords] = useState(initial ?? '');
  const [name, setName] = useState('');
  const form = useSubmit();
  const options = useOptions();
  const check = useHumanCheck(form);

  async function build(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const honeypot = String(new FormData(e.currentTarget).get('website') ?? '');
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/website/demo', {
          body: {
            description: words.trim(),
            company_name: name.trim() || null,
            website: honeypot,
            ...check.body,
          } as never,
        }),
      ),
    );
    if (r) {
      const next = encodeURIComponent('/setup?from=sign-up');
      window.location.assign(
        `${r.workspace_url}sign-in/continue?code=${encodeURIComponent(r.handoff_code)}&next=${next}`,
      );
    }
  }

  return (
    <Shell>
      <section className="mx-auto flex max-w-2xl flex-col gap-5 px-4 py-12">
        <h1 className="text-3xl font-bold">Build my hub</h1>
        <p className="text-text-muted">
          Tell us what your business does. We set up a hub in your words, with job forms and starter
          workflows, and you check it before anything changes. No email needed until you want to
          keep it.
        </p>
        <form className="flex flex-col gap-4" onSubmit={(e) => void build(e)} noValidate>
          <label className="flex flex-col gap-1.5 font-semibold">
            What does your business do?
            <textarea
              rows={4}
              maxLength={600}
              value={words}
              onChange={(e) => setWords(e.target.value)}
              placeholder="For example: we fix laptops and networks for small offices in Soweto."
              className="rounded-md border border-border bg-surface p-3 font-normal"
            />
          </label>
          <div className="flex flex-wrap gap-1.5" aria-label="Examples">
            {starters.map((s) => (
              <button
                key={s.label}
                type="button"
                onClick={() => setWords(s.text)}
                className="min-h-8 rounded-full border border-border px-3 text-xs"
              >
                {s.label}
              </button>
            ))}
          </div>
          <label className="flex flex-col gap-1.5 font-semibold">
            Business name <span className="font-normal text-text-muted">(optional)</span>
            <input
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
            />
          </label>
          {/* Left empty by people; bots fill it in. */}
          <input
            name="website"
            tabIndex={-1}
            autoComplete="off"
            aria-hidden
            className="absolute -left-[9999px] h-px w-px opacity-0"
            defaultValue=""
          />
          <FormMessage
            message={form.message ?? form.fieldErrors.company_name ?? form.fieldErrors.description}
          />
          {check.widget}
          <button
            type="submit"
            disabled={words.trim().length < 10 || form.busy || check.waiting}
            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-md bg-brand font-semibold text-brand-contrast disabled:opacity-50"
          >
            {form.busy ? 'Building your hub…' : 'Build my hub'}
          </button>
          <ul className="flex flex-col gap-1 text-sm text-text-muted">
            {[
              'Ready in about a minute',
              options.data?.trial.on
                ? `${options.data.trial.days} days free if you keep it; no card`
                : 'Free to try; no card',
              'Your words go to our AI only to suggest a setup, never to train it',
            ].map((t) => (
              <li key={t} className="flex items-center gap-2">
                <Check aria-hidden className="h-4 w-4 text-success" /> {t}
              </li>
            ))}
          </ul>
        </form>
      </section>
    </Shell>
  );
}
