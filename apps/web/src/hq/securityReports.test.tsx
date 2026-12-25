import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { SecurityReportsPage } from './SecurityReportsPage';

afterEach(() => vi.unstubAllGlobals());

const report = {
  id: 'r1',
  reference: 'SEC-7K2Q9',
  reporter_name: 'Lerato M',
  reporter_email: 'lerato@example.org',
  title: 'Invoice link shows another customer',
  details: 'Open /invoices/123 signed in as another workspace.',
  affected: '/invoices/123',
  status: 'new',
  severity: null,
  reward_minor: null,
  paid_at: null,
  credit_name: 'Lerato M',
  note: null,
  created_at: new Date().toISOString(),
  fixed_at: null,
};

describe('SecurityReportsPage (Sprint 46B)', () => {
  it('confirms a report with a severity, which suggests the reward, and emails the researcher', async () => {
    const calls = mockApi({
      'GET /hq/security-reports': () => json({ data: [report] }),
      'PATCH /hq/security-reports/r1': () =>
        json({ data: { ...report, status: 'valid', severity: 'high', reward_minor: 1500000 } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <SecurityReportsPage />)], '/');
    expect(await screen.findByText(/1 new report waits/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Invoice link shows another customer/ }));
    expect(screen.getByText(/happy to be thanked by name/)).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('Status'), 'valid');
    await user.selectOptions(screen.getByLabelText('How serious'), 'high');
    expect(screen.getByLabelText('Reward (rand)')).toHaveAttribute('placeholder', '15000 (usual)');
    await user.click(screen.getByRole('button', { name: 'Save and email them' }));
    const patch = calls.find((r) => r.method === 'PATCH');
    expect(await patch?.clone().json()).toMatchObject({
      status: 'valid',
      severity: 'high',
      reward_minor: null,
    });
  });
});
