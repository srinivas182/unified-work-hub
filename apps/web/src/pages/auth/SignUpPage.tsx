import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, Gift, Sparkles } from 'lucide-react';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { field, useSubmit } from '../../lib/forms';
import { useHumanCheck } from '../../lib/humanCheck';
import { providerNames, type Provider } from '../../lib/signInOptions';
import { AuthLayout, FormMessage } from './AuthLayout';
import { ProviderMark } from './ProviderMark';

interface SignUpOptions {
  trial: { on: boolean; days: number };
  ways: ('email' | Provider)[];
}

/** A few starters so nobody faces an empty box. Tapping one fills it in; they can change it. */
const describeExamples = [
  { label: 'IT support', text: 'We fix laptops and networks for small offices.' },
  { label: 'Building', text: 'We build and renovate homes, with subcontractors on site.' },
  {
    label: 'Property',
    text: 'We manage rental flats for owners: leases, repairs and inspections.',
  },
  { label: 'Deliveries', text: 'We deliver goods across Gauteng with our own bakkies.' },
  {
    label: 'Accounting',
    text: 'We’re an accounting firm doing tax and payroll for small businesses.',
  },
];

/** What happened when coming back from Google or Microsoft. Never says whether an account exists. */
const socialMessages: Record<string, string> = {
  'check-email': 'Check your email: we sent a link to finish creating your workspace.',
  cancelled: 'Signing up was cancelled. You can try again or use your email.',
  failed: 'That didn’t work. Please try again or use your email.',
  expired: 'Too much time passed. Please try again.',
};

/**
 * Sign up on the shared address (Sprint 29B). Step 1: the business, in a few
 * sentences, so the hub is built for it. Step 2: Google or Microsoft in one
 * tap, or email. No card for the free trial. Nothing is created until the
 * address is confirmed (Google already confirms it).
 */
