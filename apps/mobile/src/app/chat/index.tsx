import Ionicons from '@expo/vector-icons/Ionicons';
import { EmptyState } from '@/components/EmptyState';
import { Avatar } from '@/components/Avatar';
import { useEffect, useState } from 'react';
import { router, Stack } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { rooms as loadRooms, type Room } from '@/lib/chat';

/** Your chats, newest first. */
export default function ChatListScreen() {
  const theme = resolveTheme();
  const [items, setItems] = useState<Room[] | null>(null);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (host) setItems(await loadRooms(clientFor(host)));
    })();
  }, []);

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: 'Chat' }} />
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <EmptyState
          icon="chatbubbles-outline"
          title="No chats yet"
          text="Start one on the web for now; replies come here."
          theme={theme}
        />
      ) : null}
      {items?.map((r) => (
        <Pressable
          key={r.id}
          accessibilityRole="button"
          onPress={() => router.push(`/chat/${r.id}`)}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          {r.kind === 'group' ? (
            <View style={[css.face, { backgroundColor: '#E2E8F0' }]}>
              <Ionicons name="people" size={20} color="#475569" />
            </View>
          ) : (
            <Avatar name={r.name ?? ''} />
          )}
          <View style={{ flex: 1 }}>
            <Text style={[css.name, { color: theme.colors.text }]} numberOfLines={1}>
              {r.name}
            </Text>
            <Text numberOfLines={1} style={{ color: theme.colors.textMuted, fontSize: 13 }}>
              {r.last_message
                ? `${r.last_message.mine ? 'You: ' : ''}${r.last_message.body}`
                : 'No messages yet'}
            </Text>
          </View>
          {r.unread > 0 ? (
            <View style={[css.badge, { backgroundColor: theme.colors.brand }]}>
              <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>
                {r.unread}
              </Text>
            </View>
          ) : null}
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 8 },
  row: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    minHeight: 44,
    flexDirection: 'row',
    gap: 12,
    alignItems: 'center',
  },
  face: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  name: { fontSize: 16, fontWeight: '600' },
  badge: { borderRadius: 12, paddingHorizontal: 8, paddingVertical: 2 },
});
