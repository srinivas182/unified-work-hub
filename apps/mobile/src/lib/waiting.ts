import { useEffect, useState } from 'react';
import { AppState } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { waitingForMe } from '@/lib/approvals';

/** How many approvals wait for me; refreshed when the app comes back to the front. */
export function useWaiting(): number {
  const [count, setCount] = useState(0);
  useEffect(() => {
    let alive = true;
    async function load() {
      const host = await session.workspaceHost();
      if (!host || !(await session.accessToken())) return;
      const list = await waitingForMe(clientFor(host));
      if (alive) setCount(list.length);
    }
    void load();
    const sub = AppState.addEventListener('change', (s) => {
      if (s === 'active') void load();
    });
    return () => {
      alive = false;
      sub.remove();
    };
  }, []);
  return count;
}
