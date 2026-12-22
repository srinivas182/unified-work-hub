import { useCallback, useEffect, useState } from 'react';
import { Stack } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import { decide, waitingForMe, type Waiting } from '@/lib/approvals';

/** Approve or reject on the go. */
export default function ApprovalsScreen() {
  const theme = resolveTheme();
  const [items, setItems] = useState<Waiting[] | null>(null);
  const [rejecting, setRejecting] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    return host ? waitingForMe(clientFor(host)) : [];
  }, []);
  useEffect(() => {
    void load().then(setItems);
  }, [load]);

  async function answer(id: string, decision: 'approve' | 'reject') {
    const host = await session.workspaceHost();
    if (!host) return;
    const error = await decide(
      clientFor(host),
      id,
      decision,
      decision === 'reject' ? reason : undefined,
    );
    setMessage(
      error ?? (decision === 'approve' ? 'Approved.' : 'Rejected. They’ll see your reason.'),
    );
    setRejecting(null);
    setReason('');
    setItems(await load());
  }

  const button = (label: string, onPress: () => void, primary = false) => (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      style={[
        css.button,
        primary
          ? { backgroundColor: theme.colors.brand }
          : { borderColor: theme.colors.border, borderWidth: 1 },
      ]}
    >
      <Text
        style={{
          color: primary ? theme.colors.brandContrast : theme.colors.text,
          fontWeight: '600',
        }}
      >
        {label}
      </Text>
    </Pressable>
  );

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      <Stack.Screen options={{ title: 'Approvals' }} />
      {message ? (
        <Text accessibilityRole="alert" style={{ color: theme.colors.text }}>
          {message}
        </Text>
      ) : null}
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <Text style={{ color: theme.colors.textMuted }}>Nothing is waiting for you.</Text>
      ) : null}
      {items?.map((a) => (
        <View
          key={a.id}
          style={[
            css.card,
            { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
          ]}
        >
          <Text style={[css.title, { color: theme.colors.text }]}>{a.title}</Text>
          {a.amount_text ? (
            <Text style={[css.amount, { color: theme.colors.text }]}>{a.amount_text}</Text>
          ) : null}
          <Text style={{ color: theme.colors.textMuted }}>
            Asked by {a.requested_by.name ?? 'someone'}
            {a.step_name ? ` · ${a.step_name}` : ''}
          </Text>
          {rejecting === a.id ? (
            <View style={css.gap}>
              <TextInput
                accessibilityLabel="Why not?"
                placeholder="Why not? (they’ll see this)"
                value={reason}
                onChangeText={setReason}
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
              <View style={css.row}>
                {button('Reject', () => void answer(a.id, 'reject'), true)}
                {button('Back', () => setRejecting(null))}
              </View>
            </View>
          ) : (
            <View style={css.row}>
              {button('Approve', () => void answer(a.id, 'approve'), true)}
              {button('Reject', () => setRejecting(a.id))}
            </View>
          )}
        </View>
      ))}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 12 },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  title: { fontSize: 16, fontWeight: '600' },
  amount: { fontSize: 20, fontWeight: '700' },
  row: { flexDirection: 'row', gap: 8, marginTop: 6 },
  gap: { gap: 6 },
  button: {
    minHeight: 44,
    borderRadius: 8,
    paddingHorizontal: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 44, paddingHorizontal: 10 },
});
