import { useEffect, useRef } from 'react';
import { useQuery } from '@tanstack/react-query';
import type Echo from 'laravel-echo';
import { api, unwrap } from './api';
import { getJson } from './jobs';

/**
 * Live updates (Sprint 9, Laravel Reverb over the Pusher protocol). Only ids
 * arrive over the socket; screens then reload through the normal API, so
 * every permission check still applies. When live updates are off, screens
 * fall back to refreshing on a timer.
 */

interface RealtimeConfig {
  enabled: boolean;
  key: string | null;
  host: string;
  port: number;
  scheme: 'http' | 'https';
}

let echo: Echo<'reverb'> | null = null;

/** Loads the socket code only when live updates are on (Sprint 26D: it isn't on the first screen's path). */
async function connect(config: RealtimeConfig): Promise<Echo<'reverb'>> {
  if (echo) return echo;
  const [{ default: EchoClass }, { default: Pusher }] = await Promise.all([
    import('laravel-echo'),
    import('pusher-js'),
  ]);
  if (echo) return echo;
  (globalThis as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
  echo = new EchoClass({
    broadcaster: 'reverb',
    key: config.key ?? '',
    wsHost: config.host,
    wsPort: config.port,
    wssPort: config.port,
    forceTLS: config.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    // Channel signatures come from our API, with the session cookie and CSRF protection.
    authorizer: (channel: { name: string }) => ({
      authorize: (
        socketId: string,
        callback: (error: Error | null, data: { auth: string } | null) => void,
      ) => {
        void (async () => {
          try {
            const data = unwrap(
              await api.POST(
                '/broadcasting/auth' as never,
                {
                  body: { socket_id: socketId, channel_name: channel.name } as never,
                } as never,
              ),
            );
            callback(null, data as { auth: string });
          } catch {
            callback(new Error('Not allowed on this channel'), null);
          }
        })();
      },
    }),
  });
  return echo;
}

export function useRealtime() {
  const connection = useQuery({
    queryKey: ['realtime'],
    queryFn: async () => {
      const config = await getJson<RealtimeConfig>('realtime');
      return config.enabled && config.key ? { echo: await connect(config) } : { echo: null };
    },
    staleTime: Infinity,
    retry: false,
  });
  return connection.data?.echo ?? null;
}

/** Runs `onEvent` when `event` arrives on the private channel (e.g. "inbox.<company id>"). */
export function useLiveChannel(
  channel: string | null,
  event: string,
  onEvent: (payload: Record<string, string>) => void,
) {
  const live = useRealtime();
  const handler = useRef(onEvent);
  useEffect(() => {
    handler.current = onEvent;
  });
  useEffect(() => {
    if (!live || !channel) return;
    const subscription = live.private(channel);
    subscription.listen(`.${event}`, (payload: Record<string, string>) => handler.current(payload));
    return () => live.leave(channel);
  }, [live, channel, event]);
  return live !== null;
}

/**
 * Who else is in a conversation and typing: presence channel plus
 * "typing" whispers (sent by browsers to each other, never stored).
 */
export function useTyping(
  conversationId: string | null,
  onTyping: (person: { id: string; name: string }) => void,
) {
  const live = useRealtime();
  const handler = useRef(onTyping);
  useEffect(() => {
    handler.current = onTyping;
  });
  const channelRef = useRef<ReturnType<Echo<'reverb'>['join']> | null>(null);
  useEffect(() => {
    if (!live || !conversationId) return;
    const name = `conversation.${conversationId}`;
    const channel = live.join(name);
    channel.listenForWhisper('typing', (person: { id: string; name: string }) =>
      handler.current(person),
    );
    channelRef.current = channel;
    return () => {
      channelRef.current = null;
      live.leave(name);
    };
  }, [live, conversationId]);

  const last = useRef(0);
  return (me: { id: string; name: string }) => {
    const now = Date.now();
    if (!channelRef.current || now - last.current < 2000) return;
    last.current = now;
    channelRef.current.whisper('typing', me);
  };
}
