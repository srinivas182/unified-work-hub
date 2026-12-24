import { useState } from 'react';
import { Button } from '../../components/ui';

const reasons = ['Transfer between our own accounts', 'Already in the books', 'Not business money'];

/** Leave a line out of matching, with a reason in one tap. */
export function LeaveOut({
  onSave,
  onCancel,
}: {
  onSave: (note: string | null) => void;
  onCancel: () => void;
}) {
  const [note, setNote] = useState('');
  return (
    <div className="flex flex-wrap items-center gap-2 text-sm">
      <span className="font-semibold">Why leave it out?</span>
      {reasons.map((r) => (
        <button
          key={r}
          type="button"
          onClick={() => onSave(r)}
          className="min-h-9 rounded-full border border-border bg-surface px-3 hover:border-brand"
        >
          {r}
        </button>
      ))}
      <input
        value={note}
        onChange={(e) => setNote(e.target.value)}
        maxLength={200}
        placeholder="Or say why"
        aria-label="Reason"
        className="min-h-9 w-44 rounded-md border border-border bg-surface px-2"
      />
      <Button variant="secondary" className="min-h-9" onClick={() => onSave(note.trim() || null)}>
        Leave out
      </Button>
      <Button variant="ghost" className="min-h-9" onClick={onCancel}>
        Cancel
      </Button>
    </div>
  );
}
