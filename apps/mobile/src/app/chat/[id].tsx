import { useEffect, useState } from 'react';
import { Stack, useLocalSearchParams } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { markRead, messages as loadMessages, send, type Message } from '@/lib/chat';

/** One chat on the phone: read and reply (it refreshes every 10 seconds while open). */
export default function ChatScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme();
  const [items, setItems] = useState<Message[]>([]);
  const [text, setText] = useState('');
  const [message, setMessage] = useState<string>();
  const [reload, setReload] = useState(0);

  useEffect(() => {
    let alive = true;
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !id) return;
      const api = clientFor(host);
      const list = await loadMessages(api, id);
      if (alive) setItems(list);
      await markRead(api, id);
    })();
    const timer = setInterval(() => setReload((n) => n + 1), 10_000);
    return () => {
      alive = false;
      clearInterval(timer);
    };
  }, [id, reload]);

  async function onSend() {
    const host = await session.workspaceHost();
    if (!host || !id || text.trim() === '') return;
    if (await send(clientFor(host), id, text.trim())) {
      setText('');
      setMessage(undefined);
      setReload((n) => n + 1);
    } else {
      setMessage('Your message wasn’t sent. Try again.');
    }
  }

  return (
    <View style={{ flex: 1, backgroundColor: theme.colors.background }}>
      <Stack.Screen options={{ title: 'Chat' }} />
      <ScrollView contentContainerStyle={css.list}>
        {items.map((m) => (
          <View
            key={m.id}
            style={[
              css.bubble,
              m.mine
                ? { alignSelf: 'flex-end', backgroundColor: theme.colors.brand }
                : {
                    alignSelf: 'flex-start',
                    backgroundColor: theme.colors.surface,
                    borderColor: theme.colors.border,
                    borderWidth: 1,
                  },
            ]}
          >
            <Text style={{ color: m.mine ? theme.colors.brandContrast : theme.colors.text }}>
              {m.deleted
                ? 'Message removed'
                : (m.body ?? '').replace(/@\[([^\]]+)\]\([0-9a-f-]{36}\)/gi, '@$1')}
            </Text>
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
      <View style={css.composer}>
        <TextInput
          accessibilityLabel="Message"
          placeholder="Write a message"
          value={text}
          onChangeText={setText}
          style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
        />
        <Pressable
          accessibilityRole="button"
          onPress={() => void onSend()}
          style={[css.send, { backgroundColor: theme.colors.brand }]}
        >
          <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>Send</Text>
        </Pressable>
      </View>
    </View>
  );
}

const css = StyleSheet.create({
  list: { padding: 16, gap: 8 },
  bubble: { borderRadius: 14, paddingHorizontal: 12, paddingVertical: 8, maxWidth: '85%' },
  composer: { flexDirection: 'row', gap: 8, padding: 12 },
  input: { flex: 1, borderWidth: 1, borderRadius: 10, paddingHorizontal: 12, minHeight: 44 },
  send: { borderRadius: 10, paddingHorizontal: 16, justifyContent: 'center', minHeight: 44 },
});
