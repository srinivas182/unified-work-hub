import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { SetupPlan } from '../../lib/setup';
import { SetupPage } from './SetupPage';
import { PreferencesPage } from '../settings/PreferencesPage';
import { Guide } from '../../components/guide/Guide';
import { topicsFor, tourRole } from '../../components/guide/topics';
import type { Me } from '../../lib/api';

afterEach(() => {
  vi.unstubAllGlobals();
  window.localStorage.clear();
});

const me: Me = {
  user: {
    id: 'u1',
    name: 'Lerato',
    email: 'lerato@ekasi.co.za',
    phone: null,
    email_verified: true,
    two_factor_enabled: true,
  },
  workspace: {
    name: 'Gatsheni',
    host: 'gatsheni.uwh.app',
    companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
  },
  memberships: [{ company_id: 'c1', role: 'company_owner' }],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['setup.company.run', 'work.job.create', 'workflows.workflow.manage'] },
    guest_company_ids: [],
  },
};

const plan: SetupPlan = {
  pack: 'it-services',
  name: 'IT support and networks',
  industry: 'IT and software services',
  why: 'Your description mentions “wi-fi”, “printer”.',
  source: 'words',
  wording: { 'job.singular': 'ticket', 'job.plural': 'tickets' },
  checks: ['Fire equipment', 'First aid box'],
  job_types: [
    {
      key: 'support-ticket',
      name: 'Support ticket',
      statuses: null,
      fields: [{ key: 'site', label: 'Site', type: 'text', required: true }],
    },
    { key: 'project', name: 'Project', statuses: 'quoted', fields: [] },
  ],
  workflows: [
    {
      key: 'urgent-job',
      name: 'Urgent jobs: get them moving',
      description: 'Calls the client fast.',
    },
  ],
  roles: [{ role: 'staff', why: 'Technicians' }],
  dashboard: 'company',
  routing_words: ['wi-fi', 'printer'],
  alternatives: [
    { key: 'it-services', name: 'IT support and networks' },
    { key: 'software', name: 'Apps and software' },
  ],
};

describe('SetupPage', () => {
  it('starts from the words given at sign-up and suggests at once (Sprint 29B)', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /setup/getting-started': () =>
        json({
          data: {
            trial: null,
            description: 'We fix wi-fi and printers for offices.',
            tips_off: false,
            signed_up: true,
          },
        }),
      'POST /setup/suggest': () => json({ data: plan }),
    });
    renderRoutes([at('/setup', <SetupPage />)], '/setup?from=sign-up');
    expect(await screen.findByText('2. We suggest: IT support and networks')).toBeInTheDocument();
    expect(screen.getByDisplayValue('We fix wi-fi and printers for offices.')).toBeInTheDocument();
    expect(seen.filter((r) => r.url.endsWith('/setup/suggest'))).toHaveLength(1);
  });

  it('suggests a set-up, lets the owner keep what fits, and shows what was done', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'POST /setup/suggest': () => json({ data: plan }),
      'POST /setup/apply': () =>
        json({
          data: [
            {
              part: 'wording',
              done: true,
              text: 'Your words are set: ticket, tickets.',
              link: '/settings/companies/c1',
            },
            {
              part: 'workflow',
              done: true,
              text: 'Workflow “Urgent jobs: get them moving” is ready to test. It stays off until you switch it on.',
              link: '/workflows/w1',
            },
          ],
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/setup', <SetupPage />)], '/setup');
    await user.type(
      await screen.findByLabelText('Describe your business'),
      'We install Wi-Fi and fix printers for schools.',
    );
    await user.click(screen.getByRole('button', { name: 'Suggest a set-up' }));
    expect(await screen.findByText('2. We suggest: IT support and networks')).toBeInTheDocument();
    expect(screen.getByText(/job → ticket/)).toBeInTheDocument();
    expect(
      screen.getByText(/Compliance checks it adds: Fire equipment, First aid box/),
    ).toBeInTheDocument();
    await user.click(screen.getByLabelText(/Project/));
    await user.click(screen.getByRole('button', { name: 'Set it up' }));
    expect(await screen.findByText('Ekasi iT Solutions is set up')).toBeInTheDocument();
    expect(screen.getByText(/stays off until you switch it on/)).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.url.endsWith('/setup/apply'))!
      .clone()
      .json()) as { company_id: string; job_types: { key: string }[]; routing_words: string[] };
    expect(body.company_id).toBe('c1');
    expect(body.job_types.map((t) => t.key)).toEqual(['support-ticket']);
    expect(body.routing_words).toEqual(['wi-fi', 'printer']);
  });
});

