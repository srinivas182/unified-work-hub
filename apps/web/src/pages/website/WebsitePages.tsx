import { useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRight,
  Building2,
  Check,
  HardHat,
  Laptop,
  MessageCircle,
  Scale,
  ShieldCheck,
  Sparkles,
  Truck,
  Workflow,
} from 'lucide-react';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { rand } from '../../lib/plan';
import { waLink } from '../../lib/whatsapp';
import { FormMessage } from '../auth/AuthLayout';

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

function Shell({ children }: { children: ReactNode }) {
  const options = useOptions();
  const wa = options.data?.whatsapp;
  return (
    <div className="min-h-screen bg-background text-text">
      <header className="sticky top-0 z-10 border-b border-border bg-surface/95 backdrop-blur">
        <nav aria-label="Website" className="mx-auto flex max-w-6xl items-center gap-4 px-4 py-3">
          <Link to="/" className="flex items-center gap-2 font-bold">
            <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand text-brand-contrast">
              U
            </span>
            Unified Work Hub
          </Link>
          <span className="flex-1" />
          <a href="/#prices" className="hidden text-sm sm:inline">
            Prices
          </a>
          <Link to="/find-workspace" className="hidden text-sm sm:inline">
            Sign in
          </Link>
          {wa ? (
            <a
              href={waLink(wa.number, 'Hi, I’d like to know more about Unified Work Hub.')}
              target="_blank"
              rel="noopener noreferrer"
              className="hidden items-center gap-1 text-sm sm:inline-flex"
            >
              <MessageCircle aria-hidden className="h-4 w-4" /> WhatsApp us
            </a>
          ) : null}
          <Link
            to="/build"
            className="inline-flex min-h-10 items-center rounded-md bg-brand px-3 text-sm font-semibold text-brand-contrast"
          >
            Build my hub
          </Link>
        </nav>
      </header>
      <main>{children}</main>
      {wa ? (
        <a
          href={waLink(wa.number, 'Hi, I’d like to know more about Unified Work Hub.')}
          target="_blank"
          rel="noopener noreferrer"
          aria-label={`Chat with us on WhatsApp (${wa.hours})`}
          title={wa.hours}
          className="fixed bottom-5 right-5 z-20 grid h-14 w-14 place-items-center rounded-full bg-[#25D366] text-white shadow-lg"
        >
          <MessageCircle aria-hidden className="h-7 w-7" />
        </a>
      ) : null}
      <footer className="border-t border-border bg-surface">
        <div className="mx-auto flex max-w-6xl flex-wrap gap-4 px-4 py-6 text-sm text-text-muted">
          <span>Made in South Africa by Gatsheni Holdings.</span>
          <span className="flex-1" />
          <Link to="/sign-up">Start free</Link>
          <Link to="/find-workspace">Sign in</Link>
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
  return (
    <Shell>
      <section className="mx-auto grid max-w-6xl gap-8 px-4 py-14 md:grid-cols-2 md:py-20">
        <div className="flex flex-col gap-5">
          <h1 className="text-4xl font-bold leading-tight md:text-5xl">
            WhatsApp, email, jobs and approvals for every company in your group. One hub.
          </h1>
          <p className="text-lg text-text-muted">
            Tell us what your business does. In a minute you have a hub set up in your words, with
            your job forms and starter workflows. Change anything later by dragging, typing or
            talking.
          </p>
          <div className="flex flex-wrap gap-3">
            <Link
              to="/build"
              className="inline-flex min-h-12 items-center gap-2 rounded-md bg-brand px-5 font-semibold text-brand-contrast"
            >
              <Sparkles aria-hidden className="h-5 w-5" /> Build my hub
            </Link>
            <Link
              to="/sign-up"
              className="inline-flex min-h-12 items-center rounded-md border border-border bg-surface px-5 font-semibold"
            >
              Start free
            </Link>
          </div>
          <p className="text-sm text-text-muted">
            {trial?.on ? `${trial.days} days free, everything included. ` : ''}No card needed. Rand
            prices, VAT invoices, POPIA by design.
          </p>
        </div>
        <QuickBuild />
      </section>

      <section className="border-y border-border bg-surface">
        <div className="mx-auto grid max-w-6xl gap-6 px-4 py-12 md:grid-cols-3">
          {[
            ['1', 'Describe your business', 'A few sentences, or tap an example. No email yet.'],
            [
              '2',
              'Check your hub',
              'Your words, job forms and workflows, ready in a minute. Keep what fits.',
            ],
            [
              '3',
              'Work from day one',
              'WhatsApp and email land in one inbox, become jobs, and get approved on the phone.',
            ],
          ].map(([n, t, d]) => (
            <div key={n} className="flex gap-3">
              <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand/10 font-bold text-brand">
                {n}
              </span>
              <div>
                <h2 className="font-semibold">{t}</h2>
                <p className="text-sm text-text-muted">{d}</p>
              </div>
            </div>
          ))}
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-4 py-12">
        <h2 className="mb-6 text-2xl font-bold">Set up for how South African businesses work</h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {[
            [
              Laptop,
              'IT support',
              'Tickets from WhatsApp, client devices, support contracts with hours left.',
            ],
            [
              HardHat,
              'Building',
              'Variations approved on WhatsApp, site logs with no signal, snag lists.',
            ],
            [
              Building2,
              'Property',
              'Leases with renewal reminders, repairs approved by owners in one tap.',
            ],
            [Truck, 'Deliveries', 'Dispatch board, proof of delivery, tracking links on WhatsApp.'],
            [
              Scale,
              'Professional services',
              'Key dates, FICA documents, fixed-fee and retainer billing.',
            ],
            [
              Workflow,
              'Groups of companies',
              'Work routed between your companies, one view for the owner.',
            ],
          ].map(([Icon, t, d]) => {
            const I = Icon as typeof Laptop;
            return (
              <div key={t as string} className="rounded-xl border border-border bg-surface p-4">
                <I aria-hidden className="mb-2 h-6 w-6 text-brand" />
                <h3 className="font-semibold">{t as string}</h3>
                <p className="text-sm text-text-muted">{d as string}</p>
              </div>
            );
          })}
        </div>
      </section>

      <section id="prices" className="border-y border-border bg-surface">
        <div className="mx-auto max-w-6xl px-4 py-12">
          <h2 className="mb-1 text-2xl font-bold">Prices in rand</h2>
          <p className="mb-6 text-sm text-text-muted">
            Per person a month, plus VAT. Guests (clients, contractors) are free. Change or stop any
            time.
          </p>
          {packages.length > 0 ? (
            <div className="grid gap-4 md:grid-cols-3">
              {packages.map((p) => (
                <div
                  key={p.key}
                  className="flex flex-col gap-2 rounded-xl border border-border p-5"
                >
                  <h3 className="text-lg font-semibold">{p.name}</h3>
                  <p>
                    <span className="text-3xl font-bold">{rand(p.price_per_seat)}</span>
                    <span className="text-sm text-text-muted"> per person a month</span>
                  </p>
                  {p.description ? (
                    <p className="text-sm text-text-muted">{p.description}</p>
                  ) : null}
                  {p.min_seats > 1 ? (
                    <p className="text-xs text-text-muted">From {p.min_seats} people.</p>
                  ) : null}
                  <Link
                    to="/sign-up"
                    className="mt-auto inline-flex min-h-11 items-center justify-center rounded-md border border-border font-semibold"
                  >
                    Try free
                  </Link>
                </div>
              ))}
            </div>
          ) : (
            <p className="text-sm">
              Prices are on their way. Start free meanwhile: no card needed.
            </p>
          )}
        </div>
      </section>

      <section className="mx-auto grid max-w-6xl gap-6 px-4 py-12 md:grid-cols-2">
        <div className="flex gap-3">
          <MessageCircle aria-hidden className="h-6 w-6 shrink-0 text-brand" />
          <div>
            <h2 className="font-semibold">WhatsApp first</h2>
            <p className="text-sm text-text-muted">
              Customers write on WhatsApp; you answer from the shared inbox, turn it into a job and
              see the cost of a message before you send it.
            </p>
          </div>
        </div>
        <div className="flex gap-3">
          <ShieldCheck aria-hidden className="h-6 w-6 shrink-0 text-brand" />
          <div>
            <h2 className="font-semibold">Your data stays yours</h2>
            <p className="text-sm text-text-muted">
              Each group’s data is kept apart. AI drafts, people approve, and nothing you write is
              used to train AI. Built for POPIA.
            </p>
          </div>
        </div>
      </section>
    </Shell>
  );
}

/** The short version on the home page: a sentence and a button. */
function QuickBuild() {
  const [text, setText] = useState('');
  return (
    <form
      action="/build"
      className="flex flex-col gap-3 self-center rounded-2xl border border-border bg-surface p-5 shadow-sm"
    >
      <label htmlFor="quick-words" className="font-semibold">
        What does your business do?
      </label>
      <textarea
        id="quick-words"
        name="words"
        rows={4}
        value={text}
        onChange={(e) => setText(e.target.value)}
        placeholder="For example: we fix laptops and networks for small offices in Soweto."
        className="rounded-md border border-border bg-background p-3"
      />
      <div className="flex flex-wrap gap-1.5">
        {starters.map((s) => (
          <button
            key={s.label}
            type="button"
            onClick={() => setText(s.text)}
            className="min-h-8 rounded-full border border-border px-3 text-xs"
          >
            {s.label}
          </button>
        ))}
      </div>
      <button
        type="submit"
        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-brand font-semibold text-brand-contrast"
      >
        Build my hub <ArrowRight aria-hidden className="h-4 w-4" />
      </button>
    </form>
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

  async function build(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const honeypot = String(new FormData(e.currentTarget).get('website') ?? '');
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/website/demo', {
          body: { description: words.trim(), company_name: name.trim() || null, website: honeypot },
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
          <FormMessage message={form.message ?? form.fieldErrors.description} />
          <button
            type="submit"
            disabled={words.trim().length < 10 || form.busy}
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
