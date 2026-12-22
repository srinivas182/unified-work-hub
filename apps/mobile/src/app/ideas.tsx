import { useCallback, useEffect, useState } from 'react';
import { Stack } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { listFeedback, sendFeedback, statusName, vote, type FeedbackItem } from '@/lib/feedback';
import { saveThemeChoice } from '@/lib/preferences';
import { resolveTheme, type ThemeChoice } from '@/lib/theme';
import { rememberThemeChoice, useMode } from '@/lib/useMode';

const choices: { value: ThemeChoice; label: string }[] = [
  { value: 'system', label: 'Like my phone' },
  { value: 'light', label: 'Light' },
  { value: 'dark', label: 'Dark' },
];

/**
 * Ideas and issues from the field (ADR-0033): suggest an idea, report
 * something that's wrong, and vote for what matters. Also where a person
 * picks light or dark for the app.
 */
export default function IdeasScreen() {
  const { mode, choice } = useMode();
  const theme = resolveTheme(undefined, mode);
  const [kind, setKind] = useState<FeedbackItem['kind']>('idea');
  const [items, setItems] = useState<FeedbackItem[]>([]);
  const [title, setTitle] = useState('');
  const [details, setDetails] = useState('');
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const api = useCallback(async () => {
    const host = await session.workspaceHost();
    return host ? clientFor(host) : null;
  }, []);

  useEffect(() => {
    void (async () => {
      const client = await api();
      if (client) setItems(await listFeedback(client, kind));
    })();
  }, [api, kind]);

  async function send() {
    const client = await api();
    if (!client) return;
    setBusy(true);
    const error = await sendFeedback(client, kind, title, details, 'mobile');
    setBusy(false);
    if (error) return setMessage(error);
    setTitle('');
    setDetails('');
    setMessage(
      kind === 'idea'
        ? 'Thanks — your idea is on the board.'
        : 'Thanks — we’ll look into it and reply here.',
    );
    setItems(await listFeedback(client, kind));
  }

  async function toggleVote(item: FeedbackItem) {
    const client = await api();
    const updated = client ? await vote(client, item.id) : null;
    if (updated) setItems((list) => list.map((i) => (i.id === updated.id ? updated : i)));
  }

  async function pick(next: ThemeChoice) {
    const client = await api();
    if (client && (await saveThemeChoice(client, next))) rememberThemeChoice(next);
  }

  const input = [
    css.input,
    {
      borderColor: theme.colors.border,
      color: theme.colors.text,
      backgroundColor: theme.colors.surface,
    },
  ];

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: 'Ideas and issues' }} />
      <View style={css.tabs} accessibilityRole="tablist">
        {(['idea', 'issue'] as const).map((k) => (
          <Pressable
            key={k}
            accessibilityRole="tab"
            accessibilityState={{ selected: kind === k }}
            onPress={() => {
              setKind(k);
              setMessage(null);
            }}
            style={[
              css.chip,
              { borderColor: theme.colors.border },
              kind === k ? { backgroundColor: theme.colors.brand } : null,
            ]}
          >
            <Text
              style={{
                color: kind === k ? theme.colors.brandContrast : theme.colors.text,
                fontWeight: '600',
              }}
            >
              {k === 'idea' ? 'Suggest an idea' : 'Report an issue'}
            </Text>
          </Pressable>
        ))}
      </View>
      <View
        style={[
          css.card,
          { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
        ]}
      >
        <TextInput
          accessibilityLabel="Title"
          placeholder={kind === 'idea' ? 'What would help?' : 'What went wrong?'}
          placeholderTextColor={theme.colors.textMuted}
          value={title}
          onChangeText={setTitle}
          maxLength={140}
          style={input}
        />
        <TextInput
          accessibilityLabel="Details"
          placeholder={
            kind === 'idea' ? 'Tell us more (optional)' : 'What did you expect? (optional)'
          }
          placeholderTextColor={theme.colors.textMuted}
          value={details}
          onChangeText={setDetails}
          multiline
          maxLength={4000}
          style={[input, { minHeight: 80, textAlignVertical: 'top' }]}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityState={{ busy, disabled: busy }}
          disabled={busy}
          onPress={() => void send()}
          style={[css.button, { backgroundColor: theme.colors.brand, opacity: busy ? 0.7 : 1 }]}
        >
          <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>Send</Text>
        </Pressable>
        {message ? (
          <Text accessibilityRole="alert" style={{ color: theme.colors.text }}>
            {message}
          </Text>
        ) : null}
      </View>
      <View style={css.list} accessibilityLabel={kind === 'idea' ? 'Ideas' : 'Issues'}>
        {items.map((item) => (
          <View
            key={item.id}
            style={[
              css.row,
              { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
            ]}
          >
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={[css.rowTitle, { color: theme.colors.text }]}>{item.title}</Text>
              <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>
                {statusName[item.status]}
              </Text>
              {item.reply ? (
                <Text style={{ color: theme.colors.text, fontSize: 14 }}>Reply: {item.reply}</Text>
              ) : null}
            </View>
            {item.kind === 'idea' ? (
              <Pressable
                accessibilityRole="button"
                accessibilityLabel={`${item.voted ? 'Take back vote for' : 'Vote for'} ${item.title}`}
                accessibilityState={{ selected: item.voted }}
                onPress={() => void toggleVote(item)}
                style={[
                  css.vote,
                  { borderColor: theme.colors.border },
                  item.voted ? { backgroundColor: theme.colors.brand } : null,
                ]}
              >
                <Text
                  style={{
                    color: item.voted ? theme.colors.brandContrast : theme.colors.text,
                    fontWeight: '700',
                  }}
                >
                  ▲ {item.votes}
                </Text>
              </Pressable>
            ) : null}
          </View>
        ))}
      </View>
      <Text style={[css.rowTitle, { color: theme.colors.text }]}>Light or dark</Text>
      <View style={css.tabs} accessibilityLabel="Light or dark">
        {choices.map((c) => (
          <Pressable
            key={c.value}
            accessibilityRole="radio"
            accessibilityState={{ checked: choice === c.value }}
            onPress={() => void pick(c.value)}
            style={[
              css.chip,
              { borderColor: theme.colors.border },
              choice === c.value ? { backgroundColor: theme.colors.brand } : null,
            ]}
          >
            <Text
              style={{
                color: choice === c.value ? theme.colors.brandContrast : theme.colors.text,
                fontWeight: '600',
              }}
            >
              {c.label}
            </Text>
          </Pressable>
        ))}
      </View>
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 16 },
  tabs: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderWidth: 1,
    borderRadius: 20,
    paddingHorizontal: 14,
    paddingVertical: 10,
    minHeight: 44,
  },
  card: { borderWidth: 1, borderRadius: 14, padding: 16, gap: 10 },
  input: { borderWidth: 1, borderRadius: 10, padding: 12, fontSize: 16 },
  button: { borderRadius: 10, paddingVertical: 12, alignItems: 'center', minHeight: 44 },
  list: { gap: 8 },
  row: {
    borderWidth: 1,
    borderRadius: 12,
    padding: 14,
    flexDirection: 'row',
    gap: 12,
    alignItems: 'center',
  },
  rowTitle: { fontSize: 16, fontWeight: '600' },
  vote: {
    borderWidth: 1,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    minWidth: 56,
    minHeight: 44,
    alignItems: 'center',
  },
});
