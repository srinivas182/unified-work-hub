import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { SummaryStrip } from './SummaryStrip';

afterEach(() => vi.unstubAllGlobals());

describe('summary strip', () => {
  it('shows each figure with its tone in words, and money from cents', async () => {
    mockApi({
      'GET /summary/client/c9': () =>
        json({
          data: {
            figures: [
              {
                key: 'owed',
                label: 'Owes you',
                value: 1234500,
                format: 'rands',
                tone: 'bad',
                hint: 'R 4 000 late',
                link: null,
              },
              {
                key: 'open_jobs',
                label: 'Open jobs',
                value: 3,
                format: 'count',
                tone: 'neutral',
                hint: null,
                link: null,
              },
            ],
          },
        }),
    });
    renderRoutes([at('/', <SummaryStrip subject="client" id="c9" />)], '/');
    expect(await screen.findByText('Owes you')).toBeInTheDocument();
    expect(screen.getByText(/12.345/)).toBeInTheDocument();
    expect(screen.getByText(/needs attention/)).toBeInTheDocument();
    expect(screen.getByText('R 4 000 late')).toBeInTheDocument();
  });

  it('shows nothing when the record can’t be seen', async () => {
    const seen = mockApi({ 'GET /summary/job/j1': () => json({ title: 'Not found' }, 404) });
    const { container } = renderRoutes([at('/', <SummaryStrip subject="job" id="j1" />)], '/');
    await vi.waitFor(() => expect(seen.length).toBeGreaterThan(0));
    await vi.waitFor(() => expect(container.querySelector('[aria-label="Summary"]')).toBeNull());
    await vi.waitFor(() => expect(container.querySelector('.animate-pulse')).toBeNull());
  });
});
