import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { BuildPage, WebsiteHome } from './WebsitePages';

afterEach(() => vi.unstubAllGlobals());

const options = {
  trial: { on: true, days: 14 },
  whatsapp: { number: '+27825550199', hours: 'Weekdays 8:00 to 17:00' },
  ways: ['email'],
  packages: [
    {
      key: 'free',
      name: 'Free',
      description: null,
      price_per_seat: 0,
      min_seats: 1,
      trial_days: 0,
    },
    {
      key: 'starter',
      name: 'Starter',
      description: 'Jobs, inbox and the service desk.',
      price_per_seat: 19900,
      min_seats: 1,
      trial_days: 14,
    },
    {
      key: 'group',
      name: 'Group',
      description: 'For groups of companies.',
      price_per_seat: 39900,
      min_seats: 10,
      trial_days: 14,
    },
  ],
};

describe('website', () => {
  it('says what it does, shows rand prices from HQ and starts “build my hub”', async () => {
    mockApi({ 'GET /sign-up/options': () => json({ data: options }) });
    renderRoutes([at('/', <WebsiteHome />)], '/');
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(
      'Without a single phone call.',
    );
    expect(await screen.findByText('Starter')).toBeInTheDocument();
    expect(screen.getByText('R 199.00')).toBeInTheDocument();
    expect(screen.getByText('From 10 people.')).toBeInTheDocument();
    expect(screen.queryByText('Free', { selector: 'h3' })).not.toBeInTheDocument();
    expect(screen.getAllByText('14 days free').length).toBeGreaterThan(0);
    // Sprint 55A: the risk-free promises and the frustration picker.
    expect(
      screen.getByText('Money back on your first month', { selector: 'h3' }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Fix these 2 in my free trial/ })).toHaveAttribute(
      'href',
      expect.stringContaining('/build?words='),
    );
    expect(screen.getAllByRole('link', { name: /Start free/ })[0]).toHaveAttribute(
      'href',
      '/sign-up',
    );
    expect(screen.getByRole('link', { name: /Build a hub for my business/ })).toHaveAttribute(
      'href',
      '/build',
    );
    // Sprint 55A: answers search and answer engines can quote.
    expect(
      document.head.querySelector('script[type="application/ld+json"]')?.textContent,
    ).toContain('FAQPage');
  });

  it('builds a hub from a few sentences and goes straight to checking it', async () => {
    let body: Record<string, unknown> = {};
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, search: '' });
    mockApi({
      'GET /sign-up/options': () => json({ data: options }),
      'POST /website/demo': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ workspace_url: 'https://ekasi-it.uwh.test/', handoff_code: 'abc' }, 201);
      },
    });
    renderRoutes([at('/build', <BuildPage />)], '/build');
    const build = screen.getByRole('button', { name: 'Build my hub' });
    expect(build).toBeDisabled();
    await userEvent.click(screen.getByRole('button', { name: 'IT support' }));
    await userEvent.type(screen.getByLabelText(/Business name/), 'Ekasi iT');
    await userEvent.click(build);
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith(
        'https://ekasi-it.uwh.test/sign-in/continue?code=abc&next=%2Fsetup%3Ffrom%3Dsign-up',
      ),
    );
    expect(body).toEqual({
      description: 'We fix laptops, printers and networks for small offices in Soweto and Joburg.',
      company_name: 'Ekasi iT',
      website: '',
    });
  });
});
