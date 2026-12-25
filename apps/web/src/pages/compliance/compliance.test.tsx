import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { passes, range, type DueCheck } from '../../lib/compliance';
import { CheckDialog } from './CheckDialog';
import { PopiaTab } from './PopiaTab';

afterEach(() => vi.unstubAllGlobals());

const fridge: DueCheck = {
  id: 'k1',
  company_id: 'c1',
  name: 'Fridge and freezer temperatures',
  place: 'Kitchen',
  every: 'day',
  items: [
    { key: 'fridge', label: 'Fridge temperature', type: 'number', min: 0, max: 5, unit: '°C' },
    { key: 'seals', label: 'Door seals clean and closing', type: 'yes_no' },
  ],
  assignee_id: null,
  assignee: null,
  owner_id: 'u1',
  owner: 'Muzi',
  next_due_on: '2027-02-01',
  active: true,
  last: null,
  late: false,
  until: '2027-02-01',
};

describe('check rules', () => {
  it('passes and fails answers the way the server does', () => {
    expect(passes(fridge.items[0]!, '4')).toBe(true);
    expect(passes(fridge.items[0]!, '8.5')).toBe(false);
    expect(passes(fridge.items[1]!, 'no')).toBe(false);
    expect(passes(fridge.items[1]!, 'na')).toBe(true);
    expect(range(fridge.items[0]!)).toBe('0 to 5 °C');
  });
});

describe('doing a check', () => {
  it('flags what fails, asks what’s wrong, and sends it once', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'POST /compliance/checklists/k1/runs': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: {
              id: 'r1',
              checklist: fridge.name,
              failed: 1,
              jobs: [{ id: 'j1', reference: 'EKA-90', title: 'Fix', open: true }],
              results: [],
            },
          },
          201,
        );
      },
    });
    const done = vi.fn();
    renderRoutes([at('/', <CheckDialog check={fridge} onClose={() => {}} onDone={done} />)], '/');
    await userEvent.type(screen.getByLabelText('Fridge temperature'), '8,5');
    await userEvent.click(screen.getByRole('button', { name: 'Yes' }));
    expect(screen.getByRole('status')).toHaveTextContent(
      '1 thing needs fixing. A job goes to Muzi for each.',
    );
    await userEvent.type(
      screen.getByLabelText("What's wrong: Fridge temperature"),
      'Door left open',
    );
    await userEvent.click(screen.getByRole('button', { name: /Done/ }));
    await waitFor(() => expect(done).toHaveBeenCalled());
    expect(sent).toMatchObject({
      answers: { fridge: { answer: 8.5, note: 'Door left open' }, seals: { answer: 'yes' } },
    });
    expect(typeof sent?.client_ref).toBe('string');
  });
});

describe('POPIA records', () => {
  it('says what’s still to do, and walks a security compromise through both reports', async () => {
    const patched: Record<string, unknown>[] = [];
    mockApi({
      'GET /compliance/popia': () =>
        json({
          data: {
            profile: {
              officer_id: null,
              officer: null,
              deputies: [],
              registered_on: null,
              registration_ref: null,
              paia_manual_on: null,
              paia_manual_url: null,
            },
            activities: 0,
            requests_open: 0,
            requests_late: 0,
            breaches_open: 1,
            todo: ['Name your Information Officer.', 'Finish reporting a security compromise.'],
            portal: 'https://eservices.inforegulator.org.za',
          },
        }),
      'GET /compliance/popia/requests': () => json({ data: [] }),
      'GET /compliance/popia/register': () =>
        json({
          data: {
            activities: [],
            suggestions: [
              { key: 'staff', name: 'Staff records and payroll', purpose: 'p', people: 'Staff' },
            ],
          },
        }),
      'GET /compliance/popia/breaches': () =>
        json({
          data: [
            {
              id: 'b1',
              found_at: '2027-02-08T07:00:00+00:00',
              what_happened: 'Laptop stolen',
              kind_labels: ['Contact details'],
              people_affected: 240,
              contained: null,
              regulator_at: null,
              regulator_ref: null,
              people_told_at: null,
              people_told_how: null,
              job_id: 'j1',
              done: false,
              portal: 'https://eservices.inforegulator.org.za',
            },
          ],
        }),
      'PATCH /compliance/popia/breaches/b1': async (r) => {
        patched.push((await r.json()) as Record<string, unknown>);
        return json({ data: {} });
      },
    });
    renderRoutes([at('/', <PopiaTab company="c1" today="2027-02-08" />)], '/');
    expect(await screen.findByText('2 things still to do for POPIA')).toBeInTheDocument();
    expect(
      await screen.findByRole('button', { name: /Staff records and payroll/ }),
    ).toBeInTheDocument();
    await userEvent.click(await screen.findByRole('button', { name: /Laptop stolen/ }));
    expect(screen.getByRole('link', { name: /Open the eServices portal/ })).toHaveAttribute(
      'href',
      'https://eservices.inforegulator.org.za',
    );
    await userEvent.type(screen.getByLabelText('The portal’s reference'), 'SC-2027-00451');
    await userEvent.click(screen.getByRole('button', { name: 'Reported' }));
    await waitFor(() =>
      expect(patched[0]).toEqual({ regulator: true, regulator_ref: 'SC-2027-00451' }),
    );
  });
});
