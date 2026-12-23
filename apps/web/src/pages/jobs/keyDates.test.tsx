import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { whenWords, type KeyDate } from '../../lib/keyDates';
import { JobKeyDates } from './JobKeyDates';
import { KeyDatesPage } from '../keydates/KeyDatesPage';
import { ClientDocsPage } from '../clients/ClientDocsPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Lindiwe' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Mokoena Inc' }] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
};
const date = (extra: Partial<KeyDate>): KeyDate => ({
  id: 'k1',
  job_id: 'j1',
  company_id: 'c1',
  label: 'Plea due',
  kind: 'court',
  due_on: '2027-02-18',
  days: 3,
  remind_days: [3, 1],
  done: false,
  job: {
    id: 'j1',
    reference: 'MOK-12',
    title: 'Ndlovu v Metro Motors',
    owner: { id: 'u2', name: 'Sipho' },
  },
  ...extra,
});

describe('key dates', () => {
  it('says when in plain words', () => {
    expect(whenWords(0)).toBe('today');
    expect(whenWords(1)).toBe('tomorrow');
    expect(whenWords(3)).toBe('in 3 days');
    expect(whenWords(-2)).toBe('2 days ago');
  });

  it('adds SARS dates worked out by the rules, and marks a date done', async () => {
    const calls: string[] = [];
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /jobs/j1/key-dates': () => json({ data: [date({})] }),
      'GET /key-dates/sars': () =>
        json({
          data: [
            {
              date: '2027-02-26',
              label: 'Provisional tax, second payment (February year-end)',
              rule: 'Last business day of February',
            },
          ],
        }),
      'POST /jobs/j1/key-dates': async (r) => {
        calls.push(`add:${JSON.stringify(await r.json())}`);
        return json({ data: date({}) }, 201);
      },
      'PATCH /key-dates/k1': async (r) => {
        calls.push(`patch:${JSON.stringify(await r.json())}`);
        return json({ data: date({ done: true }) });
      },
    });
    renderRoutes([at('/jobs/j1', <JobKeyDates job={{ id: 'j1' }} canChange />)], '/jobs/j1');
    expect(await screen.findByText(/in 3 days · reminders 3, 1 days before/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'SARS dates' }));
    await userEvent.click(
      await screen.findByRole('checkbox', { name: /Provisional tax, second payment/ }),
    );
    await userEvent.click(screen.getByRole('button', { name: 'Add 1 date' }));
    await waitFor(() =>
      expect(calls).toContain(
        'add:{"label":"Provisional tax, second payment (February year-end)","kind":"sars","due_on":"2027-02-26"}',
      ),
    );
    await userEvent.click(screen.getByRole('button', { name: /Done/ }));
    await waitFor(() => expect(calls).toContain('patch:{"done":true}'));
  });

  it('lists everything coming up, overdue first', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /key-dates': () =>
        json({
          data: {
            overdue: 1,
            dates: [
              date({ id: 'k0', label: 'VAT201', kind: 'sars', days: -2, due_on: '2027-02-13' }),
              date({}),
            ],
          },
        }),
    });
    renderRoutes([at('/key-dates', <KeyDatesPage />)], '/key-dates');
    const overdue = await screen.findByRole('region', { name: 'Overdue' });
    expect(within(overdue).getByText('VAT201')).toBeInTheDocument();
    expect(
      within(screen.getByRole('region', { name: 'This week' })).getByText('Plea due'),
    ).toBeInTheDocument();
    expect(
      screen.getAllByRole('link', { name: /MOK-12 Ndlovu v Metro Motors · Sipho/ }),
    ).toHaveLength(2);
  });
});

describe("the client's own page", () => {
  it('shows what is needed with the reason a document came back, and where the matter stands', async () => {
    mockApi({
      'GET /client-docs/t0k3n': () =>
        json({
          data: {
            company: { name: 'Mokoena Inc', color: '#0f766e' },
            client: 'Thandi Ndlovu',
            documents: [
              {
                id: 'd1',
                label: 'ID or passport',
                kind: 'id_document',
                status: 'accepted',
                reason: null,
                file_name: 'id.jpg',
              },
              {
                id: 'd2',
                label: 'Proof of address (not older than 3 months)',
                kind: 'proof_of_address',
                status: 'rejected',
                reason: 'It’s from 2025.',
                file_name: 'bill.jpg',
              },
            ],
            matters: [
              {
                reference: 'MOK-12',
                title: 'Ndlovu v Metro Motors',
                status: 'In progress',
                next_date: { label: 'Trial', due_on: '2027-05-04' },
              },
            ],
          },
        }),
    });
    renderRoutes([at('/d/:token', <ClientDocsPage />)], '/d/t0k3n');
    expect(
      await screen.findByText('We need one document from you. A clear photo is fine.'),
    ).toBeInTheDocument();
    expect(screen.getByText('“It’s from 2025.”')).toBeInTheDocument();
    expect(
      screen.getByLabelText('Send Proof of address (not older than 3 months)'),
    ).toBeInTheDocument();
    expect(screen.queryByLabelText('Send ID or passport')).toBeNull();
    expect(screen.getByText(/next: Trial/)).toBeInTheDocument();
  });
});
