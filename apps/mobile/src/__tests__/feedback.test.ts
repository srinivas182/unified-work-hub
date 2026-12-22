import type { ApiClient } from '@uwh/api-client';
import { listFeedback, sendFeedback, vote } from '@/lib/feedback';
import { saveThemeChoice, themeChoice } from '@/lib/preferences';
import { modeFor, resolveTheme } from '@/lib/theme';

describe('ideas and issues on the phone', () => {
  it('lists ideas, sends a new one and votes', async () => {
    const item = { id: 'f1', kind: 'idea', title: 'Offline photos', votes: 2, voted: false };
    const GET = jest.fn(async () => ({ data: { data: [item] } }));
    const POST = jest.fn(async () => ({
      response: { ok: true },
      data: { data: { ...item, votes: 3, voted: true } },
    }));
    const api = { GET, POST } as unknown as ApiClient;
    expect((await listFeedback(api, 'idea'))[0]!.title).toBe('Offline photos');
    expect(GET).toHaveBeenCalledWith('/feedback', { params: { query: { kind: 'idea' } } });
    expect(await sendFeedback(api, 'issue', 'Map won’t load', '', 'mobile')).toBeNull();
    expect(POST).toHaveBeenCalledWith('/feedback', {
      body: { kind: 'issue', title: 'Map won’t load', details: null, page: 'mobile' },
    });
    expect((await vote(api, 'f1'))?.votes).toBe(3);
  });

  it('asks for a title before sending, and explains when there is no signal', async () => {
    const POST = jest.fn(async () => {
      throw new Error('offline');
    });
    const api = { POST } as unknown as ApiClient;
    expect(await sendFeedback(api, 'idea', 'ab', '', 'mobile')).toContain('short title');
    expect(await sendFeedback(api, 'idea', 'A real idea', '', 'mobile')).toContain('signal');
  });
});

describe('light or dark', () => {
  it('follows the phone unless the person chose', () => {
    expect(modeFor('system', 'dark')).toBe('dark');
    expect(modeFor('system', null)).toBe('light');
    expect(modeFor('light', 'dark')).toBe('light');
    expect(resolveTheme(undefined, 'dark').colors.background).not.toBe(
      resolveTheme().colors.background,
    );
    expect(resolveTheme({ primaryColor: '#7C3AED' }, 'dark').colors.brand).toBe('#7C3AED');
  });

  it('reads and saves the choice with the account', async () => {
    const GET = jest.fn(async () => ({ data: { data: { theme: 'dark' } } }));
    const PUT = jest.fn(async () => ({ response: { ok: true } }));
    const api = { GET, PUT } as unknown as ApiClient;
    expect(await themeChoice(api)).toBe('dark');
    expect(await saveThemeChoice(api, 'system')).toBe(true);
    expect(PUT).toHaveBeenCalledWith('/me/preferences', { body: { theme: 'system' } });
  });
});
