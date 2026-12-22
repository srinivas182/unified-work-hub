import { Eye, X } from 'lucide-react';
import { useNavigate } from 'react-router';
import { stopViewAs, useViewAs } from '../lib/viewAs';

/** Shown on every page while seeing the app as someone else. */
export function ViewAsBanner() {
  const viewAs = useViewAs();
  const navigate = useNavigate();
  if (!viewAs) return null;
  return (
    <div
      role="status"
      className="sticky top-0 z-30 mb-6 flex flex-wrap items-center gap-3 rounded-lg bg-violet-700 p-3 text-sm text-white shadow"
    >
      <Eye aria-hidden className="h-5 w-5 shrink-0" />
      <span className="flex-1">
        <span className="font-semibold">
          Seeing the app as {viewAs.kind === 'role' ? `the role “${viewAs.name}”` : viewAs.name}.
        </span>{' '}
        Menus and buttons are theirs. Lists still show what you can see, and changes are off.
      </span>
      <button
        type="button"
        onClick={() => {
          stopViewAs();
          navigate(viewAs.kind === 'role' ? '/settings/roles' : '/settings/people');
        }}
        className="flex min-h-9 items-center gap-1 rounded-md bg-white px-3 font-semibold text-violet-800"
      >
        <X aria-hidden className="h-4 w-4" /> Stop
      </button>
    </div>
  );
}
