import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClientProvider, useQuery } from '@tanstack/react-query';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { LoadError, QueryState } from './PageState';
import { RouteRoot, ShellArea } from './PageErrorBoundary';
import { createQueryClient, shouldRetry } from '../lib/queryClient';

const problem = (status: number, detail = 'Server said something technical') => ({
  type: 'about:blank',
  title: 'Error',
  status,
  detail,
});

describe('LoadError', () => {
  it('says what happened in plain words, never the raw reason, and Try again retries', async () => {
    const retry = vi.fn();
    render(<LoadError error={problem(500, 'SQLSTATE[42P01] boom')} onRetry={retry} />);
    expect(screen.getByRole('alert')).toHaveTextContent('Something went wrong on our side');
    expect(screen.queryByText(/SQLSTATE/)).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(retry).toHaveBeenCalledOnce();
  });

  it('tells someone offline to check their connection', () => {
    render(<LoadError error={new TypeError('Failed to fetch')} onRetry={() => undefined} />);
    expect(screen.getByRole('alert')).toHaveTextContent('Check your internet connection');
  });

  it('uses the page’s own words when the thing isn’t there, without a pointless Try again', () => {
    render(
      <LoadError
        error={problem(404)}
        onRetry={() => undefined}
        notFound="That job isn’t there, or you can’t see it."
      />,
    );
    expect(screen.getByText('That job isn’t there, or you can’t see it.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Try again' })).toBeNull();
  });

  it('passes on the plain "switched off" reason for a 403', () => {
    render(
      <LoadError
        error={problem(403, 'An owner can switch Sales on in Settings → Modules.')}
        compact
      />,
    );
    expect(screen.getByRole('alert')).toHaveTextContent('An owner can switch Sales on');
  });
});

describe('QueryState', () => {
  const base = { error: null, refetch: () => undefined };
  it('shows a placeholder, then the empty state, then the content', () => {
    const { rerender } = render(
      <QueryState query={{ ...base, data: undefined as string[] | undefined }}>
        {(d) => <p>{d.join()}</p>}
      </QueryState>,
    );
    expect(screen.getByRole('status')).toHaveTextContent('Loading…');
    rerender(
      <QueryState
        query={{ ...base, data: [] as string[] }}
        isEmpty={(d) => d.length === 0}
        empty={<p>No jobs yet</p>}
      >
        {(d) => <p>{d.join()}</p>}
      </QueryState>,
    );
    expect(screen.getByText('No jobs yet')).toBeInTheDocument();
    rerender(
      <QueryState query={{ ...base, data: ['a', 'b'] }} isEmpty={(d) => d.length === 0} empty="x">
        {(d) => <p>{d.join()}</p>}
      </QueryState>,
    );
    expect(screen.getByText('a,b')).toBeInTheDocument();
  });
});

describe('failed first loads', () => {
  function Page({ path }: { path: string }) {
    const q = useQuery({
      queryKey: [path],
      queryFn: async () => {
        const r = await fetch(path);
        if (!r.ok) throw problem(r.status);
        return (await r.json()) as { name: string };
      },
    });
    return <p>{q.data ? `Hello ${q.data.name}` : 'Loading…'}</p>;
  }

  function renderWith(element: React.ReactElement) {
    const router = createMemoryRouter([
      { element: <RouteRoot />, children: [{ path: '/', element }] },
    ]);
    return render(
      <QueryClientProvider client={createQueryClient({ retry: false })}>
        <RouterProvider router={router} />
      </QueryClientProvider>,
    );
  }

  it('show the page message instead of "Loading…" forever, and Try again asks again', async () => {
    let calls = 0;
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        calls += 1;
        return calls === 1
          ? new Response('{}', { status: 503 })
          : new Response(JSON.stringify({ name: 'Thandi' }), { status: 200 });
      }),
    );
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    renderWith(<Page path="/a" />);
    expect(await screen.findByText('This page didn’t load')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('Hello Thandi')).toBeInTheDocument();
    expect(calls).toBe(2);
  });

  it('never blank the app from the menu or bars around a page', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response('{}', { status: 500 })),
    );
    renderWith(
      <ShellArea>
        <Page path="/b" />
      </ShellArea>,
    );
    await waitFor(() => expect(fetch).toHaveBeenCalled());
    await new Promise((r) => setTimeout(r, 20));
    expect(screen.queryByText('This page didn’t load')).toBeNull();
    expect(screen.getByText('Loading…')).toBeInTheDocument();
  });

  it('leave "not signed in" and "not allowed" to the page', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response('{}', { status: 403 })),
    );
    renderWith(<Page path="/c" />);
    await waitFor(() => expect(fetch).toHaveBeenCalled());
    await new Promise((r) => setTimeout(r, 20));
    expect(screen.queryByText('This page didn’t load')).toBeNull();
  });
});

describe('retries', () => {
  it('retry a stumbling server or network twice, never a "not found"', () => {
    expect(shouldRetry(0, problem(503) as unknown as Error)).toBe(true);
    expect(shouldRetry(2, problem(503) as unknown as Error)).toBe(false);
    expect(shouldRetry(0, new TypeError('Failed to fetch'))).toBe(true);
    expect(shouldRetry(0, problem(404) as unknown as Error)).toBe(false);
    expect(shouldRetry(0, problem(429) as unknown as Error)).toBe(true);
  });
});
