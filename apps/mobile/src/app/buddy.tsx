import { useCallback, useEffect, useRef, useState } from 'react';
import { Stack } from 'expo-router';
import {
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { clientFor, session } from '@/lib/api';
import {
  decide,
  persona,
  say,
  waitingPlan,
  type BuddyConversation,
  type BuddyPersona,
} from '@/lib/buddy';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const starters = [
  'What’s on my plate today?',
  'What’s waiting for my approval?',
  'I finished my task',
];

/**
 * My Buddy on the phone (Sprint 47B-3, ADR-0138): ask in your own words; it
 * looks things up as you and drafts changes that wait for "Yes, do it".
 */
export default function BuddyScreen() {
  const { mode } = useMode();
  const theme = resolveTheme(undefined, mode);
  const [who, setWho] = useState<BuddyPersona | null>(null);
  const [conversation, setConversation] = useState<BuddyConversation | null>(null);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Only what this screen needs from the list: scroll to the newest message.
  const scroll = useRef<{ scrollToEnd: (o?: { animated: boolean }) => void } | null>(null);
  const name = who?.nickname ?? who?.name ?? 'Buddy';

  const api = useCallback(async () => {
    const host = await session.workspaceHost();
    return host ? clientFor(host) : null;
  }, []);

  useEffect(() => {
    void (async () => {
      const client = await api();
      if (client) setWho(await persona(client));
    })();
  }, [api]);

  async function send(words: string) {
    const client = await api();
    if (!client) return;
    setText('');
    setBusy(true);
    const r = await say(client, words, conversation?.id ?? null);
    setBusy(false);
    setError(r.error);
    if (r.conversation) setConversation(r.conversation);
    setTimeout(() => scroll.current?.scrollToEnd({ animated: true }), 50);
  }

  async function answer(yes: boolean) {
    const plan = waitingPlan(conversation);
    const client = await api();
    if (!plan || !client) return;
    setBusy(true);
    const r = await decide(client, plan.id, yes);
    setBusy(false);
    setError(r.error);
    if (r.conversation) setConversation(r.conversation);
  }

  const plan = waitingPlan(conversation);
  const c = theme.colors;

  return (
    <KeyboardAvoidingView
      style={{ flex: 1, backgroundColor: c.background }}
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
    >
      <Stack.Screen options={{ title: `${name} · AI` }} />
      <ScrollView
        ref={(r) => {
          scroll.current = r as unknown as {
            scrollToEnd: (o?: { animated: boolean }) => void;
          } | null;
        }}
        contentContainerStyle={css.list}
        accessibilityLabel={`Conversation with ${name}`}
      >
        {conversation === null ? (
          <View style={css.gap}>
            <Text style={{ color: c.text, fontSize: 16 }}>
              Hi! I’m {who?.name ?? 'Buddy'}, an AI assistant. Ask me anything about your work.
              Nothing changes until you say yes.
            </Text>
            {starters.map((s) => (
              <Pressable
                key={s}
                accessibilityRole="button"
                onPress={() => void send(s)}
                style={[css.chip, { borderColor: c.border }]}
              >
                <Text style={{ color: c.text }}>{s}</Text>
              </Pressable>
            ))}
          </View>
        ) : null}
        {conversation?.messages.map((m) => (
          <View
            key={m.id}
            style={[
              css.bubble,
              m.role === 'person'
                ? { alignSelf: 'flex-end', backgroundColor: c.brand }
                : { alignSelf: 'flex-start', backgroundColor: c.surface },
            ]}
          >
            <Text style={{ color: m.role === 'person' ? c.brandContrast : c.text, fontSize: 16 }}>
              {m.text}
            </Text>
          </View>
        ))}
        {plan ? (
          <View
            accessibilityLabel="Waiting for your yes"
            style={[css.plan, { borderColor: c.brand, backgroundColor: c.surface }]}
          >
            <Text style={{ color: c.brand, fontWeight: '700', fontSize: 12 }}>
              WAITING FOR YOUR YES
            </Text>
            {plan.steps.map((s, i) => (
              <View key={i} style={{ marginTop: 6 }}>
                <Text style={{ color: c.text, fontWeight: '600', fontSize: 16 }}>{s.summary}</Text>
                {s.details.map((d) => (
                  <Text key={d.name} style={{ color: c.textMuted }}>
                    {d.name}: {d.value}
                  </Text>
                ))}
              </View>
            ))}
            <View style={[css.row, { marginTop: 10 }]}>
              <Pressable
                accessibilityRole="button"
                disabled={busy}
                onPress={() => void answer(true)}
                style={[css.button, { backgroundColor: c.brand }]}
              >
                <Text style={{ color: c.brandContrast, fontWeight: '700' }}>Yes, do it</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                disabled={busy}
                onPress={() => void answer(false)}
                style={[css.button, { borderColor: c.border, borderWidth: 1 }]}
              >
                <Text style={{ color: c.text, fontWeight: '600' }}>Not now</Text>
              </Pressable>
            </View>
          </View>
        ) : null}
        {busy ? <Text style={{ color: c.textMuted }}>{name} is thinking…</Text> : null}
        {error ? <Text style={{ color: c.danger }}>{error}</Text> : null}
      </ScrollView>
      <View style={[css.row, css.composer, { borderColor: c.border, backgroundColor: c.surface }]}>
        <TextInput
          accessibilityLabel={`Message ${name}`}
          value={text}
          onChangeText={setText}
          placeholder={`Ask ${name}…`}
          placeholderTextColor={c.textMuted}
          style={[css.input, { color: c.text, borderColor: c.border }]}
          onSubmitEditing={() => void send(text)}
          returnKeyType="send"
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Send"
          onPress={() => void send(text)}
          style={[css.button, { backgroundColor: c.brand }]}
        >
          <Text style={{ color: c.brandContrast, fontWeight: '700' }}>Send</Text>
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}

const css = StyleSheet.create({
  list: { padding: 16, gap: 10 },
  gap: { gap: 10 },
  chip: {
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 14,
    paddingVertical: 10,
    minHeight: 44,
    justifyContent: 'center',
  },
  bubble: { maxWidth: '88%', borderRadius: 16, paddingHorizontal: 14, paddingVertical: 10 },
  plan: { borderWidth: 2, borderRadius: 12, padding: 12 },
  row: { flexDirection: 'row', gap: 8, alignItems: 'center' },
  button: {
    minHeight: 44,
    paddingHorizontal: 16,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  composer: { padding: 10, borderTopWidth: 1 },
  input: {
    flex: 1,
    minHeight: 44,
    borderWidth: 1,
    borderRadius: 10,
    paddingHorizontal: 12,
    fontSize: 16,
  },
});
