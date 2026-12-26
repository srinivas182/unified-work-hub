import type { ApiClient } from '@uwh/api-client';
import { askLeave, hint, num, statusText, typedDate } from '../lib/leave';
import { memberCompanyIds, menuAccess, offEverywhere } from '../lib/modules';
import { myKeyDates, whenWords } from '../lib/keyDates';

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
    // Bookings is on only in a company the technician doesn't work in.
    expect(offEverywhere({ c1: ['bookings'], c2: [] }, ['c1'])).toEqual(['bookings']);
    expect(offEverywhere({ c1: ['bookings'], c2: [] }, null)).toEqual([]);
    expect(offEverywhere(undefined)).toEqual([]);
  });
});

describe('key dates on the phone', () => {
  it('asks for my dates around today and says when in plain words', async () => {
    let asked = '';
    const api = {
      GET: async (path: string) => {
        asked = path;
        return {
          data: {
            data: {
              dates: [
                {
                  id: 'k1',
                  label: 'Plea due',
                  kind: 'court',
                  due_on: '2027-02-18',
                  days: 3,
                  done: false,
                  job: null,
                },
              ],
            },
          },
        };
      },
    } as unknown as ApiClient;
    const rows = await myKeyDates(api, new Date(2027, 1, 15));
    expect(asked).toBe('/key-dates?from=2027-02-01&to=2027-03-17&mine=1');
    expect(rows[0]!.label).toBe('Plea due');
    expect(whenWords(3)).toBe('in 3 days');
  });
});

describe('companies the person works in', () => {
  it('is every company for group roles and the member companies otherwise', () => {
    expect(memberCompanyIds({ permissions: { owner: true, group: [], companies: {} } })).toBeNull();
    expect(
      memberCompanyIds({ permissions: { owner: false, group: ['x'], companies: {} } }),
    ).toBeNull();
    expect(
      memberCompanyIds({ permissions: { owner: false, group: [], companies: { c1: ['a'] } } }),
    ).toEqual(['c1']);
  });
});

describe('what the More menu shows (53G)', () => {
  it('collects permissions held anywhere, and everything for the owner', async () => {
    const as = (permissions: unknown) =>
      ({
        GET: async () => ({ data: { data: { modules_off: { c1: ['sales'] }, permissions } } }),
      }) as unknown as ApiClient;
    const hr = await menuAccess(
      as({ owner: false, group: [], companies: { c1: ['staff.record.manage'] } }),
    );
    expect(hr.perms).toEqual(['staff.record.manage']);
    expect(hr.off).toEqual(['sales']);
    expect((await menuAccess(as({ owner: true, group: [], companies: {} }))).perms).toBeNull();
  });
});