export function SignUpPage() {
  const [params] = useSearchParams();
  const [sentTo, setSentTo] = useState<string>();
  /** Test servers only: a made-up address gets no email, so the link shows here (ADR-0166). */
  const [testLink, setTestLink] = useState<string>();
  const [step, setStep] = useState<1 | 2>(1);
  const [company, setCompany] = useState('');
  const [description, setDescription] = useState('');
  const [companyError, setCompanyError] = useState<string>();
  const form = useSubmit();
  const options = useQuery({
    queryKey: ['sign-up-options'],
    retry: false,
    queryFn: async () => unwrap(await api.GET('/sign-up/options')).data as SignUpOptions,
  });
  const trial = options.data?.trial;
  const providers = (options.data?.ways ?? []).filter((w): w is Provider => w !== 'email');
  const social = params.get('social');
  // Sprint 46A: a partner's referral link carries ?ref=; it goes with the sign-up.
  const ref = /^[A-Za-z0-9-]{4,16}$/.test(params.get('ref') ?? '') ? params.get('ref') : null;

  function next(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (company.trim().length < 2) {
      setCompanyError('Enter your business name.');
      return;
    }
    setCompanyError(undefined);
    setStep(2);
  }

  async function withProvider(provider: Provider) {
    const r = await form.run(async () =>
      unwrap(
        await api.POST('/sign-up/social/{provider}/start', {
          params: { path: { provider } },
          body: {
            company_name: company.trim(),
            description: description.trim() || null,
            ...(ref ? { ref } : {}),
          } as never,
        }),
      ),
    );
    if (r) window.location.assign(r.data.url);
  }

  const check = useHumanCheck(form);

  async function withEmail(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const email = field(data, 'email');
    const phone = field(data, 'phone');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/sign-up', {
          body: {
            name: field(data, 'name'),
            email,
            password: String(data.get('password') ?? ''),
            company_name: company.trim(),
            description: description.trim() || null,
            phone: phone || null,
            ...(ref ? { ref } : {}),
            ...check.body,
          } as never,
        }),
      ),
    );
    if (ok) {
      setTestLink((ok as { test_link?: string }).test_link);
      setSentTo(email);
    }
  }

  if (sentTo) {
    return (
      <AuthLayout
        title="Check your email"
        intro={
          <>
            We sent a link to <strong>{sentTo}</strong>. Open it and your hub is ready, built from
            what you told us. It works for 24 hours.
          </>
        }
      >
        <p className="text-sm text-text-muted">
          No email? Check your spam folder, or sign up again.
        </p>
        {testLink ? (
          <p className="rounded-md bg-warning/10 px-3 py-2 text-sm">
            Test server: this made-up address can’t get email.{' '}
            <a className="font-semibold underline" href={testLink}>
              Open your hub
            </a>
          </p>
        ) : null}
      </AuthLayout>
    );
  }

  const trialNote = trial?.on ? (
    <p className="flex items-center gap-2 rounded-md bg-success/10 px-3 py-2 text-sm font-medium text-success">
      <Gift aria-hidden className="h-4 w-4 shrink-0" />
      {trial.days} days free, everything included. No card needed.
    </p>
  ) : null;

  return (
    <AuthLayout
      title={step === 1 ? 'Tell us about your business' : 'How do you want to sign in?'}
      intro={
        step === 1
          ? 'A few sentences is enough. We build your hub from it: your words, job forms and starter workflows. You check it before anything changes.'
          : `Last step for ${company.trim()}.`
      }
      footer={
        <>
          Already have a workspace?{' '}
          <Link to="/find-workspace" className="font-semibold text-brand underline">
            Find it
          </Link>
        </>
      }
    >
      {ref ? (
        <p className="rounded-md bg-brand/5 px-3 py-2 text-sm">
          Your partner’s referral (<span className="font-mono">{ref.toUpperCase()}</span>) is
          applied. They’ll be able to help you set up.
        </p>
      ) : null}
      {social && socialMessages[social] ? (
        <div className="mb-4">
          <FormMessage
            message={socialMessages[social]}
            tone={social === 'check-email' ? 'success' : 'danger'}
          />
        </div>
      ) : null}
      {step === 1 ? (
        <form className="flex flex-col gap-4" onSubmit={next} noValidate>
          {trialNote}
          <Field
            name="company_name"
            label="Business name"
            hint="Your workspace address is made from this."
            autoComplete="organization"
            required
            value={company}
            onChange={(e) => setCompany(e.target.value)}
            error={companyError}
          />
          <label className="flex flex-col gap-1.5 text-sm font-medium">
            <span>
              What does your business do?{' '}
              <span className="font-normal text-text-muted">(optional, saves you setup)</span>
            </span>
            <textarea
              name="description"
              rows={3}
              maxLength={600}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder="For example: we fix laptops and networks for small offices in Soweto."
              className="rounded-md border border-border bg-surface p-2 font-normal"
            />
          </label>
          <div className="flex flex-wrap gap-1.5" aria-label="Examples">
            <span className="self-center text-xs text-text-muted">Start from:</span>
            {describeExamples.map((x) => (
              <button
                key={x.label}
                type="button"
                title={x.text}
                onClick={() => setDescription(x.text)}
                className="min-h-8 rounded-full border border-border px-3 text-xs hover:bg-background"
              >
                {x.label}
              </button>
            ))}
          </div>
          <Button type="submit">
            <Sparkles aria-hidden className="h-4 w-4" /> Next
          </Button>
        </form>
      ) : (
        <div className="flex flex-col gap-3">
          <button
            type="button"
            onClick={() => setStep(1)}
            className="flex items-center gap-1 self-start text-sm text-text-muted underline"
          >
            <ArrowLeft aria-hidden className="h-4 w-4" /> Back
          </button>
          {trialNote}
          <FormMessage message={form.message} />
          {providers.map((p) => (
            <Button
              key={p}
              type="button"
              variant="secondary"
              loading={form.busy}
              onClick={() => void withProvider(p)}
            >
              <ProviderMark provider={p} /> Continue with {providerNames[p]}
            </Button>
          ))}
          {providers.length > 0 ? (
            <p className="flex items-center gap-3 text-xs text-text-muted before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
              or with your email
            </p>
          ) : null}
          <form className="flex flex-col gap-4" onSubmit={withEmail} noValidate>
            <Field
              name="name"
              label="Your name"
              autoComplete="name"
              required
              error={form.fieldErrors.name}
            />
            <Field
              name="email"
              type="email"
              label="Work email"
              autoComplete="email"
              required
              error={form.fieldErrors.email}
            />
            <Field
              name="password"
              type="password"
              label="Password"
              hint="At least 12 characters. A short sentence is easy to remember and hard to guess."
              autoComplete="new-password"
              required
              error={form.fieldErrors.password}
            />
            <Field
              name="phone"
              type="tel"
              label="Cell number (optional)"
              hint="For setup tips on WhatsApp. Never shared."
              autoComplete="tel"
              error={form.fieldErrors.phone}
            />
            <FormMessage message={form.fieldErrors.company_name ?? form.fieldErrors.description} />
            {check.widget}
            <Button type="submit" loading={form.busy} disabled={check.waiting}>
              Create my hub
            </Button>
          </form>
        </div>
      )}
    </AuthLayout>
  );
}
