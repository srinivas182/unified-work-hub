import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { Award, CheckCircle2, ShieldCheck } from 'lucide-react';
import { getJson } from '../../lib/jobs';
import { HumanCheck } from '../../components/HumanCheck';

interface Thanks {
  thanks: { name: string; month: string; severity: string | null }[];
  rewards: Record<'low' | 'medium' | 'high' | 'critical', number>;
}

const severities = [
  ['critical', 'Critical', 'Read or change any customer’s data, or take over the platform'],
  ['high', 'High', 'Read or change another workspace’s data, or take over an account'],
  ['medium', 'Medium', 'Get round a permission inside your own workspace'],
  ['low', 'Low', 'A real weakness that’s hard to use or shows very little'],
] as const;

/** R40 000: rewards are whole rand. */
const wholeRand = (cents: number) =>
  `R${Math.round(cents / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;

const inputClass = 'min-h-10 rounded-md border border-border bg-surface px-3';

/**
 * The public security page and bug bounty (Sprint 46B, ADR-0132): how to
 * report, what we pay, the rules, the form, and the hall of thanks.
 */
export function SecurityPage() {
  const info = useQuery({
    queryKey: ['security-thanks'],
    queryFn: () => getJson<{ data: Thanks }>('security/thanks'),
  });
  const rewards = info.data?.data.rewards;
  const thanks = info.data?.data.thanks ?? [];
  const [form, setForm] = useState({
    name: '',
    email: '',
    title: '',
    details: '',
    affected: '',
    credit: true,
    website: '',
  });
  const [busy, setBusy] = useState(false);
  const [reference, setReference] = useState<string>();
  const [problem, setProblem] = useState<string>();
  // Sprint 54B: the human check, when the server asks for it.
  const [checkKey, setCheckKey] = useState<string>();
  const [humanToken, setHumanToken] = useState('');
  const ready =
    form.name.trim().length >= 2 &&
    form.email.includes('@') &&
    form.title.trim().length >= 5 &&
    form.details.trim().length >= 30;

  async function send() {
    setBusy(true);
    setProblem(undefined);
    try {
      const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
      const response = await fetch(`${origin}/api/v1/security/reports`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({
          ...form,
          affected: form.affected || null,
          ...(humanToken ? { human_check: humanToken } : {}),
        }),
      });
      const body = (await response.json().catch(() => ({}))) as {
        data?: { reference: string };
        detail?: string;
        type?: string;
        site_key?: string;
      };
      if (body.type?.endsWith('/human-check') && body.site_key) {
        setCheckKey(body.site_key);
        setHumanToken('');
      }
      if (!response.ok || !body.data) {
        setProblem(body.detail ?? 'We couldn’t send that. Please check the form and try again.');
        return;
      }
      setReference(body.data.reference);
    } finally {
      setBusy(false);
    }
  }

  const field = (key: keyof typeof form) => ({
    value: String(form[key]),
    onChange: (e: { target: { value: string } }) => setForm({ ...form, [key]: e.target.value }),
  });

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-8 px-4 py-10 text-text">
      <nav className="flex items-center justify-between text-sm">
        <Link to="/" className="font-bold">
          Unified Work Hub
        </Link>
        <span className="flex gap-4 text-text-muted">
          <Link to="/status">Status</Link>
          <Link to="/privacy">Privacy</Link>
        </span>
      </nav>
      <header className="flex items-start gap-4 rounded-xl bg-slate-900 p-6 text-white">
        <ShieldCheck aria-hidden className="h-10 w-10 shrink-0 text-emerald-300" />
        <div>
          <h1 className="text-2xl font-bold">
            Found a security problem? Tell us, and we’ll pay you.
          </h1>
          <p className="mt-1 text-sm text-slate-200">
            Businesses trust Unified Work Hub with their customers’ details, their money and their
            staff records. If you find a way in, report it here first. We reply within 3 working
            days, keep you posted until it’s fixed, and pay a reward for every confirmed finding.
          </p>
        </div>
      </header>

      <section aria-labelledby="rewards" className="flex flex-col gap-3">
        <h2 id="rewards" className="text-lg font-semibold">
          What we pay
        </h2>
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {severities.map(([key, name, what]) => (
            <li
              key={key}
              className="flex flex-col gap-1 rounded-xl border border-border bg-surface p-4"
            >
              <span className="text-xs font-semibold tracking-wide text-text-muted uppercase">
                {name}
              </span>
              <span className="text-2xl font-bold">{rewards ? wholeRand(rewards[key]) : '…'}</span>
              <span className="text-sm text-text-muted">{what}</span>
            </li>
          ))}
        </ul>
        <p className="text-sm text-text-muted">
          Rewards are a starting point: we pay more when a report is unusually clear or the impact
          is bigger. The first person to report something gets the reward.
        </p>
      </section>

      <section aria-labelledby="rules" className="grid gap-4 md:grid-cols-2">
        <div className="rounded-xl border border-border bg-surface p-4">
          <h2 id="rules" className="mb-2 font-semibold">
            Please do
          </h2>
          <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
            <li>Test only on a workspace you signed up for yourself (the free trial is fine).</li>
            <li>Stop as soon as you see someone else’s data, and tell us what you saw.</li>
            <li>Give us steps to repeat it, and a chance to fix it before you talk about it.</li>
          </ul>
        </div>
        <div className="rounded-xl border border-border bg-surface p-4">
          <h2 className="mb-2 font-semibold">Please don’t</h2>
          <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
            <li>Touch real customers’ data, slow the service down, or send spam.</li>
            <li>Trick our staff or customers, or try to get into our offices.</li>
            <li>Report missing headers or findings from scanners without showing real harm.</li>
          </ul>
        </div>
        <p className="text-sm text-text-muted md:col-span-2">
          If you follow these rules in good faith, we won’t take legal action against you for your
          research, and we’ll say so to anyone who asks.
        </p>
        <div className="rounded-xl border border-border bg-surface p-4 md:col-span-2">
          <h2 className="mb-2 font-semibold">What we promise you</h2>
          <ul className="grid gap-2 text-sm sm:grid-cols-3">
            <li>
              <span className="block text-lg font-bold">3 working days</span>
              to reply to your report, then news at least every two weeks.
            </li>
            <li>
              <span className="block text-lg font-bold">30 days</span>
              to fix critical and high findings (90 days for the rest), or we tell you why not.
            </li>
            <li>
              <span className="block text-lg font-bold">90 days</span>
              before you publish, or sooner once it’s fixed. We’ll agree the date with you.
            </li>
          </ul>
        </div>
      </section>

      <section aria-labelledby="report" className="rounded-xl border border-border bg-surface p-5">
        <h2 id="report" className="mb-3 text-lg font-semibold">
          Report a problem
        </h2>
        {reference ? (
          <div role="status" className="flex items-start gap-3 text-sm">
            <CheckCircle2 aria-hidden className="h-6 w-6 shrink-0 text-success" />
            <p>
              Thank you. Your reference is <strong>{reference}</strong>. We’ve emailed you a copy,
              and we’ll reply within 3 working days.
            </p>
          </div>
        ) : (
          <div className="grid gap-3 text-sm sm:grid-cols-2">
            <label className="flex flex-col gap-1">
              Your name
              <input className={inputClass} autoComplete="name" {...field('name')} />
            </label>
            <label className="flex flex-col gap-1">
              Your email
              <input className={inputClass} type="email" autoComplete="email" {...field('email')} />
            </label>
            <label className="flex flex-col gap-1 sm:col-span-2">
              What you found, in a line
              <input
                className={inputClass}
                placeholder="For example: an invoice link shows another workspace’s invoice"
                {...field('title')}
              />
            </label>
            <label className="flex flex-col gap-1 sm:col-span-2">
              Where (a page, address or API call)
              <input className={inputClass} placeholder="/invoices/…" {...field('affected')} />
            </label>
            <label className="flex flex-col gap-1 sm:col-span-2">
              Steps to repeat it, and what someone could do with it
              <textarea
                rows={6}
                className="rounded-md border border-border bg-surface p-3"
                {...field('details')}
              />
            </label>
            {/* Hidden from people; bots fill it in. */}
            <input
              aria-hidden
              tabIndex={-1}
              autoComplete="off"
              className="hidden"
              {...field('website')}
            />
            <label className="flex items-start gap-2 sm:col-span-2">
              <input
                type="checkbox"
                className="mt-0.5 h-4 w-4"
                checked={form.credit}
                onChange={(e) => setForm({ ...form, credit: e.target.checked })}
              />
              <span>
                Thank me by name below once it’s fixed.{' '}
                <span className="text-text-muted">We never show your email or what you found.</span>
              </span>
            </label>
            {problem ? (
              <p role="alert" className="text-danger sm:col-span-2">
                {problem}
              </p>
            ) : null}
            {checkKey ? (
              <div className="sm:col-span-2">
                <HumanCheck siteKey={checkKey} onToken={setHumanToken} />
              </div>
            ) : null}
            <button
              type="button"
              disabled={!ready || busy || (Boolean(checkKey) && !humanToken)}
              onClick={() => void send()}
              className="min-h-11 rounded-md bg-brand px-4 font-semibold text-brand-contrast disabled:opacity-50 sm:col-span-2 sm:justify-self-start"
            >
              {busy ? 'Sending…' : 'Send report'}
            </button>
            <p className="text-xs text-text-muted sm:col-span-2">
              We use your name and email only to reply to you and pay your reward.
            </p>
          </div>
        )}
      </section>

      <section aria-labelledby="hall" className="flex flex-col gap-3">
        <h2 id="hall" className="text-lg font-semibold">
          Thank you
        </h2>
        {thanks.length === 0 ? (
          <p className="text-sm text-text-muted">
            Be the first name here. Researchers who report a confirmed problem are thanked once it’s
            fixed, if they want to be.
          </p>
        ) : (
          <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {thanks.map((t, i) => (
              <li
                key={`${t.name}-${i}`}
                className="flex items-center gap-2 rounded-lg border border-border bg-surface px-3 py-2 text-sm"
              >
                <Award aria-hidden className="h-4 w-4 text-amber-600" />
                <span className="min-w-0 flex-1 truncate font-semibold">{t.name}</span>
                <span className="text-xs text-text-muted">
                  {new Date(`${t.month}-01`).toLocaleDateString('en-ZA', {
                    month: 'short',
                    year: 'numeric',
                  })}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
