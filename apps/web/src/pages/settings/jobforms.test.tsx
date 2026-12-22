import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { JobFormsPage } from './JobFormsPage';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const type = {
  id: 't1',
  key: 'project',
  name: 'Project',
  company_id: 'c1',
  default_status: 'to-do',
  is_default: false,
  statuses: [{ key: 'to-do', name: 'To do', category: 'open' }],
  fields: [{ key: 'site', label: 'Site', type: 'text', required: true }],
};

describe('job form designer', () => {
  it('adds a field from the palette, shows it in the preview, reorders and saves', async () => {
    const seen = mockApi({
      'GET /companies': () =>
        json({
          data: [{ id: 'c1', name: 'Ekasi iT Solutions', archived: false }],
          wording_terms: {},
        }),
      'GET /companies/c1/job-types': () => json({ data: [type] }),
      'PUT /job-types/t1': () => json({ data: type }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/job-forms', <JobFormsPage />)], '/settings/job-forms');
    await user.click(await screen.findByRole('button', { name: 'Add a amount (rand) field' }));
    const preview = screen.getByRole('group', { name: 'Preview' });
    expect(within(preview).getByText(/Amount \(rand\)/)).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Move Amount (rand) up' }));
    await user.click(screen.getByRole('button', { name: 'Save the form' }));
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as { fields: { key: string; type: string }[] };
    expect(body.fields.map((f) => f.type)).toEqual(['money', 'text']);
  });
});
