import type { ApiClient } from '@uwh/api-client';
import { askLeave, hint, num, statusText, typedDate } from '../lib/leave';
import { offEverywhere } from '../lib/modules';

describe('leave on the phone', () => {
  it('reads typed dates the South African way', () => {
    expect(typedDate('21/12/2026')).toBe('2026-12-21');
    expect(typedDate('1-1-2027')).toBe('2027-01-01');
    expect(typedDate('2027-01-11')).toBe('2027-01-11');
    expect(typedDate('next week')).toBeNull();
  });

  it('shows what comes next under a balance', () => {
    expect(num(13.75)).toBe('13.75');
    expect(
      hint({
        type_id: 'a',
        kind: 'annual',
        name: 'Annual leave',
        color: '#000',
        tracked: true,
        available: 13.75,
        carried: 2,
        carried_use_by: '2099-07-04',
        taken: 0,
        next_earning: { date: '2099-02-05', days: 1.25 },
        note: null,
      }),
    ).toBe('2 from last year, use by 4 Jul 2099 · +1.25 on 5 Feb 2099');
    expect(
      hint({
        type_id: 'p',
        kind: 'parental',
        name: 'Parental leave',
        color: '#000',
        tracked: false,
        taken: 0,
        note: 'Shared between the parents.',
      }),
    ).toBe('Shared between the parents.');
  });
});

describe('asking for leave on the phone', () => {
  it('sends the request and gives the problem back in plain words', async () => {
    const posts: unknown[] = [];
    const api = {
      POST: async (path: string, init: { body: unknown }) => {
        posts.push([path, init.body]);
        return posts.length === 1
          ? { data: { data: { id: 'r1', status: 'pending' } } }
          : { error: { errors: { to: ['You already have leave on some of these days.'] } } };
      },
    } as unknown as ApiClient;
    const ok = await askLeave(api, { type_id: 'annual', from: '2027-01-11', to: '2027-01-15' });
    expect(typeof ok === 'string' ? ok : ok.id).toBe('r1');
    expect(posts[0]).toEqual([
      '/leave/requests',
      { type_id: 'annual', from: '2027-01-11', to: '2027-01-15' },
    ]);
    expect(await askLeave(api, { type_id: 'annual', from: '2027-01-11', to: '2027-01-15' })).toBe(
      'You already have leave on some of these days.',
    );
    expect(statusText.pending).toBe('Waiting for approval');
  });
});

describe('modules on the phone', () => {
  it('hides a module only when every company switched it off', () => {
    expect(offEverywhere({ c1: ['leave', 'desk'], c2: ['leave'] })).toEqual(['leave']);
    expect(offEverywhere({})).toEqual([]);
    expect(offEverywhere(undefined)).toEqual([]);
  });
});
