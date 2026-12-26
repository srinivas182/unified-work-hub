import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { CheckCircle2, Flag } from 'lucide-react';
import { HumanCheck } from '../../components/HumanCheck';

const KINDS = [
  { key: 'phishing', label: 'It asked for passwords, PINs or bank details' },
  { key: 'scam', label: 'It’s a scam or a fake invoice' },
  { key: 'spam', label: 'It’s spam: I never asked for it' },
  { key: 'other', label: 'Something else' },
] as const;

/**
 * "Report it" (Sprint 54B, ADR-0152): the page the link in every email from
 * our address opens. The report goes to our team, who look into the business
 * that sent it; reports never block anyone on their own.
 */
export function ReportAbusePage() {
  const [params] = useSearchParams();
  const ref = params.get('r') ?? '';
  const [kind, setKind] = useState<(typeof KINDS)[number]['key']>('phishing');
  const [details, setDetails] = useState('');
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [problem, setProblem] = useState<string>();
  const [checkKey, setCheckKey] = useState<string>();
  const [humanToken, setHumanToken] = useState('');

  async function send() {
    setBusy(true);
    setProblem(undefined);
    try {
      const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
      const response = await fetch(`${origin}/api/v1/security/abuse-reports`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({
          ref: ref || null,
          kind,
          details: details.trim() || null,
          email: email.trim() || null,
          ...(humanToken ? { human_check: humanToken } : {}),
        }),
      });
      const body = (await response.json().catch(() => ({}))) as {
        detail?: string;
        type?: string;
        site_key?: string;
      };
      if (body.type?.endsWith('/human-check') && body.site_key) {
        setCheckKey(body.site_key);
        setHumanToken('');
      }
      if (!response.ok) {
        setProblem(body.detail ?? 'We couldn’t send that. Please try again.');
        return;
      }
      setDone(true);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mx-auto flex max-w-xl flex-col gap-6 px-4 py-10 text-text">
      <Link to="/" className="font-bold">
        Unified Work Hub
      </Link>
      {done ? (
        <section role="status" className="rounded-xl border border-border bg-surface p-6">
          <p className="flex items-center gap-2 text-lg font-semibold text-success">
            <CheckCircle2 aria-hidden className="h-6 w-6" /> Thank you, we’ve got it
          </p>
          <p className="mt-2 text-sm text-text-muted">
            Our team will look into the business that sent it. Don’t click links or pay anything in
            that email. If you shared a password or bank details, change the password and call your
            bank now.
          </p>
        </section>
      ) : (
        <section className="flex flex-col gap-4 rounded-xl border border-border bg-surface p-6">
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Flag aria-hidden className="h-6 w-6 text-danger" /> Report an email
          </h1>
          <p className="text-sm text-text-muted">
            Businesses use Unified Work Hub to send quotes, invoices and messages. If one sent you
            something you didn’t expect, tell us and we’ll look into it.
          </p>
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 font-semibold">What’s wrong with it?</legend>
            {KINDS.map((k) => (
              <label
                key={k.key}
                className="flex min-h-11 items-center gap-3 rounded-md border border-border px-3"
              >
                <input
                  type="radio"
                  name="kind"
                  checked={kind === k.key}
                  onChange={() => setKind(k.key)}
                />
                {k.label}
              </label>
            ))}
          </fieldset>
          <label className="flex flex-col gap-1.5 font-semibold">
            Anything else we should know?{' '}
            <span className="font-normal text-text-muted">(optional)</span>
            <textarea
              rows={3}
              maxLength={2000}
              value={details}
              onChange={(e) => setDetails(e.target.value)}
              className="rounded-md border border-border bg-surface p-3 font-normal"
            />
          </label>
          <label className="flex flex-col gap-1.5 font-semibold">
            Your email{' '}
            <span className="font-normal text-text-muted">
              (optional, if you’d like to hear back)
            </span>
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="min-h-11 rounded-md border border-border bg-surface px-3 font-normal"
            />
          </label>
          {problem ? (
            <p role="alert" className="text-danger">
              {problem}
            </p>
          ) : null}
          {checkKey ? <HumanCheck siteKey={checkKey} onToken={setHumanToken} /> : null}
          <button
            type="button"
            disabled={busy || (Boolean(checkKey) && !humanToken)}
            onClick={() => void send()}
            className="min-h-11 rounded-md bg-brand px-4 font-semibold text-brand-contrast disabled:opacity-50"
          >
            {busy ? 'Sending…' : 'Send report'}
          </button>
        </section>
      )}
    </div>
  );
}
