import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, renderRoutes } from '../../test/render';
import { HelpCentreArticlePage, HelpCentrePage } from './HelpCentre';
import { HELP_ARTICLES, HELP_CATEGORIES } from './helpArticles';

describe('Help centre (Sprint 51)', () => {
  it('has an article in every category, each with a unique slug and plain words', () => {
    expect(new Set(HELP_ARTICLES.map((a) => a.slug)).size).toBe(HELP_ARTICLES.length);
    for (const c of HELP_CATEGORIES) expect(HELP_ARTICLES.some((a) => a.category === c)).toBe(true);
    // UX principles: never "SLA" in the UI, say "time target".
    expect(JSON.stringify(HELP_ARTICLES)).not.toMatch(/\bSLA\b/);
  });

  it('finds articles by what people type and opens them with steps', async () => {
    const user = userEvent.setup();
    renderRoutes(
      [at('/help-centre', <HelpCentrePage />), at('/help-centre/:slug', <HelpCentreArticlePage />)],
      '/help-centre',
    );
    expect(screen.getByRole('region', { name: 'Getting started' })).toBeInTheDocument();
    await user.type(
      screen.getByRole('searchbox', { name: 'Search the help centre' }),
      'import staff',
    );
    const results = screen.getByRole('region', { name: 'Search results' });
    expect(results.querySelector('a')).toHaveTextContent(
      'Bring your staff, clients and open jobs in from spreadsheets',
    );
    await user.click(screen.getByRole('link', { name: /Bring your staff, clients and open jobs/ }));
    expect(
      await screen.findByRole('heading', { level: 1, name: /Bring your staff/ }),
    ).toBeInTheDocument();
    expect(screen.getByText('Settings → Bring your data in')).toBeInTheDocument();
    expect(screen.getAllByRole('listitem').length).toBeGreaterThanOrEqual(4);
  });
});
