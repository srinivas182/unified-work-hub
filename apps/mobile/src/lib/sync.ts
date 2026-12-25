import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { flush, waitingCount } from '@/lib/offline';

/**
 * Sends what's waiting on the phone (Sprint 42C): when the app comes back to the front, every
 * 30 seconds while something waits, and on "Send now". Refusals are shown, never retried forever.
 */
export function useOutboxSync(): {
  waiting: number;
  sending: boolean;
  message: string | null;
  sendNow: () => Promise<void>;
} {
  const [waiting, setWaiting] = useState(0);
  const [sending, setSending] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const busy = useRef(false);

  const sendNow = useCallback(async () => {
    if (busy.current) return;
    const host = await session.workspaceHost();
    if (!host || !(await session.accessToken())) return;
    if ((await waitingCount()) === 0) return setWaiting(0);
    busy.current = true;
    setSending(true);
    try {
      const r = await flush(clientFor(host));
      setWaiting(r.left);
      const parts = [
        r.sent > 0
          ? `${r.sent} change${r.sent === 1 ? '' : 's'} made with no signal ${r.sent === 1 ? 'was' : 'were'} sent.`
          : '',
        ...r.refused,
      ].filter(Boolean);
      if (parts.length > 0) setMessage(parts.join(' '));
    } finally {
      busy.current = false;
      setSending(false);
    }
  }, []);

  useEffect(() => {
    let alive = true;
    const check = async () => {
      const n = await waitingCount();
      if (!alive) return;
      setWaiting(n);
      if (n > 0) await sendNow();
    };
    void check();
    const timer = setInterval(() => void check(), 30_000);
    const sub = AppState.addEventListener('change', (s) => {
      if (s === 'active') void check();
    });
    return () => {
      alive = false;
      clearInterval(timer);
      sub.remove();
    };
  }, [sendNow]);

  return { waiting, sending, message, sendNow };
}
