import { useEffect, useState } from 'react';
import { Avatar } from '@/components/Avatar';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';
import { router } from 'expo-router';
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
      <Glance module="inbox" theme={theme} />
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <EmptyState
          icon="mail-open-outline"
          title="No open messages for you"
          text="Emails and WhatsApps given to you show here. Nice work."
          theme={theme}
          good
        />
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
          <Avatar name={who(c.contact)} size={40} />
          <View style={css.body}>
            <View style={css.top}>
              <Text style={[css.from, { color: theme.colors.text }]} numberOfLines={1}>
                {who(c.contact)}
              </Text>
              {c.last_message_at ? (
                <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
                  {ago(c.last_message_at)}
                </Text>
              ) : null}
            </View>
            <Text style={{ color: theme.colors.text }} numberOfLines={1}>
              {c.subject}
            </Text>
            <View style={css.tags}>
              <Text
                style={[
                  css.tag,
                  c.assignee
                    ? { color: theme.colors.textMuted, borderColor: theme.colors.border }
                    : { color: theme.colors.warning, borderColor: theme.colors.warning },
                ]}
              >
                {c.assignee ? `With ${c.assignee.name ?? 'you'}` : 'Nobody yet'}
              </Text>
              {c.job_id ? (
                <Text
                  style={[css.tag, { color: theme.colors.brand, borderColor: theme.colors.brand }]}
                >
                  Job
                </Text>
              ) : null}
            </View>
          </View>
        </Pressable>
      ))}
    </ScrollView>
  );
}

/** "09:42" today, "Tue" this week, otherwise "22 Dec". */
function ago(iso: string): string {
  const d = new Date(iso);
  const now = new Date();
  if (d.toDateString() === now.toDateString())
    return d.toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
  if (now.getTime() - d.getTime() < 6 * 86_400_000)
    return d.toLocaleDateString('en-ZA', { weekday: 'short' });
  return d.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 8 },
  row: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    gap: 12,
    minHeight: 44,
    flexDirection: 'row',
    alignItems: 'flex-start',
  },
  body: { flex: 1, gap: 3 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', gap: 8 },
  from: { fontSize: 16, fontWeight: '600', flexShrink: 1 },
  tags: { flexDirection: 'row', gap: 6, marginTop: 2 },
  tag: {
    fontSize: 12,
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 8,
    paddingVertical: 1,
    overflow: 'hidden',
  },
});
