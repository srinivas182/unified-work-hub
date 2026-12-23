import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { lazyPage } from './lazyPage';

describe('pages that load on demand', () => {
  it('shows a quiet placeholder, then the page', async () => {
    const Page = lazyPage(async () => ({ Hello: () => <h1>Leave</h1> }), 'Hello');
    render(<Page />);
    expect(screen.getByRole('status', { name: 'Loading' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Leave' })).toBeInTheDocument();
  });
});
