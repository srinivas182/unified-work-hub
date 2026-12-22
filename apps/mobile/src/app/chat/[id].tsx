import { useEffect, useState } from 'react';
import { Stack, useLocalSearchParams } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import {
  markRead,
  messages as loadMessages,
  QUICK_REACTIONS,
  react,
  rooms as loadRooms,
  seenByAll,
  send,
  type Message,
  type Room,
} from '@/lib/chat';

const plain = (body: string | null) =>
  (body ?? '').replace(/@\[([^\]]+)\]\([0-9a-f-]{36}\)/gi, '@$1');

/**
 * One chat on the phone, WhatsApp style (Sprint 20E): bubbles, seen ticks,
 * replies and reactions. Hold a message to react or reply. Refreshes every
 * 10 seconds while open.
 */
export default function ChatScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme();
  const [items, setItems] = useState<Message[]>([]);
  const [reads, setReads] = useState<{ user_id: string; last_read_at: string }[]>([]);
  const [room, setRoom] = useState<Room>();
  const [text, setText] = useState('');
  const [replyTo, setReplyTo] = useState<Message>();
  const [picking, setPicking] = useState<string>();
  const [message, setMessage] = useState<string>();
  const [reload, setReload] = useState(0);

  useEffect(() => {
    let alive = true;
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !id) return;
      const api = clientFor(host);
      const [list, all] = await Promise.all([loadMessages(api, id), loadRooms(api)]);
      if (!alive) return;
      setItems(list.items);
      setReads(list.reads);
      setRoom(all.find((r) => r.id === id));
      await markRead(api, id);
    })();
    const timer = setInterval(() => setReload((n) => n + 1), 10_000);
    return () => {
      alive = false;
      clearInterval(timer);
    };
  }, [id, reload]);

  const names = Object.fromEntries((room?.members ?? []).map((m) => [m.id, m.name ?? 'Someone']));
  const others = Math.max(1, (room?.members.length ?? 2) - 1);

  async function onSend() {
    const host = await session.workspaceHost();
    if (!host || !id || text.trim() === '') return;
    if (await send(clientFor(host), id, text.trim(), replyTo?.id)) {
      setText('');
      setReplyTo(undefined);
      setMessage(undefined);
      setReload((n) => n + 1);
    } else {
      setMessage('Your message wasn’t sent. Try again.');
    }
  }

  async function onReact(m: Message, emoji: string) {
    setPicking(undefined);
    const host = await session.workspaceHost();
    if (host && (await react(clientFor(host), m.id, emoji))) setReload((n) => n + 1);
  }

  return (
    <View style={{ flex: 1, backgroundColor: '#EFEAE2' }}>
      <Stack.Screen options={{ title: room?.name ?? 'Chat' }} />
      <ScrollView contentContainerStyle={css.list}>
        {items.map((m) => (
          <View key={m.id} style={{ alignItems: m.mine ? 'flex-end' : 'flex-start' }}>
            <Pressable
              accessibilityRole="button"
              accessibilityHint="Hold to react or reply"
              onLongPress={() => !m.deleted && setPicking(picking === m.id ? undefined : m.id)}
              style={[css.bubble, { backgroundColor: m.mine ? '#D9FDD3' : '#FFFFFF' }]}
            >
              {!m.mine && room?.kind === 'group' ? (
                <Text style={{ color: theme.colors.brand, fontWeight: '700', fontSize: 12 }}>
                  {names[m.author_id]}
                </Text>
              ) : null}
              {m.reply_to ? (
                <View style={[css.quote, { borderLeftColor: theme.colors.brand }]}>
                  <Text style={{ color: theme.colors.brand, fontWeight: '700', fontSize: 12 }}>
                    {names[m.reply_to.author_id] ?? 'Message'}
                  </Text>
                  <Text numberOfLines={2} style={{ color: '#475569', fontSize: 12 }}>
                    {m.reply_to.body ? plain(m.reply_to.body) : 'Message removed'}
                  </Text>
                </View>
              ) : null}
              <Text style={{ color: '#0F172A', fontStyle: m.deleted ? 'italic' : 'normal' }}>
                {m.deleted ? 'Message removed' : plain(m.body)}
              </Text>
              <View style={css.meta}>
                <Text style={{ color: '#64748B', fontSize: 10 }}>
                  {m.created_at
                    ? new Date(m.created_at).toLocaleTimeString('en-ZA', {
                        hour: '2-digit',
                        minute: '2-digit',
                      })
                    : ''}
                </Text>
                {m.mine && !m.deleted ? (
                  <Ionicons
                    accessibilityLabel={seenByAll(m, reads, others) ? 'Seen' : 'Sent'}
                    name={seenByAll(m, reads, others) ? 'checkmark-done' : 'checkmark'}
                    size={14}
                    color={seenByAll(m, reads, others) ? '#0EA5E9' : '#64748B'}
                  />
                ) : null}
              </View>
            </Pressable>
            {m.reactions && m.reactions.length > 0 ? (
              <View style={css.reactions}>
                {m.reactions.map((r) => (
                  <Pressable
                    key={r.emoji}
                    accessibilityRole="button"
                    accessibilityLabel={`${r.emoji} ${r.count}`}
                    onPress={() => void onReact(m, r.emoji)}
                    style={[css.reaction, r.mine ? { borderColor: theme.colors.brand } : null]}
                  >
                    <Text>
                      {r.emoji}
                      {r.count > 1 ? ` ${r.count}` : ''}
                    </Text>
                  </Pressable>
                ))}
              </View>
            ) : null}
            {picking === m.id ? (
              <View style={css.picker}>
                {QUICK_REACTIONS.map((e) => (
                  <Pressable
                    key={e}
                    accessibilityRole="button"
                    accessibilityLabel={`React ${e}`}
                    onPress={() => void onReact(m, e)}
                  >
                    <Text style={{ fontSize: 22 }}>{e}</Text>
                  </Pressable>
                ))}
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel="Reply"
                  onPress={() => {
                    setReplyTo(m);
                    setPicking(undefined);
                  }}
                >
                  <Ionicons name="arrow-undo" size={22} color="#475569" />
                </Pressable>
              </View>
            ) : null}
          </View>
        ))}
      </ScrollView>
      {message ? (
        <Text
          accessibilityRole="alert"
          style={{ color: theme.colors.danger, paddingHorizontal: 16 }}
        >
          {message}
        </Text>
      ) : null}
      {replyTo ? (
        <View style={[css.replyBar, { borderLeftColor: theme.colors.brand }]}>
          <View style={{ flex: 1 }}>
            <Text style={{ color: theme.colors.brand, fontWeight: '700', fontSize: 12 }}>
              Replying to {replyTo.mine ? 'yourself' : names[replyTo.author_id]}
            </Text>
            <Text numberOfLines={1} style={{ color: '#475569', fontSize: 12 }}>
              {plain(replyTo.body)}
            </Text>
          </View>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Cancel reply"
            onPress={() => setReplyTo(undefined)}
          >
            <Ionicons name="close" size={20} color="#475569" />
          </Pressable>
        </View>
      ) : null}
      <View style={[css.composer, { backgroundColor: theme.colors.surface }]}>
        <TextInput
          accessibilityLabel="Message"
          placeholder="Write a message"
          value={text}
          onChangeText={setText}
          multiline
          style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Send"
          onPress={() => void onSend()}
          style={[css.send, { backgroundColor: theme.colors.brand }]}
        >
          <Ionicons name="send" size={18} color={theme.colors.brandContrast} />
        </Pressable>
      </View>
    </View>
  );
}

