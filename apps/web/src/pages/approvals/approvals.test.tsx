import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { formatMoney, toMinor } from '../../lib/approvals';
import { JobTimeTarget } from '../targets/JobTimeTarget';
import { ApprovalDetailPage, ApprovalsPage } from './ApprovalsPage';
import { QuickApprovePage } from './QuickApprovePage';

afterEach(() => vi.unstubAllGlobals());

const summary = {
  id: 'a1',
  company_id: 'c1',
  subject_type: 'quote',
  title: 'Quote Q-1042: campus Wi-Fi',
  amount: 18500000,
  currency: 'ZAR',
  amount_text: 'R185 000,00',
  status: 'pending',
  step: 1,
  step_name: 'Group owner',
  steps_total: 2,
  requested_by: { id: 'u2', name: 'Sipho' },
  job_id: 'j1',
  waiting_for_me: true,
  created_at: '2027-03-01T08:00:00Z',
  decided_at: null,
};

describe('money', () => {
  it('reads rand amounts the way people type them', () => {
    expect(toMinor('185 000')).toBe(18500000);
    expect(toMinor('R185 000,50')).toBe(18500050);
    expect(toMinor('1,234.5')).toBe(123450);
    expect(toMinor('')).toBeNull();
    expect(formatMoney(18500000)).toBe('R185 000,00');
  });
});

describe('Approvals', () => {
  it('lists what is waiting for me', async () => {
    mockApi({ 'GET /approvals': () => json({ data: [summary], waiting_count: 1 }) });
    renderRoutes([at('/approvals', <ApprovalsPage />)], '/approvals');
    expect(await screen.findByText('Your turn')).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Waiting for me (1)' })).toHaveAttribute(
      'aria-selected',
      'true',
    );
    expect(screen.getByRole('link', { name: /Quote Q-1042.*R185 000,00/ })).toHaveAttribute(
      'href',
      '/approvals/a1',
    );
  });

  it('shows the steps and lets me reject with a reason', async () => {
    const detail = {
      ...summary,
      details: '24 access points',
      job: { id: 'j1', reference: 'EKA-7', title: 'Campus Wi-Fi' },
      can_cancel: false,
      steps: [
        {
          name: 'Company owner',
          mode: 'any',
          state: 'approved',
          people: [
            {
              id: 'u3',
              name: 'Lerato',
              status: 'approved',
              channel: 'app',
              comment: null,
              escalated_to: false,
              decided_at: null,
            },
          ],
        },
        {
          name: 'Group owner',
          mode: 'any',
          state: 'waiting',
          people: [
            {
              id: 'u1',
              name: 'Muzi',
              status: 'waiting',
              channel: null,
              comment: null,
              escalated_to: false,
              decided_at: null,
            },
          ],
        },
      ],
    };
    const seen = mockApi({
      'GET /approvals/a1': () => json({ data: detail }),
      'POST /approvals/a1/decide': () =>
        json({ data: { ...detail, status: 'rejected', waiting_for_me: false } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/approvals/:id', <ApprovalDetailPage />)], '/approvals/a1');

    expect(await screen.findByText(/Lerato: approved in the app/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'EKA-7: Campus Wi-Fi' })).toHaveAttribute(
      'href',
      '/jobs/j1',
    );
    await user.click(screen.getByRole('button', { name: 'Reject' }));
    await user.type(screen.getByLabelText(/Why not/), 'Too expensive');
    await user.click(screen.getByRole('button', { name: 'Reject' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toEqual({ decision: 'reject', comment: 'Too expensive' });
  });

  it('approves from the email link without signing in', async () => {
    const token = 'x'.repeat(40);
    const seen = mockApi({
      [`GET /approve/${token}`]: () =>
        json({
          data: {
            title: 'Cable tester',
            subject_type: 'expense',
            amount_text: 'R2 450,00',
            details: null,
            requested_by: 'Sipho',
            approver: 'Lerato',
            step_name: 'Company owner',
            step: 1,
            steps_total: 1,
            requested_at: '2027-03-01T08:00:00Z',
          },
        }),
      [`POST /approve/${token}`]: () => json({ status: 'approved' }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/approve/:token', <QuickApprovePage />)], `/approve/${token}`);
    expect(await screen.findByText('R2 450,00')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Approve' }));
    expect(await screen.findByRole('status')).toHaveTextContent('Approved. Thank you, Lerato.');
    expect(seen.some((r) => r.method === 'POST')).toBe(true);
  });
});

describe('JobTimeTarget', () => {
  it('shows how much working time is left, with words not just colour', async () => {
    mockApi({
      'GET /jobs/j1/time-targets': () =>
        json({
          data: [
            {
              id: 'k1',
              kind: 'resolve',
              target_minutes: 240,
              used_minutes: 190,
              percent: 79,
              due_at: '2027-03-01T10:00:00Z',
              paused: false,
              stage: 'warning',
              escalation_level: 0,
              stopped_at: null,
            },
          ],
        }),
    });
    renderRoutes([at('/', <JobTimeTarget jobId="j1" />)], '/');
    expect(await screen.findByText('50 min left')).toBeInTheDocument();
    expect(screen.getByText(/Time target 4 h \(working time\)/)).toBeInTheDocument();
  });
});

describe('while I’m away (Batch C)', () => {
  it('opens ready filled in from the leave email and hands my approvals to the cover', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /approvals': () => json({ data: [], waiting_count: 0 }),
      'GET /approvals/cover': () =>
        json({
          data: {
            covers: body
              ? [
                  {
                    id: 'cv1',
                    user_id: 'u1',
                    cover_user_id: 'u3',
                    name: 'Thabo',
                    starts_on: '2030-03-01',
                    ends_on: '2030-03-05',
                    note: null,
                    active: false,
                  },
                ]
              : [],
            covering: [],
            is_approver: true,
            colleagues: [
              { id: 'u2', name: 'Sipho' },
              { id: 'u3', name: 'Thabo' },
            ],
          },
        }),
      'POST /approvals/cover': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: {
              id: 'cv1',
              cover_user_id: 'u3',
              starts_on: '2030-03-01',
              ends_on: '2030-03-05',
              note: null,
              handed_over: 0,
            },
          },
          201,
        );
      },
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/approvals', <ApprovalsPage />)],
      '/approvals?cover=1&from=2030-03-01&to=2030-03-05&to_user=u3',
    );
    const who = (await screen.findByRole('combobox', {
      name: 'Send my approvals to',
    })) as HTMLSelectElement;
    expect(who.value).toBe('u3');
    expect((screen.getByLabelText('Until (and including)') as HTMLInputElement).value).toBe(
      '2030-03-05',
    );
    await user.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() =>
      expect(body).toEqual({ cover_user_id: 'u3', starts_on: '2030-03-01', ends_on: '2030-03-05' }),
    );
    expect(
      await screen.findByText(/Thabo decides for you from 0?1 Mar 2030 to 0?5 Mar 2030/),
    ).toBeTruthy();
  });

  it('asks who to choose before saving', async () => {
    mockApi({
      'GET /approvals': () => json({ data: [], waiting_count: 0 }),
      'GET /approvals/cover': () =>
        json({
          data: {
            covers: [],
            covering: [],
            is_approver: true,
            colleagues: [{ id: 'u3', name: 'Thabo' }],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/approvals', <ApprovalsPage />)], '/approvals');
    await user.click(await screen.findByRole('button', { name: 'Choose who decides for me' }));
    await user.click(screen.getByRole('button', { name: 'Save' }));
    expect(
      (await screen.findAllByText('Choose who decides while you’re away.')).length,
    ).toBeGreaterThan(0);
  });
});
