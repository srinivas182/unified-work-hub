import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { StatusPage } from './StatusPage';

afterEach(() => vi.unstubAllGlobals());

describe('StatusPage', () => {
  it('shows each region and incidents with their updates in plain words', async () => {
    mockApi({
      'GET /website/status': () =>
        json({
          data: {
            state: 'slow',
            regions: [{ name: 'South Africa (Johannesburg)', state: 'slow' }],
            incidents: [
              {
                id: 'i1',
                title: 'WhatsApp messages are slow',
                status: 'monitoring',
                started_at: '2027-03-01T08:00:00Z',
                resolved_at: null,
                updates: [
                  {
                    at: '2027-03-01T08:30:00Z',
                    status: 'monitoring',
                    message: 'Meta has fixed it; we’re watching.',
                  },
                ],
              },
            ],
            updated_at: '2027-03-01T08:31:00Z',
          },
        }),
    });
    renderRoutes([at('/status', <StatusPage />)], '/status');
    expect(await screen.findByRole('heading', { name: 'Some problems' })).toBeInTheDocument();
    expect(
      within(screen.getByRole('region', { name: 'Regions' })).getByText(
        'South Africa (Johannesburg)',
      ),
    ).toBeInTheDocument();
    const incidents = screen.getByRole('region', { name: 'Incidents' });
    expect(incidents).toHaveTextContent('WhatsApp messages are slow');
    expect(incidents).toHaveTextContent('ongoing');
    expect(incidents).toHaveTextContent('Meta has fixed it');
  });
});
