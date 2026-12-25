import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { claimWhat, vatIn, type ClaimDetail, type ExpenseSettings } from '../../lib/expenses';
import { sourceLink } from '../../lib/approvals';
import { ClaimDialog } from './ClaimDialog';
import { ClaimPage } from './ClaimPage';

// jsdom files can't go through fetch in Vitest, so the slip upload is stubbed; the API test covers the real upload.
vi.mock('../../lib/expenses', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../lib/expenses')>()),
  sendReceipt: vi.fn(async () => ({
    receipt: 'r1.jpg',
    name: 'slip.jpg',
    is_image: true,
    suggestion: {
      merchant: 'Builders Warehouse Rivonia',
      spent_on: '2026-12-22',
      amount_minor: 114_999,
      vat_minor: 15_000,
      category: 'materials',
    },
  })),
}));

afterEach(() => vi.unstubAllGlobals());

const settings: ExpenseSettings = {
  km_rate_minor: 495,
  receipt_over_minor: 0,
  sars_km_rate_minor: 495,
  can_manage: false,
  categories: [
    { key: 'fuel', label: 'Fuel', vat: false },
    { key: 'materials', label: 'Materials and tools', vat: true },
  ],
};

const claim: ClaimDetail = {
  id: 'e1',
  company_id: 'c1',
  claimant: { id: 'u1', name: 'Thabo Nkosi' },
  mine: true,
  kind: 'spend',
  spent_on: '2026-12-22',
  merchant: 'Builders Warehouse Rivonia',
  category: 'materials',
  category_label: 'Materials and tools',
  description: 'Trunking',
  amount_minor: 114_999,
  vat_minor: 15_000,
  km: null,
  rate_minor: null,
  job: null,
  has_receipt: true,
  no_receipt_reason: null,
  status: 'declined',
  decided_at: '2026-12-23T08:00:00+00:00',
  paid_on: null,
  paid_ref: null,
  created_at: '2026-12-22T10:00:00+00:00',
  receipt: { name: 'slip.jpg', url: 'http://api/expenses/receipt?p=x', is_image: true },
  reason: 'Buy from our supplier account',
  approval_request_id: 'a1',
  can_withdraw: false,
  can_pay: false,
};

describe('expense words', () => {
  it('works out VAT inside an amount and names claims plainly', () => {
    expect(vatIn(115_000)).toBe(15_000);
    expect(claimWhat({ kind: 'km', km: 42.5, category_label: 'Kilometres', merchant: null })).toBe(
      '42.5 km in own car',
    );
    expect(claimWhat(claim)).toBe('Materials and tools at Builders Warehouse Rivonia');
    expect(sourceLink({ module: 'expenses', id: 'e1' })).toEqual({
      to: '/expenses/e1',
      label: 'Open the claim and its slip',
    });
  });
});

describe('claiming from a photo of the slip', () => {
  it('fills the claim in from the slip, asks before claiming twice, and sends it', async () => {
    const sent: Record<string, unknown>[] = [];
    mockApi({
      'GET /expenses/settings': () => json({ data: settings }),
      'GET /jobs': () => json({ data: [] }),
      'POST /expenses': async (r) => {
        const body = (await r.json()) as Record<string, unknown>;
        sent.push(body);
        return body.confirm_duplicate
          ? json({ data: { ...claim, status: 'submitted' } }, 201)
          : json(
              {
                type: 'x/duplicate',
                title: 'Already claimed?',
                status: 409,
                detail:
                  'You already claimed R 1 149.99 on 22 Dec at Builders Warehouse Rivonia. Claim it again?',
              },
              409,
            );
      },
    });
    const saved = vi.fn();
    renderRoutes(
      [
        at(
          '/',
          <ClaimDialog companyId="c1" today="2026-12-24" onClose={() => {}} onSaved={saved} />,
        ),
      ],
      '/',
    );
    await userEvent.upload(
      screen.getByLabelText('Photo of the slip'),
      new File(['x'], 'slip.jpg', { type: 'image/jpeg' }),
    );
    expect(await screen.findByText(/We filled this in from the slip/)).toBeInTheDocument();
    expect(screen.getByLabelText('Where')).toHaveValue('Builders Warehouse Rivonia');
    expect(screen.getByLabelText('Amount paid (R)')).toHaveValue('1149.99');
    expect(screen.getByLabelText('VAT on the slip (R)')).toHaveValue('150');
    await userEvent.click(screen.getByRole('button', { name: 'Send for approval' }));
    expect(await screen.findByText(/Claim it again\?/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Yes, claim it again' }));
    await waitFor(() => expect(saved).toHaveBeenCalled());
    expect(sent[1]).toMatchObject({
      merchant: 'Builders Warehouse Rivonia',
      category: 'materials',
      amount_minor: 114_999,
      vat_minor: 15_000,
      receipt: 'r1.jpg',
      confirm_duplicate: true,
      spent_on: '2026-12-22',
    });
  });

  it('says fuel has no VAT to claim, and works out kilometres', async () => {
    mockApi({
      'GET /expenses/settings': () => json({ data: settings }),
      'GET /jobs': () => json({ data: [] }),
    });
    renderRoutes(
      [
        at(
          '/',
          <ClaimDialog companyId="c1" today="2026-12-24" onClose={() => {}} onSaved={() => {}} />,
        ),
      ],
      '/',
    );
    await screen.findByRole('option', { name: 'Fuel' });
    await userEvent.selectOptions(screen.getByLabelText('What for'), 'fuel');
    expect(
      screen.getByText('Fuel has no VAT to claim back (it’s zero-rated).'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: /I drove my own car/ }));
    await userEvent.type(screen.getByLabelText('Kilometres'), '42.5');
    expect(screen.getByRole('status')).toHaveTextContent('At R 4.95 a kilometre: R 210.38');
  });
});

describe('a claim that was turned down', () => {
  it('shows why, with the slip', async () => {
    mockApi({ 'GET /expenses/e1': () => json({ data: claim }) });
    renderRoutes([at('/expenses/:id', <ClaimPage />)], '/expenses/e1');
    expect(
      await screen.findByText('Not approved: “Buy from our supplier account”'),
    ).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Slip for Materials and tools/ })).toHaveAttribute(
      'src',
      'http://api/expenses/receipt?p=x',
    );
  });
});
