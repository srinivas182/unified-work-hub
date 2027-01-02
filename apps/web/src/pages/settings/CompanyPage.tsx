import { useState, type ChangeEvent, type FormEvent } from 'react';
import { useParams } from 'react-router';
import { useQueryClient } from '@tanstack/react-query';
import { contrastRatio } from '@uwh/design-tokens';
import { Button, Card, Field } from '../../components/ui';
import { api, unwrap } from '../../lib/api';
import { CompanyMark } from '../../lib/branding';
import {
  useBranding,
  useCompanies,
  type Company,
  type CompanyAddress,
} from '../../lib/branding-context';
import { field, useSubmit } from '../../lib/forms';
import { FormMessage } from '../auth/AuthLayout';
import { confirmAction } from '../../lib/confirm';

const statusText: Record<CompanyAddress['status'], string> = {
  active: 'Working',
  pending: 'Waiting for DNS records',
  failed: 'Not working',
};

function BrandingCard({
  company,
  terms,
  presets = {},
}: {
  company: Company;
  terms: Record<string, string>;
  presets?: Record<string, { name: string; terms: Record<string, string> }>;
}) {
  const [preset, setPreset] = useState('');
  const words: Record<string, string> = { ...company.wording, ...(presets[preset]?.terms ?? {}) };
  const queryClient = useQueryClient();
  const { company: active, setActiveCompany } = useBranding();
  const [color, setColor] = useState(company.brand_color ?? '#0F766E');
  const form = useSubmit();
  const logo = useSubmit();
  const readable = Math.max(contrastRatio(color, '#FFFFFF'), contrastRatio(color, '#000000'));

  async function refresh(updated: Company) {
    await queryClient.invalidateQueries({ queryKey: ['companies'] });
    await queryClient.invalidateQueries({ queryKey: ['workspace'] });
    if (active?.id === updated.id) setActiveCompany(updated);
  }

  async function onSave(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const wording = Object.fromEntries(Object.keys(terms).map((key) => [key, field(data, key)]));
    const result = await form.run(async () =>
      unwrap(
        await api.PUT('/companies/{company}/branding', {
          params: { path: { company: company.id } },
          body: { brand_color: color.toUpperCase(), wording },
        }),
      ),
    );
    if (result) await refresh((result as unknown as { data: Company }).data);
  }

  async function onLogo(event: ChangeEvent<HTMLInputElement>) {
    const file = event.currentTarget.files?.[0];
    if (!file) return;
    const body = new FormData();
    body.append('logo', file);
    const result = await logo.run(async () =>
      unwrap(
        await api.POST('/companies/{company}/logo', {
          params: { path: { company: company.id } },
          body: body as never,
          bodySerializer: (b: unknown) => b as FormData,
        }),
      ),
    );
    event.target.value = '';
    if (result) await refresh((result as unknown as { data: Company }).data);
  }

  async function removeLogo() {
    if (
      !(await confirmAction(
        `Remove ${company.name}’s logo? Quotes and emails show the name instead.`,
      ))
    )
      return;
    const result = await logo.run(async () =>
      unwrap(
        await api.DELETE('/companies/{company}/logo', {
          params: { path: { company: company.id } },
        }),
      ),
    );
    if (result) await refresh((result as unknown as { data: Company }).data);
  }

  return (
    <Card title="Branding">
      <div className="flex flex-col gap-5">
        <section className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">Logo</h3>
          <div className="flex items-center gap-4">
            <CompanyMark company={company} size={48} />
            <label className="cursor-pointer rounded-md border border-border px-4 py-2.5 text-sm font-semibold">
              {logo.busy ? 'Uploading…' : 'Upload a logo'}
              <input
                type="file"
                accept="image/png,image/jpeg,image/webp"
                className="sr-only"
                onChange={(e) => void onLogo(e)}
              />
            </label>
            {company.logo_url ? (
              <Button type="button" variant="ghost" onClick={() => void removeLogo()}>
                Remove
              </Button>
            ) : null}
          </div>
          <p className="text-xs text-text-muted">
            PNG, JPEG or WebP, up to 2 MB. Shown on your sign-in page and in the app.
          </p>
          <FormMessage message={logo.fieldErrors.logo ?? logo.message} />
        </section>

        <form className="flex flex-col gap-5" onSubmit={onSave} noValidate>
          <section className="flex flex-col gap-2">
            <h3 className="text-sm font-semibold">Brand colour</h3>
            <div className="flex items-center gap-3">
              <input
                type="color"
                aria-label="Pick a brand colour"
                value={color}
                onChange={(e) => setColor(e.currentTarget.value)}
                className="h-11 w-14 cursor-pointer rounded border border-border"
              />
              <Field
                label="Colour code"
                value={color.toUpperCase()}
                onChange={(e) => setColor(e.currentTarget.value)}
                error={form.fieldErrors.brand_color}
              />
              <span
                className="rounded-md px-4 py-2.5 text-sm font-semibold"
                style={{
                  background: color,
                  color:
                    contrastRatio(color, '#FFFFFF') >= contrastRatio(color, '#000000')
                      ? '#FFFFFF'
                      : '#000000',
                }}
              >
                Preview
              </span>
            </div>
            <p className="text-xs text-text-muted">
              Text on your colour is switched to black or white automatically so it’s easy to read
              {readable < 4.5
                ? '. This colour is hard to read against either, so pick a stronger one.'
                : '.'}
            </p>
          </section>

          <section className="flex flex-col gap-2">
            <h3 className="text-sm font-semibold">Your words</h3>
            <p className="text-xs text-text-muted">
              Rename terms to match how your team talks. Leave blank to keep the default. Your words
              show on screens, in messages and when Claude drafts workflows for you.
            </p>
            {Object.keys(presets).length ? (
              <label className="flex flex-wrap items-center gap-2 text-sm">
                <span className="font-semibold">Start from your industry</span>
                <select
                  value={preset}
                  onChange={(e) => setPreset(e.target.value)}
                  className="min-h-10 rounded-md border border-border bg-surface px-2"
                >
                  <option value="">Keep my words</option>
                  {Object.entries(presets).map(([k, p]) => (
                    <option key={k} value={k}>
                      {p.name}
                    </option>
                  ))}
                </select>
                {preset ? (
                  <span className="text-xs text-text-muted">Check the words below, then save.</span>
                ) : null}
              </label>
            ) : null}
            <div key={preset} className="grid gap-3 sm:grid-cols-2">
              {Object.entries(terms).map(([key, fallback]) => (
                <Field
                  key={key}
                  name={key}
                  label={`Instead of “${fallback}”`}
                  placeholder={fallback}
                  defaultValue={words[key] ?? ''}
                />
              ))}
            </div>
            <FormMessage message={form.fieldErrors.wording} />
          </section>

          <FormMessage message={form.message} />
          <Button type="submit" loading={form.busy} className="self-start">
            Save branding
          </Button>
        </form>
      </div>
    </Card>
  );
}

