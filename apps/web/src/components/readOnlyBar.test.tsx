import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { ReadOnlyBar } from './ReadOnlyBar';

afterEach(() => vi.unstubAllGlobals());

describe('ReadOnlyBar', () => {
  it('explains a quarantined workspace in plain words', async () => {
    mockApi({ 'GET /workspace': () => json({ data: { name: 'Gatsheni', read_only: true } }) });
    renderRoutes([at('/', <ReadOnlyBar />)], '/');
    expect(await screen.findByRole('status')).toHaveTextContent('Read-only for now.');
  });

  it('stays hidden normally', async () => {
    mockApi({ 'GET /workspace': () => json({ data: { name: 'Gatsheni', read_only: false } }) });
    const view = renderRoutes([at('/', <ReadOnlyBar />)], '/');
    await new Promise((r) => setTimeout(r, 20));
    expect(view.container).toBeEmptyDOMElement();
  });
});
