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
        <Text style={{ color: theme.colors.textMuted }}>
          No chats yet. Start one on the web for now.
        </Text>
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
          <Text style={[css.name, { color: theme.colors.text }]}>
            {r.kind === 'group' ? '# ' : ''}
            {r.name}
          </Text>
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
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  name: { fontSize: 16, fontWeight: '600' },
  badge: { borderRadius: 12, paddingHorizontal: 8, paddingVertical: 2 },
});
