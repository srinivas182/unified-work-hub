import { logNote, rands, sortDeals, tidyNote, type MyDeal } from '@/lib/sales';

const deal = (id: string, value: number, stuck = false): MyDeal => ({
  id,
  company_id: 'c1',
  stage_id: 's1',
  stage_name: 'Quote sent',
  title: id,
  value_minor: value,
  client: null,
  days_in_stage: 1,
  days_quiet: stuck ? 9 : 1,
  stuck,
});

describe('sales on the phone', () => {
  it('writes money plainly and puts quiet deals first, then the biggest', () => {
    expect(rands(4500000)).toBe('R 45 000');
    expect(
      sortDeals([deal('small', 100), deal('big', 900), deal('quiet', 50, true)]).map((d) => d.id),
    ).toEqual(['quiet', 'big', 'small']);
  });

  it('saves the tidied note with the next step on the client’s timeline', async () => {
    const post = jest.fn().mockResolvedValue({ response: { ok: true } });
    await logNote({ POST: post } as never, 'cl1', {
      kind: 'visit',
      body: 'Visited the clinic.',
      next_step: 'Send the quote',
      stage_id: null,
      from_ai: true,
    });
    expect(post).toHaveBeenCalledWith('/clients/{client}/activities', {
      params: { path: { client: 'cl1' } },
      body: { kind: 'visit', body: 'Visited the clinic.\n\nNext: Send the quote' },
    });
  });

  it('keeps what was said when the tidy-up isn’t available', async () => {
    const post = jest.fn().mockRejectedValue(new Error('offline'));
    expect(await tidyNote({ POST: post } as never, 'went to the clinic', [])).toEqual({
      kind: 'note',
      body: 'went to the clinic',
      next_step: null,
      stage_id: null,
      from_ai: false,
    });
  });
});
