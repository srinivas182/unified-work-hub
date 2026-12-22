import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useLocation } from 'react-router';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { customValue, readCustomFields } from '../../lib/customFields';
import type { CustomField } from '../../lib/jobs';
import { DescribeCard } from './DescribeCard';

afterEach(() => vi.unstubAllGlobals());

function Landed() {
  const state = useLocation().state as { drafted: string };
  return <p>Builder for: {state.drafted}</p>;
}

describe('DescribeCard', () => {
  it('drafts a workflow from typed words and opens it in the builder', async () => {
    const seen = mockApi({
      'POST /workflows/drafts/text': () =>
        json(
          {
            data: { id: 'w9' },
            transcript: 'When an urgent ticket comes in, tell the lead.',
            builder_url: '/workflows/w9/builder',
          },
          201,
        ),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/workflows', <DescribeCard companyId="c1" />), at('/workflows/:id/builder', <Landed />)],
      '/workflows',
    );
    const draft = screen.getByRole('button', { name: 'Draft it' });
    expect(draft).toBeDisabled();
    await user.type(
      screen.getByLabelText('What should happen?'),
      'When an urgent ticket comes in, tell the lead.',
    );
    await user.click(draft);
    expect(
      await screen.findByText('Builder for: When an urgent ticket comes in, tell the lead.'),
    ).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.url.endsWith('/drafts/text'))!
      .clone()
      .json()) as { company_id: string; text: string };
    expect(body.company_id).toBe('c1');
  });

  it('explains plainly when AI is not switched on', async () => {
    mockApi({
      'POST /workflows/drafts/text': () =>
        json(
          {
            type: 'ai-unavailable',
            title: 'AI isn’t switched on yet',
            status: 503,
            detail:
              'Drafting with AI isn’t switched on for this workspace yet. You can still build it in the builder.',
          },
          503,
        ),
    });
    const user = userEvent.setup();
    renderRoutes([at('/workflows', <DescribeCard />)], '/workflows');
    await user.type(
      screen.getByLabelText('What should happen?'),
      'Tell the client when a job closes.',
    );
    await user.click(screen.getByRole('button', { name: 'Draft it' }));
    expect(await screen.findByText(/isn’t switched on for this workspace/)).toBeInTheDocument();
  });
});

describe('custom fields', () => {
  const fields: CustomField[] = [
    { key: 'quote_amount', label: 'Quote amount', type: 'money', required: true },
    { key: 'site', label: 'Site', type: 'text', required: false },
    { key: 'after_hours', label: 'After hours', type: 'checkbox', required: false },
  ];

  it('reads rand as cents, blanks as empty, ticks as yes/no', () => {
    const data = new FormData();
    data.set('custom.quote_amount', '185 000,50');
    data.set('custom.site', '  ');
    expect(readCustomFields(fields, data)).toEqual({
      quote_amount: 18500050,
      site: null,
      after_hours: false,
    });
  });

  it('shows values in plain words', () => {
    expect(customValue(fields[0]!, 18500000)).toBe('R185 000,00');
    expect(customValue(fields[2]!, true)).toBe('Yes');
    expect(customValue(fields[1]!, null)).toBe('–');
  });
});
