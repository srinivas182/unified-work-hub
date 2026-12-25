import { claimWhat, kmAmount, vatIn } from '../lib/expenses';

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
