import type { ApiClient } from '@uwh/api-client';
import { claimWhat, expenseCompany, kmAmount, vatIn } from '../lib/expenses';

describe('expense claims on the phone', () => {
  it('works out VAT, kilometres and the plain name of a claim', () => {
    expect(vatIn(115_000)).toBe(15_000);
    expect(kmAmount(42.5, 495)).toBe(21_038);
    expect(
      claimWhat({ kind: 'spend', km: null, category_label: 'Fuel', merchant: 'Engen Soweto' }),
    ).toBe('Fuel at Engen Soweto');
    expect(claimWhat({ kind: 'km', km: 12, category_label: 'Kilometres', merchant: null })).toBe(
      '12.0 km in own car',
    );
  });
});

describe('which company a screen uses (53G)', () => {
  const me = {
    workspace: {
      companies: [
        { id: 'ecd', name: 'Bright Start ECD Centre' },
        { id: 'shop', name: 'Kasi Corner Store' },
      ],
    },
    modules_off: { ecd: [], shop: ['expenses'] },
    permissions: { owner: false, group: [], companies: { shop: ['compliance.check.do'] } },
  };
  const api = { GET: async () => ({ data: { data: me } }) } as unknown as ApiClient;

  it('asks for the module named and only in companies the person works in', async () => {
    expect(await expenseCompany(api, 'compliance')).toEqual({
      id: 'shop',
      name: 'Kasi Corner Store',
    });
    expect(await expenseCompany(api)).toBeNull();
  });
});
