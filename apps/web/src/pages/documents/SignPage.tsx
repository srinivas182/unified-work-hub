import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Button, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { useSubmit } from '../../lib/forms';
import { getJson } from '../../lib/jobs';
import { FormMessage } from '../auth/AuthLayout';

interface SignInfo {
  title: string;
  company: string;
  signer: { name: string; email: string };
  expires_at: string;
  notice: string;
}

/** The public signing page: read, get a code by email, sign (or decline). No account needed. */
export function SignPage() {
  const { token = '' } = useParams();
  const info = useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['sign', token],
    queryFn: async () => (await getJson<{ data: SignInfo }>(`sign/${token}`)).data,
    retry: false,
  });
  const [done, setDone] = useState<'signed' | 'declined' | null>(null);

  if (info.error) {
    const detail = (info.error as { detail?: string }).detail;
    return (
      <Shell>
        <p role="alert" className="text-sm">
          {detail ?? 'This signing link isn’t valid.'}
        </p>
      </Shell>
    );
  }
  if (!info.data)
    return (
      <Shell>
        <p className="text-sm text-text-muted">Loading…</p>
      </Shell>
    );
  const d = info.data;
  if (done) {
    return (
      <Shell title={d.title}>
        <p role="status" className="text-base">
          {done === 'signed'
            ? 'Thank you, it’s signed. You’ll get the signed copy and a certificate by email once everyone has signed.'
            : 'You declined. We’ve let the sender know.'}
        </p>
      </Shell>
    );
  }

  return (
    <Shell title={d.title} company={d.company}>
      <p className="text-sm">
        Hi {d.signer.name}, {d.company} asked you to sign this document.
      </p>
      <iframe
        title="The document"
        src={`/api/v1/sign/${token}/document`}
        className="h-[28rem] w-full rounded-md border border-border bg-white"
      />
      <a
        href={`/api/v1/sign/${token}/document`}
        target="_blank"
        rel="noreferrer"
        className="text-sm underline"
      >
        Open the document in a new tab
      </a>
      <SignForm
        token={token}
        name={d.signer.name}
        email={d.signer.email}
        notice={d.notice}
        onDone={setDone}
      />
    </Shell>
  );
}

function Shell({
  children,
  title,
  company,
}: {
  children: React.ReactNode;
  title?: string;
  company?: string;
}) {
  return (
    <main className="mx-auto flex min-h-screen max-w-2xl flex-col gap-4 p-4">
      {company ? <p className="text-sm font-semibold text-text-muted">{company}</p> : null}
      {title ? <h1 className="text-2xl font-bold">{title}</h1> : null}
      {children}
    </main>
  );
}

function SignForm({
  token,
  name,
  email,
  notice,
  onDone,
}: {
  token: string;
  name: string;
  email: string;
  notice: string;
  onDone: (d: 'signed' | 'declined') => void;
}) {
  const form = useSubmit();
  const codeForm = useSubmit();
  const [codeSent, setCodeSent] = useState(false);
  const [declining, setDeclining] = useState(false);
  const canvas = useRef<HTMLCanvasElement>(null);
  const drawn = useRef(false);

  useEffect(() => {
    const c = canvas.current;
    const ctx = c?.getContext?.('2d');
    if (!c || !ctx) return;
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    let down = false;
    const pos = (e: PointerEvent) => {
      const r = c.getBoundingClientRect();
      return [
        ((e.clientX - r.left) * c.width) / r.width,
        ((e.clientY - r.top) * c.height) / r.height,
      ] as const;
    };
    const start = (e: PointerEvent) => {
      down = true;
      const [x, y] = pos(e);
      ctx.beginPath();
      ctx.moveTo(x, y);
    };
    const move = (e: PointerEvent) => {
      if (!down) return;
      const [x, y] = pos(e);
      ctx.lineTo(x, y);
      ctx.stroke();
      drawn.current = true;
    };
    const end = () => {
      down = false;
    };
    c.addEventListener('pointerdown', start);
    c.addEventListener('pointermove', move);
    window.addEventListener('pointerup', end);
    return () => {
      c.removeEventListener('pointerdown', start);
      c.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', end);
    };
  }, []);

  async function sendCode() {
    const ok = await codeForm.run(async () => {
      const r = await api.POST('/sign/{token}/code', { params: { path: { token } } });
      if (!r.response.ok) unwrap(r);
      return true;
    });
    if (ok) setCodeSent(true);
  }

  async function sign(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const drawing = drawn.current && canvas.current ? canvas.current.toDataURL('image/png') : null;
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/sign/{token}', {
          params: { path: { token } },
          body: {
            code: String(data.get('code')),
            typed_name: String(data.get('typed_name')),
            drawing,
            agree: data.get('agree') === 'on',
          } as never,
        }),
      ),
    );
    if (ok) onDone('signed');
  }

  async function decline(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const reason = String(new FormData(e.currentTarget).get('reason') || '');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/sign/{token}/decline', {
          params: { path: { token } },
          body: { reason: reason || null } as never,
        }),
      ),
    );
    if (ok) onDone('declined');
  }

  if (declining) {
    return (
      <form
        onSubmit={(e) => void decline(e)}
        className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
      >
        <Field label="Why are you declining? (optional)" name="reason" />
        <FormMessage message={form.message} />
        <div className="flex gap-2">
          <Button type="submit" variant="danger" loading={form.busy}>
            Decline
          </Button>
          <Button type="button" variant="ghost" onClick={() => setDeclining(false)}>
            Back
          </Button>
        </div>
      </form>
    );
  }

  return (
    <form
      onSubmit={(e) => void sign(e)}
      className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
    >
      <h2 className="text-lg font-semibold">Sign</h2>
      <p className="text-sm">First, confirm it’s you: we’ll email a code to {email}.</p>
      <Button
        type="button"
        variant="secondary"
        onClick={() => void sendCode()}
        loading={codeForm.busy}
      >
        {codeSent ? 'Send another code' : 'Email me a code'}
      </Button>
      <FormMessage message={codeForm.message} />
      {codeSent ? (
        <FormMessage tone="success" message="Code sent. Check your email (and spam folder)." />
      ) : null}
      <Field
        label="Code from the email"
        name="code"
        inputMode="numeric"
        autoComplete="one-time-code"
        required
        error={form.fieldErrors.code}
      />
      <Field
        label="Type your full name as your signature"
        name="typed_name"
        required
        defaultValue={name}
        error={form.fieldErrors.typed_name}
      />
      <div className="flex flex-col gap-1">
        <span className="text-sm">Draw your signature (optional)</span>
        <canvas
          ref={canvas}
          width={500}
          height={120}
          aria-label="Signature drawing area"
          className="w-full touch-none rounded-md border border-border bg-white"
        />
      </div>
      <label className="flex items-start gap-2 text-sm">
        <input type="checkbox" name="agree" required className="mt-1" />
        <span>I agree to sign this document electronically. {notice}</span>
      </label>
      <FormMessage message={form.message} />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" loading={form.busy}>
          Sign
        </Button>
        <Button type="button" variant="ghost" onClick={() => setDeclining(true)}>
          Decline
        </Button>
      </div>
    </form>
  );
}
