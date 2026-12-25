import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { unseenCount } from '../lib/feedback';
import { WhatsNew } from './WhatsNew';

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

const entries = [
  { id: 'b', title: 'Voice notes on jobs', body: 'Hold the mic.', published_on: '2026-12-24' },
  { id: 'a', title: 'Dark mode', body: 'Settings → Look.', published_on: '2026-12-10' },
];

describe('WhatsNew', () => {
  it('counts only entries newer than the one last opened', () => {
    expect(unseenCount(entries, '')).toBe(2);
    expect(unseenCount(entries, 'a')).toBe(1);
    expect(unseenCount(entries, 'b')).toBe(0);
  });

  it('shows a dot until opened, then lists the notes newest first', async () => {
    localStorage.setItem('uwh.whats-new.seen', 'a');
    mockApi({ 'GET /changelog': () => json({ data: entries }) });
    const user = userEvent.setup();
    renderRoutes([at('/', <WhatsNew />)], '/');
    await user.click(await screen.findByRole('button', { name: 'What’s new (1 new)' }));
    const dialog = screen.getByRole('dialog', { name: 'What’s new' });
    expect(dialog).toHaveTextContent(/New\s*Voice notes on jobs/);
    expect(dialog).toHaveTextContent('Dark mode');
    expect(screen.getByRole('button', { name: 'What’s new' })).toBeInTheDocument();
    expect(localStorage.getItem('uwh.whats-new.seen')).toBe('b');
  });

  it('stays out of the way when nothing has been published', async () => {
    mockApi({ 'GET /changelog': () => json({ data: [] }) });
    const view = renderRoutes([at('/', <WhatsNew />)], '/');
    await new Promise((r) => setTimeout(r, 20));
    expect(view.container).toBeEmptyDOMElement();
  });
});

describe('WhatsNew thanks (Sprint 46B)', () => {
  it('thanks the people who asked, by the name they chose', async () => {
    mockApi({
      'GET /changelog': () =>
        json({
          data: [
            {
              id: 'c',
              title: 'Voice notes on jobs',
              body: 'Hold the mic.',
              published_on: '2027-03-08',
              thanks: ['Sipho at Julocode', 'Thandi at Ekasi iT Solutions'],
            },
          ],
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <WhatsNew />)], '/');
    await user.click(await screen.findByRole('button', { name: /What’s new/ }));
    expect(screen.getByRole('dialog')).toHaveTextContent(
      'Thanks to Sipho at Julocode and Thandi at Ekasi iT Solutions for asking.',
    );
  });
});
