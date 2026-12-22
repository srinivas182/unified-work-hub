import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrandingProvider } from '../../lib/branding';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SignInPage } from '../auth/SignInPage';
import { CompanyPage } from './CompanyPage';
import { AppShell } from '../../app/AppShell';

afterEach(() => {
  vi.unstubAllGlobals();
  window.sessionStorage.clear();
});

const ekasi = {
  id: 'c-ekasi',
  name: 'Ekasi iT Solutions',
  brand_color: '#2563EB',
  logo_url: 'https://cdn.example/brand/g/c-ekasi/abc.png',
  wording: {},
  legal_name: null,
  archived: false,
  addresses: [
    {
      id: 'd1',
      host: 'ekasi.uwh.test',
      kind: 'platform',
      is_primary: true,
      status: 'active',
      dns_records: [],
      failure_reason: null,
      last_checked_at: null,
    },
    {
      id: 'd2',
      host: 'work.ekasi.co.za',
      kind: 'custom',
      is_primary: false,
      status: 'pending',
      dns_records: [
        {
          type: 'CNAME',
          name: 'work.ekasi.co.za',
          value: 'customers.uwh.test',
          purpose: 'routing',
        },
      ],
      failure_reason: null,
      last_checked_at: null,
    },
  ],
};
const julocode = {
  ...ekasi,
  id: 'c-julo',
  name: 'Julocode',
  brand_color: '#7C3AED',
  logo_url: null,
  addresses: [],
};
const me = {
  data: {
    user: {
      id: 'u',
      name: 'Muzi',
      email: 'm@x.co',
      phone: null,
      email_verified: true,
      two_factor_enabled: false,
    },
    workspace: { name: 'Gatsheni Holdings', host: 'g', companies: [] },
    memberships: [{ company_id: null, role: 'group_owner' }],
  },
};

describe('branding', () => {
  it('shows the company’s logo and name on its sign-in page', async () => {
    mockApi({
      'GET /workspace': () =>
        json({ data: { name: 'Gatsheni Holdings', slug: 'g', company: ekasi } }),
    });
    renderRoutes(
      [
        at(
          '/sign-in',
          <BrandingProvider>
            <SignInPage />
          </BrandingProvider>,
        ),
      ],
      '/sign-in',
    );

    expect(await screen.findByText('Ekasi iT Solutions')).toBeInTheDocument();
    expect(document.querySelector('img')?.getAttribute('src')).toBe(ekasi.logo_url);
  });

  it('opens another company’s own address when switching', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', {
      ...window.location,
      assign,
      host: 'g',
      hostname: 'g',
      origin: 'http://localhost:3000',
    });
    mockApi({
      'GET /workspace': () =>
        json({ data: { name: 'Gatsheni Holdings', slug: 'g', company: ekasi } }),
      'GET /me': () => json(me),
      'GET /companies': () => json({ data: [ekasi, julocode], wording_terms: {} }),
      'GET /health': () => json({ status: 'ok', version: 't', checks: {} }),
      'POST /auth/switch-company': () => json({ url: 'https://julocode.uwh.test/welcome?code=x' }),
    });
    renderRoutes(
      [
        {
          path: '/',
          element: (
            <BrandingProvider>
              <AppShell />
            </BrandingProvider>
          ),
          children: [{ index: true, element: <p>Home</p> }],
        },
      ],
      '/',
    );

    const switchers = await screen.findAllByRole('button', { name: /Switch company/ });
    await userEvent.click(switchers[0]!);
    expect(screen.getByRole('option', { name: /Ekasi iT Solutions/ })).toHaveAttribute(
      'aria-selected',
      'true',
    );
    await userEvent.click(screen.getByRole('button', { name: /Julocode/ }));

    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith('https://julocode.uwh.test/welcome?code=x'),
    );
  });

  it('shows the DNS records for a domain that is not working yet', async () => {
    mockApi({
      'GET /workspace': () => json({ data: { name: 'G', slug: 'g', company: ekasi } }),
      'GET /companies': () => json({ data: [ekasi], wording_terms: { 'job.singular': 'job' } }),
    });
    renderRoutes(
      [
        at(
          '/settings/companies/:companyId',
          <BrandingProvider>
            <CompanyPage />
          </BrandingProvider>,
        ),
      ],
      '/settings/companies/c-ekasi',
    );

    expect(
      await screen.findByText('Waiting for DNS records', { exact: false }),
    ).toBeInTheDocument();
    expect(screen.getByText('customers.uwh.test')).toBeInTheDocument();
    expect(screen.getByLabelText('Instead of “job”')).toBeInTheDocument();
  });

  it('saves the brand colour and renamed terms', async () => {
    const seen = mockApi({
      'GET /workspace': () => json({ data: { name: 'G', slug: 'g', company: ekasi } }),
      'GET /companies': () => json({ data: [ekasi], wording_terms: { 'job.singular': 'job' } }),
      'PUT /companies/c-ekasi/branding': () =>
        json({ data: { ...ekasi, wording: { 'job.singular': 'ticket' } } }),
    });
    renderRoutes(
      [
        at(
          '/settings/companies/:companyId',
          <BrandingProvider>
            <CompanyPage />
          </BrandingProvider>,
        ),
      ],
      '/settings/companies/c-ekasi',
    );

    await userEvent.type(await screen.findByLabelText('Instead of “job”'), 'ticket');
    await userEvent.click(screen.getByRole('button', { name: 'Save branding' }));

    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json();
    expect(body).toEqual({ brand_color: '#2563EB', wording: { 'job.singular': 'ticket' } });
  });
});
