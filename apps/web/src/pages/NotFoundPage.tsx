import { MapPinOff } from 'lucide-react';
import { Link } from 'react-router';
import { EmptyState } from '../components/ui';

/** Shown inside the app for an address that doesn't exist, instead of a technical error page. */
export function NotFoundPage() {
  return (
    <div className="mx-auto max-w-xl py-10">
      <EmptyState
        icon={MapPinOff}
        title="We can’t find that page"
        message="The link may be old or mistyped. Use the menu, or go back to your home page."
        action={
          <Link
            to="/"
            className="inline-flex min-h-11 items-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast"
          >
            Go to home
          </Link>
        }
      />
    </div>
  );
}
