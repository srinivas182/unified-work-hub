import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { plainMessage } from '../lib/fieldMessages';
import { FieldHints } from './FieldHints';

describe('FieldHints', () => {
  it('replaces the browser’s bubble with a plain message under the first field that needs fixing', async () => {
    render(
      <>
        <form>
          <label htmlFor="credit">Thank-you credit (rand)</label>
          <input id="credit" name="credit" type="number" required />
          <button type="submit">Give credit</button>
        </form>
        <FieldHints />
      </>,
    );
    await userEvent.click(screen.getByRole('button', { name: 'Give credit' }));
    await waitFor(() =>
      expect(screen.getByRole('alert').textContent).toBe('Fill in thank-you credit (rand).'),
    );
    expect(screen.getByLabelText('Thank-you credit (rand)').getAttribute('data-problem')).toBe(
      'true',
    );
    await userEvent.type(screen.getByLabelText('Thank-you credit (rand)'), '100');
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('words each kind of problem plainly', () => {
    const email = document.createElement('input');
    email.type = 'email';
    email.value = 'not an email';
    expect(plainMessage(email)).toBe('Type an email address, like name@company.co.za.');
    const n = document.createElement('input');
    n.type = 'number';
    n.min = '1';
    n.value = '0';
    expect(plainMessage(n)).toBe('Use 1 or more.');
  });
});
