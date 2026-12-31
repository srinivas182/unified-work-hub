import { act, fireEvent, render, screen, waitFor, within as inside } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { confirmAction, confirmOptions } from '../lib/confirm';
import { clocksAfterMove, type DeskClock } from '../lib/desk';
import { stopwatch } from '../lib/time';
import { emailListProblem, isPhone, phoneListProblem } from '../lib/validate';
import { ConfirmHost } from './ConfirmHost';
import { NativeControls } from './NativeControls';

afterEach(() => vi.unstubAllGlobals());

describe('app-styled dropdowns (Part 2, points 4 and 9)', () => {
  function Picker() {
    const [v, setV] = useState('normal');
    return (
      <>
        <label htmlFor="p">Priority</label>
        <select id="p" name="priority" value={v} onChange={(e) => setV(e.target.value)}>
          <option value="low">Low</option>
          <option value="normal">Normal</option>
          <option value="high">High</option>
          <option value="urgent" disabled>
            Urgent
          </option>
        </select>
        <output>{v}</output>
        <NativeControls />
      </>
    );
  }

  it('opens the app’s own list instead of the browser’s, and choosing updates the field', async () => {
    render(<Picker />);
    const select = screen.getByLabelText('Priority');
    fireEvent.mouseDown(select);
    const list = await screen.findByRole('listbox', { name: 'Priority' });
    expect(list).toBeTruthy();
    const pick = inside(list);
    expect(pick.getByRole('option', { name: 'Normal' }).getAttribute('aria-selected')).toBe('true');
    expect(pick.getByRole('option', { name: 'Urgent' }).getAttribute('aria-disabled')).toBe('true');
    await userEvent.click(pick.getByRole('option', { name: 'High' }));
    expect(screen.getByRole('status').textContent).toBe('high');
    expect((select as HTMLSelectElement).value).toBe('high');
    expect(screen.queryByRole('listbox')).toBeNull();
  });

  it('works from the keyboard and skips choices that can’t be picked', async () => {
    render(<Picker />);
    const select = screen.getByLabelText('Priority');
    select.focus();
    fireEvent.keyDown(select, { key: 'Enter' });
    const list = await screen.findByRole('listbox');
    fireEvent.keyDown(list, { key: 'ArrowDown' });
    fireEvent.keyDown(list, { key: 'ArrowDown' }); // Urgent is disabled: stays on High
    fireEvent.keyDown(list, { key: 'Enter' });
    expect(screen.getByRole('status').textContent).toBe('high');
  });

  it('lets long lists be filtered by typing', async () => {
    const names = [
      'Ekasi',
      'Julocode',
      'Gatsheni',
      'Acme',
      'Bravo',
      'Charlie',
      'Delta',
      'Echo',
      'Foxtrot',
    ];
    render(
      <>
        <label htmlFor="c">Company</label>
        <select id="c" defaultValue="">
          <option value="">Choose</option>
          {names.map((n) => (
            <option key={n}>{n}</option>
          ))}
        </select>
        <NativeControls />
      </>,
    );
    fireEvent.mouseDown(screen.getByLabelText('Company'));
    await userEvent.type(await screen.findByLabelText('Find in the list'), 'julo');
    const list = screen.getByRole('listbox');
    expect(
      inside(list)
        .getAllByRole('option')
        .map((o) => o.textContent),
    ).toEqual(['Julocode']);
  });

  it('leaves the phone’s own picker alone on touch screens', () => {
    vi.stubGlobal('matchMedia', (q: string) => ({ matches: q !== '(pointer: fine)' }));
    render(<Picker />);
    fireEvent.mouseDown(screen.getByLabelText('Priority'));
    expect(screen.queryByRole('listbox')).toBeNull();
  });
});

