import { useEffect, useState } from 'react';
import { router, Stack, useLocalSearchParams } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { conversation, reply, takeIt, who, type ConversationDetail } from '@/lib/inbox';

/** One email thread on the phone: read (plain text), take it, reply. */
export default function ConversationScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme();
  const [c, setC] = useState<ConversationDetail | null>(null);
  const [text, setText] = useState('');
  const [message, setMessage] = useState<string>();
  const [reload, setReload] = useState(0);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host || !id) return;
      setC(await conversation(clientFor(host), id));
    })();
  }, [id, reload]);

  async function take() {
    const host = await session.workspaceHost();
    if (!host || !c) return;
    if (await takeIt(clientFor(host), c.id)) setReload((n) => n + 1);
    else setMessage('That didn’t work. Try again.');
  }

  async function send() {
    const host = await session.workspaceHost();
    if (!host || !c || text.trim() === '') return;
    const result = await reply(clientFor(host), c.id, text.trim(), c.messages.at(-1)?.id ?? null);
    if (result === 'sent') {
      setText('');
      setMessage(undefined);
    } else {
      setMessage(
        result === 'new'
          ? 'Something new arrived while you were typing. Read it, then send again.'
          : 'Your reply wasn’t sent. Try again.',
      );
    }
    setReload((n) => n + 1);
  }

  if (!c) {
    return (
      <View style={[css.screen, { backgroundColor: theme.colors.background }]}>
        <Text style={{ color: theme.colors.textMuted }}>Loading…</Text>
      </View>
    );
  }

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: who(c.contact) }} />
      <Text style={[css.title, { color: theme.colors.text }]}>{c.subject}</Text>
      {c.job ? (
        <Pressable accessibilityRole="link" onPress={() => router.push(`/jobs/${c.job?.id ?? ''}`)}>
          <Text style={{ color: theme.colors.brand, fontWeight: '600' }}>
            {c.job.reference} · {c.job.status_name}
          </Text>
        </Pressable>
      ) : null}
      {!c.assignee && c.can.reply ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => void take()}
          style={[css.button, { borderColor: theme.colors.border }]}
        >
          <Text style={{ color: theme.colors.text, fontWeight: '600' }}>I’ll take it</Text>
        </Pressable>
      ) : null}
      {message ? (
        <Text accessibilityRole="alert" style={{ color: theme.colors.danger }}>
          {message}
        </Text>
      ) : null}
      {c.messages.map((m) => (
        <View
          key={m.id}
          style={[
            css.message,
            {
              backgroundColor: m.direction === 'out' ? '#EEF4FF' : theme.colors.surface,
              borderColor: theme.colors.border,
            },
          ]}
        >
          <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
            {m.direction === 'out' ? `${m.sent_by?.name ?? 'Your team'} replied` : who(m.from)} ·{' '}
            {new Date(m.sent_at).toLocaleString('en-ZA')}
            {m.direction === 'out' && m.delivery === 'failed' ? ' · Not sent' : ''}
          </Text>
          <Text style={{ color: theme.colors.text }}>{m.text ?? ''}</Text>
        </View>
      ))}
      {c.can.reply ? (
        <View style={css.reply}>
          <TextInput
            accessibilityLabel="Reply"
            placeholder={`Reply to ${who(c.contact)}`}
            value={text}
            onChangeText={setText}
            multiline
            style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
          />
          <Pressable
            accessibilityRole="button"
            onPress={() => void send()}
            style={[css.send, { backgroundColor: theme.colors.brand }]}
          >
            <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>Send</Text>
          </Pressable>
        </View>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 12 },
  title: { fontSize: 20, fontWeight: '700' },
  button: {
    borderWidth: 1,
    borderRadius: 10,
    alignItems: 'center',
    paddingVertical: 12,
    minHeight: 44,
  },
  message: { borderWidth: 1, borderRadius: 10, padding: 10, gap: 4 },
  reply: { gap: 8 },
  input: { borderWidth: 1, borderRadius: 10, padding: 10, minHeight: 96, textAlignVertical: 'top' },
  send: { borderRadius: 10, alignItems: 'center', paddingVertical: 12, minHeight: 44 },
});
