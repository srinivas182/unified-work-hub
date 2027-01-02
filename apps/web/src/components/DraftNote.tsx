import type { RefObject } from 'react';

/** "We kept what you typed" above a form that was filled from its draft, with a way to start again. */
export function DraftNote({
  restored,
  onClear,
  form,
}: {
  restored: boolean;
  onClear: () => void;
  /** A plain form to empty on "Start again". Forms with their own state reset themselves in onClear. */
  form?: RefObject<HTMLFormElement | null>;
}) {
  if (!restored) return null;
  return (
    <p role="status" className="flex flex-wrap items-center gap-2 text-sm text-text-muted">
      We kept what you typed last time.
      <button
        type="button"
        onClick={() => {
          form?.current?.reset();
          onClear();
        }}
        className="font-semibold text-brand underline"
      >
        Start again
      </button>
    </p>
  );
}
