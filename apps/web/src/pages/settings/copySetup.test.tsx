import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { CopySetupPage } from './CopySetupPage';

afterEach(() => vi.unstubAllGlobals());

const me = (owner: boolean) => ({
  user: { id: 'u1', name: 'Muzi' },
  workspace: {
    name: 'Gatsheni Live',
    host: 'g',
    companies: [
      { id: 'p1', name: 'Ekasi iT Solutions' },
      { id: 'p2', name: 'Julocode' },
    ],
  },
  memberships: [],
  permissions: {
    owner,
    group: [],
    companies: { p1: ['setup.company.run'] },
    guest_company_ids: [],
  },
  modules_off: {},
});
const preview = {
  made_at: '2026-12-26T08:00:00Z',
  from: 'Gatsheni Holdings',
  companies: [
    { ref: 'c1', name: 'Ekasi iT Solutions', match: 'p1' },
    { ref: 'c2', name: 'Gatsheni Holdings', match: null },
  ],
  here: [
    { id: 'p1', name: 'Ekasi iT Solutions' },
    { id: 'p2', name: 'Julocode' },
  ],
  sections: [
    {
      key: 'job_types',
      label: 'Job types and checklists',
      count: 2,
      lines: ['Job type “Call-out”', 'Checklist “Wi-Fi install”'],
    },
    {
      key: 'workflows',
      label: 'Workflows (arrive switched off)',
      count: 1,
      lines: ['“Urgent call-outs”, 3 steps'],
    },
  ],
};

describe('CopySetupPage (Sprint 48A)', () => {
  it('shows every change and the company matches before copying a set-up file', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me(true) }),
      'POST /setup/bundle/preview': () => json({ data: preview }),
      'POST /setup/bundle/apply': () =>
        json({
          data: [
            {
              key: 'job_types',
              label: 'Job types and checklists',
              added: 2,
              skipped: 0,
              notes: [],
            },
            {
              key: 'workflows',
              label: 'Workflows (arrive switched off)',
              added: 1,
              skipped: 0,
              notes: [],
            },
          ],
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/copy-setup', <CopySetupPage />)], '/settings/copy-setup');

    expect(
      await screen.findByText(/Never people, clients, messages, files or inboxes/),
    ).toBeInTheDocument();
    const file = new File([JSON.stringify({ format: 'uwh-setup', version: 1 })], 'setup.json', {
      type: 'application/json',
    });
    await user.upload(screen.getByLabelText('Set-up file'), file);

    const added = await screen.findByRole('region', { name: 'What will be added' });
    expect(added).toHaveTextContent('Job types and checklists · 2');
    expect(added).toHaveTextContent('“Urgent call-outs”, 3 steps');
    expect(screen.getByLabelText('Company for Ekasi iT Solutions')).toHaveValue('p1');
    expect(screen.getByLabelText('Company for Gatsheni Holdings')).toHaveValue('');
    await user.selectOptions(screen.getByLabelText('Company for Gatsheni Holdings'), 'p2');
    await user.click(screen.getByRole('button', { name: 'Copy into this workspace' }));

    const copied = await screen.findByRole('list', { name: 'What was copied' });
    expect(within(copied).getAllByRole('listitem')[1]).toHaveTextContent(
      'Workflows (arrive switched off): 1 added',
    );
    const apply = calls.find((r) => r.url.endsWith('/setup/bundle/apply'));
    const sent = (await apply!.clone().json()) as { companies: Record<string, string> };
    expect(sent.companies).toEqual({ c1: 'p1', c2: 'p2' });
  });

  it('tells a company owner that only the group owner or admins can copy the whole set-up', async () => {
    mockApi({ 'GET /me': () => json({ data: me(false) }) });
    renderRoutes([at('/settings/copy-setup', <CopySetupPage />)], '/settings/copy-setup');
    expect(await screen.findByText(/Only the group’s owner or admins/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Download set-up/ })).not.toBeInTheDocument();
  });
});