describe('app-styled date and time picker (Part 2, point 1)', () => {
  it('picks a day and a time into a date-and-time field', async () => {
    const changes: string[] = [];
    render(
      <>
        <label htmlFor="due">Due</label>
        <input
          id="due"
          type="datetime-local"
          defaultValue="2026-12-30T08:00"
          onChange={(e) => changes.push(e.target.value)}
        />
        <NativeControls />
      </>,
    );
    fireEvent.mouseDown(screen.getByLabelText('Due'));
    await screen.findByRole('dialog', { name: 'Choose a date' });
    await userEvent.click(screen.getByRole('gridcell', { name: /Thursday, 31 December 2026/ }));
    expect(changes.at(-1)).toBe('2026-12-31T08:00');
    await userEvent.click(within('Hour', '14'));
    await userEvent.click(within('Minute', '30'));
    expect(changes.at(-1)).toBe('2026-12-31T14:30');
    await userEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('closes after picking a date, and won’t pick days outside the allowed range', async () => {
    render(
      <>
        <label htmlFor="d">Start</label>
        <input id="d" type="date" defaultValue="2027-03-10" min="2027-03-05" />
        <NativeControls />
      </>,
    );
    fireEvent.mouseDown(screen.getByLabelText('Start'));
    await screen.findByRole('dialog');
    expect(
      (screen.getByRole('gridcell', { name: /Thursday, 4 March 2027/ }) as HTMLButtonElement)
        .disabled,
    ).toBe(true);
    await userEvent.click(screen.getByRole('gridcell', { name: /Friday, 12 March 2027/ }));
    expect((screen.getByLabelText('Start') as HTMLInputElement).value).toBe('2027-03-12');
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  function within(list: string, name: string) {
    const box = screen.getByRole('listbox', { name: list });
    const found = Array.from(box.querySelectorAll('[role="option"]')).find(
      (o) => o.textContent === name,
    );
    if (!found) throw new Error(`${name} not in ${list}`);
    return found as HTMLElement;
  }
});

describe('the app’s “are you sure?” box (Part 2, point 10)', () => {
  it('words the buttons from the question', () => {
    expect(confirmOptions('Remove quote Q-0002? This can’t be undone.')).toEqual({
      title: 'Remove quote Q-0002?',
      body: 'This can’t be undone.',
      confirmLabel: 'Remove',
      cancelLabel: 'Keep it',
      danger: true,
    });
    expect(confirmOptions('Cancel this leave?').confirmLabel).toBe('Yes, cancel it');
    expect(confirmOptions('Share it with everyone in the company?')).toMatchObject({
      confirmLabel: 'Yes',
      cancelLabel: 'No',
      danger: false,
    });
  });

  it('asks in the app’s dialog and answers with the button pressed', async () => {
    const native = vi.fn(() => true);
    vi.stubGlobal('confirm', native);
    render(<ConfirmHost />);
    let answer: Promise<boolean> = Promise.resolve(false);
    act(() => {
      answer = confirmAction('Remove quote Q-0002? This can’t be undone.');
    });
    const dialog = await screen.findByRole('alertdialog', { name: 'Remove quote Q-0002?' });
    expect(dialog.textContent).toContain('This can’t be undone.');
    expect(document.activeElement?.textContent).toBe('Keep it'); // the safe button has focus
    await userEvent.click(screen.getByRole('button', { name: 'Remove' }));
    await expect(answer).resolves.toBe(true);
    expect(native).not.toHaveBeenCalled();

    act(() => {
      answer = confirmAction('Remove this entry?');
    });
    await screen.findByRole('alertdialog');
    await userEvent.keyboard('{Escape}');
    await expect(answer).resolves.toBe(false);
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
  });

  it('falls back to the browser’s box when the app’s isn’t mounted', async () => {
    vi.stubGlobal(
      'confirm',
      vi.fn(() => false),
    );
    await expect(confirmAction('Remove this entry?')).resolves.toBe(false);
  });
});

describe('checks before sending (Part 2, point 6)', () => {
  it('knows cell numbers and email addresses', () => {
    expect(isPhone('082 123 4567')).toBe(true);
    expect(isPhone('+27 82 123 4567')).toBe(true);
    expect(isPhone('08456712')).toBe(false); // the number from the observation: 8 digits
    expect(phoneListProblem('082 123 4567, 08456712')).toBe(
      '“08456712” isn’t a cell number. Use one like 082 123 4567.',
    );
    expect(emailListProblem('maza.williams@test')).toBe(
      '“maza.williams@test” isn’t an email address. Use one like name@company.co.za.',
    );
    expect(emailListProblem('a@b.co.za; c@d.com')).toBeUndefined();
  });
});

describe('time on the board and the timer (Part 2, points 3 and 8)', () => {
  const fix: DeskClock = {
    kind: 'resolve',
    target_minutes: 480,
    used_minutes: 30,
    due_at: '2099-01-01T10:00:00Z',
    paused: false,
    stage: 'on_track',
    stopped_at: null,
  };
  it('changes the fix badge as soon as a card moves', () => {
    expect(clocksAfterMove([fix], { category: 'active', paused: true })[0]?.paused).toBe(true);
    const fixed = clocksAfterMove([fix], { category: 'done', paused: false })[0];
    expect(fixed?.stopped_at).not.toBeNull();
    expect(fixed?.stage).toBe('met');
    const reopened = clocksAfterMove([fixed!], { category: 'active', paused: false })[0];
    expect(reopened?.stopped_at).toBeNull();
  });
  it('counts seconds, so a running timer is visibly running', () => {
    expect(stopwatch(0)).toBe('0:00');
    expect(stopwatch(42)).toBe('0:42');
    expect(stopwatch(725)).toBe('12:05');
    expect(stopwatch(3725)).toBe('1:02:05');
  });
});

describe('a field outlined without words of its own (retest of part 1, point 10)', () => {
  it('says the message near the button instead of only outlining the field', async () => {
    const { useSubmit } = await import('../lib/forms');
    function Form() {
      const form = useSubmit();
      return (
        <form
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            form.check({ notes: 'Write what was discussed, or add an action, before saving.' });
          }}
        >
          <label>
            Notes
            <textarea name="notes" aria-invalid={form.fieldErrors.notes ? true : undefined} />
          </label>
          <button type="submit">Save check-in</button>
          {form.message ? <p role="alert">{form.message}</p> : null}
        </form>
      );
    }
    render(<Form />);
    await userEvent.click(screen.getByRole('button', { name: 'Save check-in' }));
    expect(
      await screen.findByText('Write what was discussed, or add an action, before saving.'),
    ).toBeTruthy();
    expect(screen.getByLabelText('Notes').getAttribute('data-problem')).toBe('true');
  });
});

describe('observations of 31 December 2026', () => {
  it('every password field can show and hide what was typed (point 5)', async () => {
    const { Field } = await import('./ui');
    render(<Field label="Password" name="password" type="password" defaultValue="Secret-123" />);
    const input = screen.getByLabelText('Password', { selector: 'input' }) as HTMLInputElement;
    expect(input.type).toBe('password');
    const show = screen.getByRole('button', { name: 'Show password' });
    await userEvent.click(show);
    expect(input.type).toBe('text');
    expect(screen.getByRole('button', { name: 'Hide password' }).getAttribute('aria-pressed')).toBe(
      'true',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Hide password' }));
    expect(input.type).toBe('password');
  });

  it('other fields stay plain inputs, with no button', async () => {
    const { Field } = await import('./ui');
    render(<Field label="Email" name="email" type="email" />);
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('a dragged card is pictured from a clean copy, not the clipped card in its column (point 2)', async () => {
    const { dragCleanCopy } = await import('../lib/dragImage');
    render(
      <div data-theme="dark">
        <article data-testid="card" className="opacity-40">
          Install 12 access points
        </article>
      </div>,
    );
    const card = screen.getByTestId('card');
    const setDragImage = vi.fn();
    dragCleanCopy({
      currentTarget: card,
      clientX: 10,
      clientY: 10,
      dataTransfer: { setDragImage },
    } as unknown as React.DragEvent<HTMLElement>);
    const [ghost] = setDragImage.mock.calls[0] as [HTMLElement];
    expect(ghost).not.toBe(card);
    expect(ghost.textContent).toBe('Install 12 access points');
    expect(ghost.style.opacity).toBe('1');
    expect(ghost.parentElement?.getAttribute('data-theme')).toBe('dark');
  });

  it('the page behind the app takes the theme’s colours, so nothing shows white (point 1)', async () => {
    const { ThemeProvider } = await import('../theme/ThemeProvider');
    const { unmount } = render(
      <ThemeProvider mode="dark">
        <p>Inbox</p>
      </ThemeProvider>,
    );
    const root = document.documentElement;
    expect(root.style.getPropertyValue('--uwh-color-background')).not.toBe('');
    expect(root.style.colorScheme).toBe('dark');
    unmount();
    expect(root.style.getPropertyValue('--uwh-color-background')).toBe('');
  });
});

describe('a page that fails to draw (31 Dec 2026, point 4)', () => {
  it('shows a message with Reload and the reason, instead of a blank page', async () => {
    const { PageErrorBoundary } = await import('./PageErrorBoundary');
    const { MemoryRouter } = await import('react-router');
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
    function Broken(): never {
      throw new Error('modules is null');
    }
    render(
      <MemoryRouter initialEntries={['/packages']}>
        <nav>Menu</nav>
        <PageErrorBoundary>
          <Broken />
        </PageErrorBoundary>
      </MemoryRouter>,
    );
    expect(screen.getByRole('heading', { name: 'This page didn’t load properly' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Reload the page' })).toBeTruthy();
    expect(screen.getByText(/Error: modules is null/)).toBeTruthy();
    expect(screen.getByText('Menu')).toBeTruthy();
    spy.mockRestore();
  });
});
