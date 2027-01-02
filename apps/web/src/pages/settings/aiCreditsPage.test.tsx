import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AiCreditsPage } from './AiCreditsPage';

const calls: string[] = [];
vi.mock('../../lib/jobs', () => ({
  getJson: vi.fn(async (path: string) => {
    calls.push(path);
    if (path === 'ai-credits')
      return {
        data: {
          included: 550,
          used: 14,
          bought: 0,
          left: 536,
          resets_on: '2027-02-01',
          packs: [],
          can_buy: true,
        },
      };
    if (path.includes('company_id'))
      return {
        data: {
          month: '2027-01',
          scope: 'group',
          level: 'departments',
          total: 10,
          rows: [{ key: 'Field', name: 'Field', credits: 7, uses: 7, people: 1 }],
          path: [
            {
              level: 'company',
              name: 'Ekasi iT Solutions',
              company_id: 'ek',
              department: null,
              user_id: null,
            },
          ],
        },
      };
    return {
      data: {
        month: '2027-01',
        scope: 'group',
        level: 'companies',
        total: 14,
        rows: [
          { key: 'ek', name: 'Ekasi iT Solutions', credits: 10, uses: 10, people: 2 },
          { key: 'ju', name: 'Julocode', credits: 4, uses: 4, people: 1 },
        ],
        path: [],
      },
    };
  }),
}));

describe('AI credits page (R2)', () => {
  it('lists companies by use and opens one to see its departments', async () => {
    render(
      <QueryClientProvider client={new QueryClient()}>
        <AiCreditsPage />
      </QueryClientProvider>,
    );
    expect(await screen.findByText('Which company used the most')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Open Ekasi iT Solutions: 10 credits/ }));
    expect(await screen.findByText('Which department used the most')).toBeInTheDocument();
    expect(screen.getByRole('navigation', { name: 'Where you are' })).toHaveTextContent(
      'The whole group',
    );
    expect(calls.some((c) => c.includes('company_id=ek'))).toBe(true);
  });
});
