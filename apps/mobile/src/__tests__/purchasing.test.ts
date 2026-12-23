import { companiesThatCanAsk, linesFor, parseRand, photoTotal } from '../lib/purchasing';

describe('asking to buy on the phone', () => {
  it('finds the companies you can ask for', () => {
    const me = {
      workspace: {
        companies: [
          { id: 'c1', name: 'Ekasi' },
          { id: 'c2', name: 'Julocode' },
        ],
      },
      permissions: { owner: false, companies: { c1: ['purchasing.request.create'], c2: [] } },
    };
    expect(companiesThatCanAsk(me).map((c) => c.id)).toEqual(['c1']);
  });

  it('reads typed rand', () => {
    expect(parseRand('R 1 899,50')).toBe(189950);
    expect(parseRand('x')).toBeNull();
  });

  it('keeps the photo’s priced lines, or sends the typed total as one line', () => {
    const lines = [{ description: 'Cable', quantity_milli: 2000, unit_price_minor: 189900 }];
    expect(photoTotal(lines)).toBe(379800);
    expect(linesFor('Cable', null, lines)).toEqual(lines);
    expect(linesFor('Cable', 400000, lines)).toEqual([
      { description: 'Cable', quantity_milli: 1000, unit_price_minor: 400000 },
    ]);
    expect(
      photoTotal([{ description: 'Plugs', quantity_milli: 1000, unit_price_minor: null }]),
    ).toBeNull();
  });
});
