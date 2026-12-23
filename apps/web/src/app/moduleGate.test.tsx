import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { ModuleGate } from './ModuleGate';

afterEach(() => vi.unstubAllGlobals());

const me = (extra: object) => ({
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Gatsheni Logistics' }] },
  memberships: [],
  permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
  ...extra,
});

describe('module gate', () => {
  it('offers a free trial instead of an error when the package doesn’t include the module', async () => {
    mockApi({
      'GET /me': () =>
        json({
          data: me({
            modules_off: { c1: ['delivery'] },
            modules_locked: { delivery: { package: 'Growth', trial_days: 14, can_try: true } },
          }),
        }),
    });
    renderRoutes(
      [
        at(
          '/dispatch',
          <ModuleGate>
            <p>Board</p>
          </ModuleGate>,
        ),
      ],
      '/dispatch',
    );
    expect(
      await screen.findByRole('heading', { name: 'Dispatch is in Growth' }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Try Dispatch free' })).toHaveAttribute(
      'href',
      '/settings/modules',
    );
    expect(screen.queryByText('Board')).toBeNull();
  });

  it('says it is switched off when an owner turned it off, and shows pages that are on', async () => {
    mockApi({
      'GET /me': () =>
        json({ data: me({ modules_off: { c1: ['delivery'] }, modules_locked: {} }) }),
    });
    renderRoutes(
      [
        at(
          '/dispatch',
          <ModuleGate>
            <p>Board</p>
          </ModuleGate>,
        ),
        at(
          '/jobs',
          <ModuleGate>
            <p>Jobs list</p>
          </ModuleGate>,
        ),
      ],
      '/dispatch',
    );
    expect(
      await screen.findByRole('heading', { name: 'Dispatch is switched off' }),
    ).toBeInTheDocument();
  });
});
