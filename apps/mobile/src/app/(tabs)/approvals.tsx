import { useCallback, useEffect, useState } from 'react';
import { EmptyState } from '@/components/EmptyState';
import { Glance } from '@/components/Glance';

import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';
import { clientFor, session } from '@/lib/api';
import Ionicons from '@expo/vector-icons/Ionicons';
import { approveMany, decide, waitingForMe, type Waiting } from '@/lib/approvals';

/** Approve or reject on the go. */
export default function ApprovalsScreen() {
  const theme = resolveTheme();
  const [items, setItems] = useState<Waiting[] | null>(null);
  const [rejecting, setRejecting] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [message, setMessage] = useState<string | null>(null);
  const [picked, setPicked] = useState<string[]>([]);
  const [picking, setPicking] = useState(false);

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

  async function approvePicked() {
    const host = await session.workspaceHost();
    if (!host || picked.length === 0) return;
    const r = await approveMany(clientFor(host), picked);
    setMessage(
      r.failed === 0
        ? `Approved ${r.approved}.`
        : `Approved ${r.approved}. ${r.failed} couldn’t be approved: ${r.reason ?? 'please open them one by one.'}`,
    );
    setPicked([]);
    setPicking(false);
    setItems(await load());
  }

  const toggle = (id: string) =>
    setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));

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
      <Glance module="approvals" theme={theme} />
      {message ? (
        <Text accessibilityRole="alert" style={{ color: theme.colors.text }}>
          {message}
        </Text>
      ) : null}
      {items === null ? <Text style={{ color: theme.colors.textMuted }}>Loading…</Text> : null}
      {items?.length === 0 ? (
        <EmptyState
          icon="checkmark-done-outline"
          title="Nothing is waiting for you"
          text="Requests that need your yes or no show here, and we let you know."
          theme={theme}
          good
        />
      ) : null}
      {items && items.length > 1 ? (
        <View style={css.row}>
          {picking ? (
            <>
              {button(picked.length === items.length ? 'Pick none' : 'Pick all', () =>
                setPicked(picked.length === items.length ? [] : items.map((i) => i.id)),
              )}
              {button('Done', () => {
                setPicking(false);
                setPicked([]);
              })}
            </>
          ) : (
            button('Approve several', () => setPicking(true))
          )}
        </View>
      ) : null}
      {items?.map((a) => (
        <Pressable
          key={a.id}
          accessibilityRole={picking ? 'checkbox' : undefined}
          accessibilityState={picking ? { checked: picked.includes(a.id) } : undefined}
          accessibilityLabel={picking ? `Pick ${a.title}` : undefined}
          disabled={!picking}
          onPress={() => toggle(a.id)}
          style={[
            css.card,
            {
              backgroundColor: theme.colors.surface,
              borderColor: picked.includes(a.id) ? theme.colors.brand : theme.colors.border,
              borderWidth: picked.includes(a.id) ? 2 : 1,
            },
          ]}
        >
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            {picking ? (
              <Ionicons
                name={picked.includes(a.id) ? 'checkmark-circle' : 'ellipse-outline'}
                size={24}
                color={picked.includes(a.id) ? theme.colors.brand : theme.colors.textMuted}
              />
            ) : null}
            <Text style={[css.title, { color: theme.colors.text, flex: 1 }]}>{a.title}</Text>
          </View>
          {a.amount_text ? (
            <Text style={[css.amount, { color: theme.colors.text }]}>{a.amount_text}</Text>
          ) : null}
          <Text style={{ color: theme.colors.textMuted }}>
            Asked by {a.requested_by.name ?? 'someone'}
            {a.step_name ? ` · ${a.step_name}` : ''}
          </Text>
          {picking ? null : rejecting === a.id ? (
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
        </Pressable>
      ))}
      {picking && picked.length > 0 ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => void approvePicked()}
          style={[css.bulk, { backgroundColor: theme.colors.brand }]}
        >
          <Text style={{ color: theme.colors.brandContrast, fontWeight: '700', fontSize: 16 }}>
            Approve {picked.length}
          </Text>
        </Pressable>
      ) : null}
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
  bulk: { minHeight: 52, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
});