function AddressesCard({ company }: { company: Company }) {
  const queryClient = useQueryClient();
  const form = useSubmit();
  const check = useSubmit();

  const reload = () => queryClient.invalidateQueries({ queryKey: ['companies'] });

  async function onAdd(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const element = event.currentTarget;
    const host = field(new FormData(element), 'host');
    const ok = await form.run(async () =>
      unwrap(
        await api.POST('/companies/{company}/domains', {
          params: { path: { company: company.id } },
          body: { host },
        }),
      ),
    );
    if (ok) {
      element.reset();
      await reload();
    }
  }

  return (
    <Card title="Web addresses">
      <ul className="flex flex-col gap-4">
        {company.addresses.map((a) => (
          <li key={a.id} className="rounded-md border border-border p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>
                <span className="font-semibold">{a.host}</span>
                {a.is_primary ? (
                  <span className="ml-2 text-xs text-text-muted">Main address</span>
                ) : null}
                <span className="block text-xs text-text-muted">
                  {a.kind === 'platform' ? 'Free address' : 'Your domain'} · {statusText[a.status]}
                </span>
              </span>
              {a.kind === 'custom' ? (
                <span className="flex gap-2">
                  {a.status !== 'active' ? (
                    <Button
                      type="button"
                      variant="secondary"
                      loading={check.busy}
                      onClick={() =>
                        void check
                          .run(async () =>
                            unwrap(
                              await api.POST('/domains/{domain}/check', {
                                params: { path: { domain: a.id } },
                              }),
                            ),
                          )
                          .then(reload)
                      }
                    >
                      Check again
                    </Button>
                  ) : null}
                  <Button
                    type="button"
                    variant="ghost"
                    onClick={() =>
                      void api
                        .DELETE('/domains/{domain}', { params: { path: { domain: a.id } } })
                        .then(reload)
                    }
                  >
                    Remove
                  </Button>
                </span>
              ) : null}
            </div>
            {a.kind === 'custom' && a.status !== 'active' ? (
              <div className="mt-3">
                <p className="mb-2 text-xs">
                  Add these records at the company that manages your domain (for example your domain
                  registrar). It can take a few minutes to an hour. HTTPS is set up for you
                  automatically.
                </p>
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="text-text-muted">
                      <th className="py-1 pr-2">Type</th>
                      <th className="py-1 pr-2">Name</th>
                      <th className="py-1">Value</th>
                    </tr>
                  </thead>
                  <tbody>
                    {a.dns_records.map((r) => (
                      <tr key={`${r.type}-${r.name}`} className="border-t border-border align-top">
                        <td className="py-1 pr-2 font-semibold">{r.type}</td>
                        <td className="break-all py-1 pr-2 font-mono">{r.name}</td>
                        <td className="break-all py-1 font-mono">{r.value}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                {a.failure_reason ? (
                  <p className="mt-2 text-xs text-danger">{a.failure_reason}</p>
                ) : null}
              </div>
            ) : null}
          </li>
        ))}
      </ul>
      <FormMessage message={check.message} />
      <form
        className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
        onSubmit={onAdd}
        noValidate
      >
        <div className="flex-1">
          <Field
            name="host"
            label="Use your own domain"
            placeholder="work.yourcompany.co.za"
            error={form.fieldErrors.host}
          />
        </div>
        <Button type="submit" loading={form.busy}>
          Add domain
        </Button>
      </form>
      <FormMessage message={form.message} />
    </Card>
  );
}

/** One company's branding and web addresses. */
export function CompanyPage() {
  const { companyId } = useParams();
  const companies = useCompanies();
  const company = companies.data?.data.find((c) => c.id === companyId);

  if (!company) {
    return (
      <p className="text-sm text-text-muted">
        {companies.isPending ? 'Loading…' : 'Company not found.'}
      </p>
    );
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6">
      <h1 className="flex items-center gap-3 text-2xl font-bold">
        <CompanyMark company={company} size={40} />
        {company.name}
      </h1>
      <BrandingCard
        key={company.id}
        company={company}
        terms={companies.data?.wording_terms ?? {}}
        presets={companies.data?.wording_presets}
      />
      <AddressesCard company={company} />
    </div>
  );
}
