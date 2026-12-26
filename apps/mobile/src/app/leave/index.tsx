import { useCallback, useEffect, useState } from 'react';
import { Glance } from '@/components/Glance';
import { Stack, useFocusEffect } from 'expo-router';
import {
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { clientFor, session } from '@/lib/api';
import {
  askLeave,
  cancelLeave,
  countDays,
  myRequests,
  statusText,
  type LeaveRequestRow,
  hint,
  myLeave,
  num,
  shortDate,
  typedDate,
  type LeaveCount,
  type MyLeave,
} from '@/lib/leave';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/** Leave on the phone (Sprint 26A): what I have left, and how many days some dates would take. */
export default function LeaveScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [data, setData] = useState<MyLeave | null>(null);
  const [loading, setLoading] = useState(true);
  const [picked, setTypeId] = useState<string | null>(null);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [result, setResult] = useState<LeaveCount | string | null>(null);
  const [reason, setReason] = useState('');
  const [sent, setSent] = useState<string | null>(null);
  const [requests, setRequests] = useState<LeaveRequestRow[]>([]);

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (host) {
      const leave = await myLeave(clientFor(host));
      setData(leave);
      if (leave?.record) setRequests(await myRequests(clientFor(host), leave.record.company_id));
    }
    setLoading(false);
  }, []);
  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  const typeId = picked ?? data?.types.find((x) => x.active)?.id ?? null;

  async function count() {
    const f = typedDate(from);
    const t = typedDate(to || from);
    const host = await session.workspaceHost();
    if (!host || !typeId) return;
    if (!f || !t) {
      setResult('Type the dates like 21/12/2026.');
      return;
    }
    setSent(null);
    setResult(await countDays(clientFor(host), typeId, f, t));
  }

  async function ask() {
    const f = typedDate(from);
    const t = typedDate(to || from);
    const host = await session.workspaceHost();
    if (!host || !typeId || !f || !t) return;
    const r = await askLeave(clientFor(host), {
      type_id: typeId,
      from: f,
      to: t,
      ...(reason.trim() ? { reason: reason.trim() } : {}),
    });
    if (typeof r === 'string') {
      setSent(r);
      return;
    }
    setSent('Sent. Your manager can approve it with one tap.');
    setResult(null);
    setFrom('');
    setTo('');
    setReason('');
    await load();
  }

  async function cancel(id: string) {
    const host = await session.workspaceHost();
    if (host && (await cancelLeave(clientFor(host), id))) await load();
  }

  const card = [
    css.card,
    { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
  ];
  const input = [css.input, { borderColor: theme.colors.border, color: theme.colors.text }];
  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
      refreshControl={
        <RefreshControl refreshing={loading} onRefresh={() => (setLoading(true), void load())} />
      }
    >
      <Stack.Screen options={{ title: 'Leave' }} />
      <Glance module="leave" theme={theme} />
      {!loading && !data?.record ? (
        <Text style={{ color: theme.colors.text }}>
          You don’t have a staff record yet. Ask HR or the owner to add you with your start date.
        </Text>
      ) : null}
      {(data?.balances ?? []).map((b) => (
        <View
          key={b.type_id}
          style={[card, { borderLeftWidth: 5, borderLeftColor: b.color }]}
          accessible
          accessibilityLabel={`${b.name}: ${b.tracked ? `${num(b.available)} days left` : 'when you need it'}`}
        >
          <Text style={{ color: theme.colors.text, fontWeight: '700' }}>{b.name}</Text>
          {b.tracked ? (
            <Text style={[css.big, { color: theme.colors.text }]}>
              {num(b.available)}{' '}
              <Text style={{ fontSize: 15, color: theme.colors.textMuted }}>days left</Text>
            </Text>
          ) : null}
          {hint(b) ? <Text style={{ color: theme.colors.textMuted }}>{hint(b)}</Text> : null}
        </View>
      ))}
      {data?.record ? (
        <View style={card}>
          <Text style={[css.heading, { color: theme.colors.text }]}>
            How many days would it take?
          </Text>
          <View style={css.row}>
            {data.types
              .filter((t) => t.active)
              .map((t) => (
                <Pressable
                  key={t.id}
                  accessibilityRole="button"
                  accessibilityState={{ selected: typeId === t.id }}
                  onPress={() => setTypeId(t.id)}
                  style={[
                    css.chip,
                    {
                      borderColor: typeId === t.id ? theme.colors.brand : theme.colors.border,
                      backgroundColor: typeId === t.id ? theme.colors.brand : 'transparent',
                    },
                  ]}
                >
                  <Text style={{ color: typeId === t.id ? '#fff' : theme.colors.text }}>
                    {t.name}
                  </Text>
                </Pressable>
              ))}
          </View>
          <TextInput
            value={from}
            onChangeText={setFrom}
            placeholder="First day, e.g. 21/12/2026"
            accessibilityLabel="First day"
            keyboardType="numbers-and-punctuation"
            style={input}
          />
          <TextInput
            value={to}
            onChangeText={setTo}
            placeholder="Last day (leave empty for one day)"
            accessibilityLabel="Last day"
            keyboardType="numbers-and-punctuation"
            style={input}
          />
          <Pressable
            accessibilityRole="button"
            onPress={() => void count()}
            style={[css.button, { backgroundColor: theme.colors.brand }]}
          >
            <Text style={css.buttonText}>Work it out</Text>
          </Pressable>
          {result ? (
            <Text
              accessibilityLiveRegion="polite"
              style={{ color: theme.colors.text, fontWeight: '600' }}
            >
              {typeof result === 'string'
                ? result
                : `${result.summary}${result.note_needed ? ' Keep a sick note.' : ''}`}
            </Text>
          ) : null}
          {result && typeof result !== 'string' && result.enough && result.days > 0 ? (
            <>
              <TextInput
                value={reason}
                onChangeText={setReason}
                placeholder="Note for your manager (optional)"
                accessibilityLabel="Note for your manager"
                maxLength={500}
                style={input}
              />
              <Pressable
                accessibilityRole="button"
                onPress={() => void ask()}
                style={[css.button, { backgroundColor: theme.colors.brand }]}
              >
                <Text style={css.buttonText}>Ask for this leave</Text>
              </Pressable>
            </>
          ) : null}
          {sent ? (
            <Text
              accessibilityLiveRegion="polite"
              style={{ color: theme.colors.text, fontWeight: '600' }}
            >
              {sent}
            </Text>
          ) : null}
        </View>
      ) : null}
      {requests.length ? (
        <View style={card}>
          <Text style={[css.heading, { color: theme.colors.text }]}>My leave</Text>
          {requests.map((r) => (
            <View key={r.id} style={css.requestRow}>
              <Text style={{ color: theme.colors.text, flex: 1 }}>
                {r.type?.name}: {shortDate(r.from)}
                {r.to !== r.from ? ` – ${shortDate(r.to)}` : ''} · {num(r.days)} days{'\n'}
                <Text style={{ fontWeight: '700' }}>{statusText[r.status]}</Text>
              </Text>
              {r.can_cancel ? (
                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel={`Cancel leave from ${shortDate(r.from)}`}
                  onPress={() => void cancel(r.id)}
                  style={[css.chip, { borderColor: theme.colors.border }]}
                >
                  <Text style={{ color: theme.colors.text }}>Cancel</Text>
                </Pressable>
              ) : null}
            </View>
          ))}
        </View>
      ) : null}
      {data?.holidays.length ? (
        <View style={card}>
          <Text style={[css.heading, { color: theme.colors.text }]}>Days off coming up</Text>
          {data.holidays.map((h) => (
            <Text key={h.date} style={{ color: theme.colors.text }}>
              {shortDate(h.date)} · {h.name}
            </Text>
          ))}
        </View>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 8 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  big: { fontSize: 32, fontWeight: '800', fontVariant: ['tabular-nums'] },
  heading: { fontSize: 16, fontWeight: '700' },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 48, paddingHorizontal: 12, fontSize: 16 },
  chip: {
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 12,
    minHeight: 40,
    justifyContent: 'center',
  },
  requestRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  button: { minHeight: 52, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 17 },
});