const css = StyleSheet.create({
  list: { padding: 12, gap: 6 },
  bubble: {
    borderRadius: 10,
    paddingHorizontal: 10,
    paddingVertical: 6,
    maxWidth: '85%',
    elevation: 1,
  },
  quote: {
    borderLeftWidth: 4,
    backgroundColor: 'rgba(0,0,0,0.05)',
    borderRadius: 6,
    padding: 6,
    marginBottom: 4,
  },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 3, alignSelf: 'flex-end', marginTop: 2 },
  reactions: { flexDirection: 'row', gap: 4, marginTop: -4 },
  reaction: {
    backgroundColor: '#fff',
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    paddingHorizontal: 6,
  },
  picker: {
    flexDirection: 'row',
    gap: 12,
    backgroundColor: '#fff',
    borderRadius: 24,
    paddingHorizontal: 12,
    paddingVertical: 6,
    marginTop: 4,
    alignItems: 'center',
    elevation: 3,
  },
  replyBar: {
    flexDirection: 'row',
    gap: 8,
    marginHorizontal: 12,
    padding: 8,
    borderLeftWidth: 4,
    backgroundColor: '#fff',
    borderRadius: 8,
    alignItems: 'center',
  },
  composer: { flexDirection: 'row', gap: 8, padding: 10, alignItems: 'flex-end' },
  input: {
    flex: 1,
    borderWidth: 1,
    borderRadius: 22,
    paddingHorizontal: 14,
    paddingVertical: 10,
    minHeight: 44,
    maxHeight: 120,
  },
  send: { borderRadius: 22, width: 44, height: 44, justifyContent: 'center', alignItems: 'center' },
});
