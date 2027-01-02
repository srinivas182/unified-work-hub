import { afterEach, describe, expect, it, vi } from 'vitest';
import { useRef } from 'react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { clearAllDrafts, readDraft, useDraftState, useFormDraft, writeDraft } from './formDraft';

afterEach(() => {
  sessionStorage.clear();
  vi.restoreAllMocks();
});

function JobForm({ company, onSent }: { company: string; onSent?: () => void }) {
  const ref = useRef<HTMLFormElement>(null);
  const draft = useFormDraft(ref, 'new-job', company);
  return (
    <form
      ref={ref}
      onSubmit={(e) => {
        e.preventDefault();
        draft.clear();
        onSent?.();
      }}
    >
      {draft.restored ? <p>We kept what you typed last time.</p> : null}
      <label>
        Title
        <input name="title" />
      </label>
      <button type="submit">Create</button>
    </form>
  );
}

describe('form drafts', () => {
  it('put back what was typed after a reload or an accidental close', async () => {
    const first = render(<JobForm company="c1" />);
    await userEvent.type(screen.getByLabelText('Title'), 'Fix the geyser');
    first.unmount(); // closed within a moment of typing: still kept
    render(<JobForm company="c1" />);
    expect(screen.getByLabelText('Title')).toHaveValue('Fix the geyser');
    expect(screen.getByText('We kept what you typed last time.')).toBeInTheDocument();
  });

  it('keep each company’s drafts apart', async () => {
    const first = render(<JobForm company="c1" />);
    await userEvent.type(screen.getByLabelText('Title'), 'Only for c1');
    first.unmount();
    render(<JobForm company="c2" />);
    expect(screen.getByLabelText('Title')).toHaveValue('');
  });

  it('forget the draft once the form is sent', async () => {
    const first = render(<JobForm company="c1" />);
    await userEvent.type(screen.getByLabelText('Title'), 'Sent');
    await userEvent.click(screen.getByRole('button', { name: 'Create' }));
    first.unmount();
    expect(readDraft('new-job', 'c1')).toBeNull();
  });

  it('carry on without drafts when storage is full or switched off', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new DOMException('full', 'QuotaExceededError');
    });
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new DOMException('denied', 'SecurityError');
    });
    expect(() => writeDraft('leave-request', 'c1', { from: '2027-02-01' })).not.toThrow();
    expect(readDraft('leave-request', 'c1')).toBeNull();
  });

  it('are all cleared on sign-out', () => {
    writeDraft('new-job', 'c1', { title: 'a' });
    writeDraft('leave-request', 'c2', { from: '2027-02-01' });
    sessionStorage.setItem('other', 'stays');
    clearAllDrafts();
    expect(readDraft('new-job', 'c1')).toBeNull();
    expect(readDraft('leave-request', 'c2')).toBeNull();
    expect(sessionStorage.getItem('other')).toBe('stays');
  });

  it('useDraftState keeps a controlled field', async () => {
    function Leave() {
      const [from, setFrom] = useDraftState('leave-request', 'c1', 'from', '');
      return (
        <label>
          First day
          <input value={from} onChange={(e) => setFrom(e.target.value)} />
        </label>
      );
    }
    const first = render(<Leave />);
    await userEvent.type(screen.getByLabelText('First day'), '2027-02-01');
    first.unmount();
    render(<Leave />);
    expect(screen.getByLabelText('First day')).toHaveValue('2027-02-01');
  });
});
