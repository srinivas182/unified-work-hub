import { Navigate, Outlet, useLocation } from 'react-router';
import { asProblem, problemCode } from '@uwh/api-client';
import { useMe } from '../lib/api';

/**
 * Pages behind sign-in. Not signed in: go to sign-in. Workspace requires
 * two-step sign-in that isn't set up: go to set-up.
 */
export function RequireAuth() {
  const me = useMe();
  const location = useLocation();

  if (me.isPending) {
    return (
      <p role="status" className="p-10 text-center text-sm text-text-muted">
        Loading…
      </p>
    );
  }

  if (me.isError) {
    const problem = asProblem(me.error);
    if (problemCode(problem) === 'two-factor-setup-required')
      return <Navigate to="/two-factor/setup" replace />;
    return <Navigate to="/sign-in" replace state={{ from: location.pathname }} />;
  }

  return <Outlet />;
}