describe('the guide', () => {
  it('offers help for this page first and only what the person may do', () => {
    const allowed = (p: string) => p !== 'routing.request.sort';
    const list = topicsFor('/workflows', allowed, '');
    expect(list[0]?.id).toBe('describe-workflow');
    expect(list.some((t) => t.id === 'triage')).toBe(false);
    expect(topicsFor('/', allowed, 'dark').map((t) => t.id)).toEqual(['theme']);
    expect(tourRole(me)).toBe('owner');
    expect(tourRole({ ...me, memberships: [{ company_id: 'c1', role: 'staff' }] })).toBe('staff');
  });

  it('does it for you only after you say yes', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /me/preferences': () =>
        json({
          data: { theme: 'system', language: 'en-ZA', tours_done: ['owner'], languages: ['en-ZA'] },
        }),
      'POST /jobs': () => json({ data: { id: 'j1', reference: 'EKA-1' } }, 201),
      'GET /jobs/j1': () => json({ data: {} }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/jobs', <Guide />), at('/jobs/:id', <p>Job page</p>)], '/jobs');
    await user.click(screen.getByRole('button', { name: /Guide/ }));
    await user.click(await screen.findByRole('button', { name: 'Create a job' }));
    await user.click(screen.getByRole('button', { name: 'Do it for me' }));
    expect(screen.getByText(/practice job called “My first job”/)).toBeInTheDocument();
    expect(seen.some((r) => r.method === 'POST')).toBe(false);
    await user.click(screen.getByRole('button', { name: 'Yes, do it' }));
    expect(await screen.findByText('Job page')).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/jobs'))!
      .clone()
      .json()) as { company_id: string; title: string };
    expect(body).toMatchObject({ company_id: 'c1', title: 'My first job' });
  });

  it('offers the tour once to someone new', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /me/preferences': () =>
        json({
          data: { theme: 'system', language: 'en-ZA', tours_done: [], languages: ['en-ZA'] },
        }),
      'PUT /me/preferences': () =>
        json({
          data: { theme: 'system', language: 'en-ZA', tours_done: ['owner'], languages: ['en-ZA'] },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <Guide />)], '/');
    await user.click(await screen.findByRole('button', { name: 'Take the tour' }));
    expect(screen.getByText('Step 1 of 6')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByText('Step 2 of 6')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Skip' }));
    expect(screen.queryByRole('dialog', { name: 'Tour' })).not.toBeInTheDocument();
  });
});

describe('PreferencesPage', () => {
  it('switches to dark and remembers it', async () => {
    const seen = mockApi({
      'GET /me/preferences': () =>
        json({
          data: { theme: 'system', language: 'en-ZA', tours_done: [], languages: ['en-ZA'] },
        }),
      'PUT /me/preferences': () =>
        json({ data: { theme: 'dark', language: 'en-ZA', tours_done: [], languages: ['en-ZA'] } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/preferences', <PreferencesPage />)], '/settings/preferences');
    await user.click(await screen.findByLabelText('Dark'));
    await vi.waitFor(() => expect(window.localStorage.getItem('uwh.theme')).toBe('dark'));
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as { theme: string };
    expect(body.theme).toBe('dark');
  });
});
