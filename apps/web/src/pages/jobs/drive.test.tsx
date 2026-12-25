import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { JobDriveFiles } from './JobDriveFiles';
import { DriveCopiesCard } from '../settings/DriveCopiesCard';

afterEach(() => vi.unstubAllGlobals());

const status = {
  connection: {
    provider: 'microsoft',
    label: 'OneDrive',
    address: 'tech@ekasi.co.za',
    status: 'active',
    last_error: null,
  },
  available: [],
};

describe('OneDrive and Google Drive', () => {
  it('browses folders and attaches files to a job as links', async () => {
    let attached: unknown = null;
    mockApi({
      'GET /drives': () => json({ data: status }),
      'GET /jobs/j1/drive-files': () =>
        json({
          data: attached
            ? [
                {
                  id: 'l1',
                  job_id: 'j1',
                  provider: 'microsoft',
                  name: 'Floor plan.pdf',
                  mime: 'application/pdf',
                  size: 1048576,
                  web_url: 'https://x/floor',
                  added_by: 'Thandi',
                  mine: true,
                  added_at: '',
                },
              ]
            : [],
        }),
      'GET /drives/browse': (r) =>
        json({
          data:
            new URL(r.url).searchParams.get('folder') === 'f-site'
              ? [
                  {
                    id: 'f-floor',
                    name: 'Floor plan.pdf',
                    folder: false,
                    mime: 'application/pdf',
                    size: 1048576,
                    modified_at: null,
                    web_url: 'https://x/floor',
                  },
                ]
              : [
                  {
                    id: 'f-site',
                    name: 'Site plans',
                    folder: true,
                    mime: null,
                    size: null,
                    modified_at: null,
                    web_url: 'https://x/site',
                  },
                ],
        }),
      'POST /jobs/j1/drive-files': async (r) => {
        attached = await r.json();
        return json({ data: [] }, 201);
      },
    });
    renderRoutes([at('/jobs/j1', <JobDriveFiles jobId="j1" canManage={false} />)], '/jobs/j1');
    await userEvent.click(await screen.findByRole('button', { name: /Add from Drive/ }));
    const dialog = screen.getByRole('dialog', { name: 'Add from Drive' });
    await userEvent.click(await within(dialog).findByRole('button', { name: /Site plans/ }));
    await userEvent.click(await within(dialog).findByRole('checkbox', { name: /Floor plan.pdf/ }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Attach 1 file' }));
    await waitFor(() => expect(attached).toEqual({ file_ids: ['f-floor'] }));
    expect(await screen.findByRole('link', { name: /Floor plan.pdf/ })).toHaveAttribute(
      'href',
      'https://x/floor',
    );
    expect(screen.getByText('PDF')).toBeTruthy();
  });

  it('chooses the company folder for invoices and retries a failed copy', async () => {
    let chosen: unknown = null;
    let retried = false;
    mockApi({
      'GET /drives': () => json({ data: status }),
      'GET /drives/browse': () =>
        json({
          data: [
            {
              id: 'fld-inv',
              name: 'Invoices',
              folder: true,
              mime: null,
              size: null,
              modified_at: null,
              web_url: '',
            },
          ],
        }),
      'GET /drives/copies': () =>
        json({
          data: chosen
            ? {
                setting: {
                  provider: 'microsoft',
                  label: 'OneDrive',
                  folder_id: 'fld-inv',
                  folder_name: 'Invoices',
                  invoices: true,
                  month_folders: true,
                  by: 'Muzi',
                  mine: true,
                },
                copies: [
                  {
                    id: 'c1',
                    invoice_id: 'i1',
                    name: 'Invoice EKA-INV-0042',
                    status: 'failed',
                    web_url: null,
                    last_error: 'Drive didn’t answer. We’ll try again.',
                    attempts: 6,
                    at: '',
                  },
                ],
                counts: { saved: 12, failed: 1 },
              }
            : { setting: null, copies: [], counts: { saved: 0, failed: 0 } },
        }),
      'PUT /drives/copies': async (r) => {
        chosen = await r.json();
        return json({ data: {} });
      },
      'POST /drives/copies/c1/retry': () => {
        retried = true;
        return new Response(null, { status: 204 });
      },
    });
    renderRoutes(
      [at('/settings/integrations', <DriveCopiesCard companyId="c1" />)],
      '/settings/integrations',
    );
    await userEvent.click(await screen.findByRole('button', { name: 'Choose a folder' }));
    const dialog = screen.getByRole('dialog', { name: 'Where should invoices go?' });
    await userEvent.click(await within(dialog).findByRole('button', { name: /Invoices/ }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Use “Invoices”' }));
    await waitFor(() =>
      expect(chosen).toMatchObject({
        company_id: 'c1',
        folder_id: 'fld-inv',
        folder_name: 'Invoices',
      }),
    );
    expect(await screen.findByText(/12 saved, 1 need attention/)).toBeTruthy();
    await userEvent.click(screen.getByRole('button', { name: /Try again/ }));
    await waitFor(() => expect(retried).toBe(true));
  });
});
