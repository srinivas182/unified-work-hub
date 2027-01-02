import { afterEach, describe, expect, it, vi } from 'vitest';
import { useState } from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Dialog } from './Dialog';
import { ConfirmHost } from '../ConfirmHost';
import { confirmStore } from '../../lib/confirm';

// The question store is shared: don't carry an open question into the next test.
afterEach(() => confirmStore.answer(false));

function Harness({ onClose }: { onClose: () => void }) {
  const [open, setOpen] = useState(true);
  const close = () => {
    setOpen(false);
    onClose();
  };
  return (
    <>
      {open ? (
        <Dialog title="New item" onClose={close}>
          <label>
            Name
            <input />
          </label>
          <label>
            <input type="checkbox" /> Keep stock
          </label>
          <button type="button" onClick={close}>
            Cancel
          </button>
        </Dialog>
      ) : null}
      <ConfirmHost />
    </>
  );
}

function backdrop() {
  return screen.getByRole('dialog', { name: 'New item' }).parentElement as HTMLElement;
}

describe('Dialog', () => {
  it('closes on a tap outside when nothing was typed', async () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    await userEvent.click(backdrop());
    expect(onClose).toHaveBeenCalledOnce();
  });

  it('keeps what was typed when the backdrop is tapped, and asks before discarding', async () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    await userEvent.type(screen.getByLabelText('Name'), 'Copper pipe');
    await userEvent.click(backdrop());
    expect(onClose).not.toHaveBeenCalled();
    expect(await screen.findByRole('alertdialog')).toHaveTextContent('Discard what you typed?');
    await userEvent.click(screen.getByRole('button', { name: 'Keep typing' }));
    expect(screen.getByLabelText('Name')).toHaveValue('Copper pipe');
    expect(onClose).not.toHaveBeenCalled();

    await userEvent.click(backdrop());
    await userEvent.click(await screen.findByRole('button', { name: 'Discard' }));
    expect(onClose).toHaveBeenCalledOnce();
  });

  it('asks on Escape too once something was typed', async () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    await userEvent.type(screen.getByLabelText('Name'), 'x');
    await userEvent.keyboard('{Escape}');
    expect(await screen.findByRole('alertdialog')).toBeInTheDocument();
    expect(onClose).not.toHaveBeenCalled();
  });

  it('closes on Escape when only a box was ticked', async () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    await userEvent.click(screen.getByLabelText('Keep stock'));
    await userEvent.keyboard('{Escape}');
    expect(onClose).toHaveBeenCalledOnce();
  });

  it('closes straight away on Cancel, even after typing', async () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    await userEvent.type(screen.getByLabelText('Name'), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(onClose).toHaveBeenCalledOnce();
    expect(screen.queryByRole('alertdialog')).toBeNull();
  });

  it('doesn’t close when text is selected inside and the mouse is let go outside', () => {
    const onClose = vi.fn();
    render(<Harness onClose={onClose} />);
    fireEvent.mouseDown(screen.getByLabelText('Name'));
    fireEvent.click(backdrop());
    expect(onClose).not.toHaveBeenCalled();
  });

  it('moves focus into the dialog and keeps Tab inside it', async () => {
    render(<Harness onClose={() => undefined} />);
    expect(screen.getByRole('dialog')).toHaveFocus();
    screen.getByRole('button', { name: 'Cancel' }).focus();
    await userEvent.tab();
    expect(screen.getByRole('button', { name: 'Close' })).toHaveFocus();
  });
});
