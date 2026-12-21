import { useEffect, useState } from 'react';
import { router, Stack } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { myEmails, who, type Conversation } from '@/lib/inbox';

/** Emails that are mine or nobody's yet. */
export default function InboxScreen() {
  const theme = resolveTheme();
  const [items, setItems] = useState<Conversation[] | null>(null);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return;
      setItems(await myEmails(clientFor(host)));
    })();
  }, []);

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: 'Inbox' }} />
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <Text style={{ color: theme.colors.textMuted }}>No open emails for you. Nice.</Text>
      ) : null}
      {items?.map((c) => (
        <Pressable
          key={c.id}
          accessibilityRole="button"
          onPress={() => router.push(`/inbox/${c.id}`)}
          style={[
            css.row,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.from, { color: theme.colors.text }]}>{who(c.contact)}</Text>
          <Text style={{ color: theme.colors.text }}>{c.subject}</Text>
          <View>
            <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
              {c.assignee ? `With ${c.assignee.name ?? 'you'}` : 'Nobody yet'}
              {c.job_id ? ' · Job' : ''}
            </Text>
          </View>
        </Pressable>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 8 },
  row: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 4, minHeight: 44 },
  from: { fontSize: 16, fontWeight: '600' },
});
