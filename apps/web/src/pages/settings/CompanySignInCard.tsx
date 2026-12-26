import { memberCompanies } from '../../lib/permissions';
import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { Building2, CheckCircle2 } from 'lucide-react';
import { Button, Card, Field } from '../../components/ui';
import { useMe } from '../../lib/api';
import { sendJson } from '../../lib/quotes';
import { SSO_KINDS, useSso, type SsoKind } from '../../lib/sso';
import { CodeBlock } from './developers/ShownOnce';

const testMessages: Record<string, { text: string; ok: boolean }> = {
  works: { text: 'Company sign-in works. You can switch it on now.', ok: true },
  'not-your-domain': {
    text: 'You signed in with an address outside the domains below. Try your work account, or add its domain.',
    ok: false,
  },
  failed: {
    text: 'Your provider didn’t accept the sign-in. Check the client ID and secret, and the redirect address.',
    ok: false,
  },
  cancelled: { text: 'The test was cancelled.', ok: false },
};

/** Settings → Security, for owners: sign in with the company's own Microsoft, Google or other account (Sprint 45C). */
export function CompanySignInCard() {
  const me = useMe();
  const qc = useQueryClient();
  const [params] = useSearchParams();
  const sso = useSso(true);
  const s = sso.data?.setting ?? null;
  const [picked, setKind] = useState<SsoKind | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const test = testMessages[params.get('sso') ?? ''];
  const companies = memberCompanies(me.data);
  const kind: SsoKind = picked ?? s?.kind ?? 'microsoft';
  const tenant = s?.kind === 'microsoft' ? (s.issuer.split('/')[3] ?? '') : '';
  const guide = SSO_KINDS.find((k) => k.kind === kind)!;

  async function save(e: FormEvent<HTMLFormElement>, extra: Record<string, unknown> = {}) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setError(null);
    setSaving(true);
    try {
      await sendJson('PUT', 'group/sso', {
        kind,
        label: String(f.get('label') ?? '') || null,
        tenant: String(f.get('tenant') ?? '') || null,
        issuer: String(f.get('issuer') ?? '') || null,
        client_id: String(f.get('client_id') ?? ''),
        client_secret: String(f.get('client_secret') ?? '') || null,
        domains: String(f.get('domains') ?? '')
          .split(/[\s,]+/)
          .filter(Boolean),
        enabled: f.get('enabled') === 'on',
        required: f.get('required') === 'on',
        trust_two_step: f.get('trust_two_step') === 'on',
        join_role: f.get('join') === 'on' ? String(f.get('join_role') ?? 'staff') : null,
        join_company_id: f.get('join') === 'on' ? String(f.get('join_company_id') ?? '') : null,
        ...extra,
      });
      setSaved('Saved.');
      await qc.invalidateQueries({ queryKey: ['group-sso'] });
    } catch (err) {
      setError((err as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setSaving(false);
    }
  }

  async function runTest() {
    const r = await sendJson<{ data: { url: string } }>('POST', 'group/sso/test');
    window.location.assign(r.data.url);
  }

  if (sso.isLoading || !sso.data) return null;
  return (
    <Card title="Company sign-in (single sign-on)">
      <form
        key={s?.issuer ?? 'new'}
        className="flex flex-col gap-4"
        onSubmit={(e) => void save(e)}
        noValidate
      >
        <p className="text-sm text-text-muted">
          Let people sign in with their work Microsoft, Google or other company account. When
          someone leaves, turning off their work account closes their access here too.
        </p>
        {test ? (
          <p
            role="status"
            className={`flex items-center gap-2 rounded-md p-3 text-sm ${test.ok ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-950'}`}
          >
            {test.ok ? <CheckCircle2 aria-hidden className="h-4 w-4" /> : null}
            {test.text}
          </p>
        ) : null}
        <fieldset className="grid gap-2 sm:grid-cols-3">
          <legend className="mb-1 text-sm font-semibold">Your provider</legend>
          {SSO_KINDS.map((k) => (
            <label
              key={k.kind}
              className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm font-semibold ${kind === k.kind ? 'border-brand bg-brand/5' : 'border-border'}`}
            >
              <input
                type="radio"
                name="kind"
                className="h-4 w-4"
                checked={kind === k.kind}
                onChange={() => setKind(k.kind)}
              />
              {k.label}
            </label>
          ))}
        </fieldset>
        <ol className="list-decimal space-y-1 pl-5 text-sm">
          {guide.steps.map((step) => (
            <li key={step}>{step}</li>
          ))}
        </ol>
        <CodeBlock label="Redirect address" code={sso.data.redirect_uri} />
        <div className="grid gap-3 sm:grid-cols-2">
          {kind === 'microsoft' ? (
            <Field
              label="Directory (tenant) ID"
              name="tenant"
              defaultValue={tenant}
              placeholder="72f988bf-86f1-41af-91ab-…"
              required
            />
          ) : kind === 'oidc' ? (
            <Field
              label="Issuer address"
              name="issuer"
              defaultValue={s?.kind === 'oidc' ? s.issuer : ''}
              placeholder="https://yourcompany.okta.com"
              required
            />
          ) : null}
          <Field label="Client ID" name="client_id" defaultValue={s?.client_id ?? ''} required />
          <Field
            label="Client secret"
            name="client_secret"
            type="password"
            placeholder={s?.has_secret ? 'Saved. Paste a new one to change it.' : ''}
            autoComplete="off"
          />
          <Field
            label="Email domains"
            name="domains"
            defaultValue={s?.domains.join(', ') ?? ''}
            placeholder="ekasi.co.za, julocode.co.za"
            required
          />
          <Field
            label="Button text (optional)"
            name="label"
            defaultValue={s?.label ?? ''}
            placeholder="Ekasi staff sign-in"
          />
        </div>
        <div className="flex flex-col gap-2 rounded-lg border border-border p-3 text-sm">
          <label className="flex min-h-9 items-center gap-2">
            <input
              type="checkbox"
              name="enabled"
              className="h-4 w-4"
              defaultChecked={s?.enabled ?? false}
            />
            <span>
              <strong>On:</strong> show “Sign in with {s?.label ?? 'your company'}” on the sign-in
              page
              {s?.tested_at ? '' : ' (test it first)'}
            </span>
          </label>
          <label className="flex min-h-9 items-center gap-2">
            <input
              type="checkbox"
              name="required"
              className="h-4 w-4"
              defaultChecked={s?.required ?? false}
            />
            <span>
              <strong>Only way in</strong> for these domains. Owners can still use their password,
              so nobody gets locked out.
            </span>
          </label>
          <label className="flex min-h-9 items-center gap-2">
            <input
              type="checkbox"
              name="trust_two_step"
              className="h-4 w-4"
              defaultChecked={s?.trust_two_step ?? true}
            />
            <span>Your provider asks for two-step sign-in, so we don’t ask again</span>
          </label>
          <label className="flex min-h-9 flex-wrap items-center gap-2">
            <input
              type="checkbox"
              name="join"
              className="h-4 w-4"
              defaultChecked={s?.join_role !== null && s?.join_role !== undefined}
            />
            <span>New people from these domains join</span>
            <select
              name="join_company_id"
              className="min-h-9 rounded-md border border-border bg-surface px-2"
              defaultValue={s?.join_company_id ?? companies[0]?.id}
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            <span>as</span>
            <select
              name="join_role"
              className="min-h-9 rounded-md border border-border bg-surface px-2"
              defaultValue={s?.join_role ?? 'staff'}
            >
              {sso.data.join_roles.map((r) => (
                <option key={r.key} value={r.key}>
                  {r.label}
                </option>
              ))}
            </select>
          </label>
        </div>
        {error ? (
          <p role="alert" className="text-sm text-danger">
            {error}
          </p>
        ) : saved ? (
          <p role="status" className="text-sm text-emerald-800">
            {saved}
          </p>
        ) : null}
        <div className="flex flex-wrap gap-2">
          <Button type="submit" loading={saving}>
            <Building2 aria-hidden className="h-4 w-4" />
            Save
          </Button>
          {s ? (
            <Button type="button" variant="secondary" onClick={() => void runTest()}>
              Test company sign-in
            </Button>
          ) : null}
          {s?.tested_at ? (
            <span className="self-center text-xs text-text-muted">
              Last worked{' '}
              {new Date(s.tested_at).toLocaleDateString('en-ZA', {
                day: 'numeric',
                month: 'short',
              })}
            </span>
          ) : null}
        </div>
      </form>
    </Card>
  );
}
