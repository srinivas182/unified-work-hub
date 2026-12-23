import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { statusText, type StaffList, type StaffRecord } from '../../lib/staff';
import { StaffPage } from './StaffPage';
import { StaffRecordPage } from './StaffRecordPage';

afterEach(() => vi.unstubAllGlobals());

const rec = (over: Partial<StaffRecord> = {}): StaffRecord => ({
  id: 's1',
  company_id: 'c1',
  company: 'Ekasi iT Solutions',
  full_name: 'Lerato Mokoena',
  job_title: 'Field technician',
  department: 'Support',
  manager: { id: 'u2', name: 'Sipho Dube' },
  employment_type: 'permanent',
  start_date: '2027-01-11',
  end_date: null,
  work_email: 'lerato@ekasi.example',
  work_phone: null,
  first_day_note: 'Reception at 08:00, ask for Sipho.',
  status: 'starting',
  joined: false,
  invited: true,
  onboarding: { job_id: 'j9', reference: 'EKA-90', open: true, done: 1, total: 3, overdue: 1 },
  leaving: null,
  can_manage: true,
  ...over,
});

const list = (over: Partial<StaffList> = {}): StaffList => ({
  can_manage: true,
  manage_companies: ['c1'],
  checklists: [{ id: 'cl1', name: 'New technician', tasks: 3 }],
  managers: [{ id: 'u2', name: 'Sipho Dube' }],
  counts: { joining: 1, leaving: 0, total: 4 },
  records: [rec()],
  ...over,
});

describe('status words', () => {
  it('says plainly where someone is', () => {
    const today = new Date('2027-01-05T09:00:00');
    expect(statusText(rec(), today).label).toBe('Starts Mon 11 Jan · in 6 days');
    expect(statusText(rec({ status: 'onboarding' }), today).label).toBe(
      'Settling in · 1 of 3 done',
    );
    expect(statusText(rec({ status: 'leaving', end_date: '2027-01-29' }), today).label).toBe(
      'Leaving · last day Fri 29 Jan',
    );
  });
});

describe('staff page', () => {
  it('shows starters with their checklist progress, late tasks and invite state', async () => {
    mockApi({ 'GET /staff': () => json({ data: list() }) });
    renderRoutes([at('/staff', <StaffPage />)], '/staff');
    expect(await screen.findByText('Lerato Mokoena')).toBeInTheDocument();
    expect(screen.getByText('1 of 3 tasks done')).toBeInTheDocument();
    expect(screen.getByText('1 late')).toBeInTheDocument();
    expect(screen.getByText('Invited')).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: /Joining\s*1/ })).toBeInTheDocument();
  });

  it('adds a new starter with a checklist and an invite, then says what happens next', async () => {
    let body: Record<string, unknown> = {};
    mockApi({
      'GET /staff': () => json({ data: list({ records: [] }) }),
      'POST /staff': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: {
              record: rec(),
              invite: { link: 'https://x/invitations/accept?token=t', whatsapp_url: null },
            },
          },
          201,
        );
      },
    });
    renderRoutes([at('/staff', <StaffPage />)], '/staff');
    await userEvent.click(await screen.findByRole('button', { name: /Add a new starter/ }));
    await userEvent.type(screen.getByLabelText('Full name'), 'Lerato Mokoena');
    await userEvent.type(screen.getByLabelText('Job title'), 'Field technician');
    await userEvent.selectOptions(screen.getByLabelText('Manager'), 'u2');
    await userEvent.type(screen.getByLabelText('Start date'), '2027-01-11');
    await userEvent.type(screen.getByLabelText('Work email'), 'lerato@ekasi.example');
    await userEvent.click(screen.getByRole('button', { name: /Add them/ }));
    await waitFor(() =>
      expect(body).toMatchObject({
        full_name: 'Lerato Mokoena',
        manager_id: 'u2',
        start_date: '2027-01-11',
        checklist_id: 'cl1',
        invite: true,
        work_email: 'lerato@ekasi.example',
      }),
    );
    expect(await screen.findByText('Lerato Mokoena is added')).toBeInTheDocument();
    expect(screen.getByText(/3 tasks for Sipho Dube, due from the start date/)).toBeInTheDocument();
    expect(screen.getByText('Invite emailed to lerato@ekasi.example.')).toBeInTheDocument();
  });

  it('doesn’t invite without a way to reach them', async () => {
    let body: Record<string, unknown> = {};
    mockApi({
      'GET /staff': () => json({ data: list({ records: [] }) }),
      'POST /staff': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json(
          { data: { record: rec({ work_email: null, invited: false }), invite: null } },
          201,
        );
      },
    });
    renderRoutes([at('/staff', <StaffPage />)], '/staff');
    await userEvent.click(await screen.findByRole('button', { name: /Add a new starter/ }));
    expect(screen.getByText('Add a work email or cell number to invite them.')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Full name'), 'Sam');
    await userEvent.type(screen.getByLabelText('Job title'), 'Clerk');
    await userEvent.type(screen.getByLabelText('Start date'), '2027-01-11');
    await userEvent.click(screen.getByRole('button', { name: /Add them/ }));
    await waitFor(() => expect(body).toMatchObject({ invite: false }));
  });
});

describe('staff record', () => {
  it('shows the first-day note and checklist, and sets a last day with a leaving checklist', async () => {
    let leaving: Record<string, unknown> = {};
    mockApi({
      'GET /staff/s1': () =>
        json({
          data: rec({
            status: 'active',
            checklists: [{ id: 'cl2', name: 'Leaver', tasks: 4 }],
            managers: [{ id: 'u2', name: 'Sipho Dube' }],
          }),
        }),
      'POST /staff/s1/leaving': async (r) => {
        leaving = (await r.json()) as Record<string, unknown>;
        return json({
          data: rec({
            status: 'leaving',
            end_date: '2027-01-29',
            leaving: {
              job_id: 'j10',
              reference: 'EKA-91',
              open: true,
              done: 0,
              total: 4,
              overdue: 0,
            },
          }),
        });
      },
    });
    renderRoutes([at('/staff/:recordId', <StaffRecordPage />)], '/staff/s1');
    expect(
      (await screen.findAllByText(/Reception at 08:00, ask for Sipho./)).length,
    ).toBeGreaterThan(0);
    expect(screen.getByRole('link', { name: 'Open the tasks (EKA-90)' })).toHaveAttribute(
      'href',
      '/jobs/j9',
    );
    await userEvent.click(screen.getByRole('button', { name: /Lerato is leaving/ }));
    await userEvent.type(screen.getByLabelText('Last day'), '2027-01-29');
    await userEvent.selectOptions(screen.getByLabelText(/Leaving checklist/), 'cl2');
    await userEvent.click(screen.getByRole('button', { name: 'Save the last day' }));
    await waitFor(() => expect(leaving).toEqual({ end_date: '2027-01-29', checklist_id: 'cl2' }));
    expect(await screen.findByText('Open the tasks (EKA-91)')).toBeInTheDocument();
  });

  it('is read-only for a manager', async () => {
    mockApi({
      'GET /staff/s1': () => json({ data: rec({ can_manage: false, status: 'onboarding' }) }),
    });
    renderRoutes([at('/staff/:recordId', <StaffRecordPage />)], '/staff/s1');
    expect(await screen.findByText('Sipho Dube')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Save changes' })).toBeNull();
    expect(screen.queryByRole('button', { name: /is leaving/ })).toBeNull();
  });
});
