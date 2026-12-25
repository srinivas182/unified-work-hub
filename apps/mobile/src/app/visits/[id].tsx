import { useCallback, useState } from 'react';
import { Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import {
  KeyboardAvoidingView,
  Linking,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { JobCardForm } from '@/components/JobCardForm';
import { clientFor, session } from '@/lib/api';
import {
  clock,
  myVisits,
  stepWords,
  todayIso,
  visitCard,
  type Card,
  type CardDraft,
  type MyVisit,
  type VisitStatus,
} from '@/lib/field';
import { sendReport, sendStep, waitingForVisit, type VisitStep } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const after: Record<VisitStep, VisitStatus> = {
  on_the_way: 'on_the_way',
  arrived: 'on_site',
  done: 'done',
  not_done: 'not_done',
};

/**
 * One visit on the phone (Sprint 42B): the next step as one big button (on my way, I'm here, the job
 * card, finish), navigate and call, and "Couldn't do it" with a reason. Steps and the job card are sent
 * now or kept on the phone until there's signal.
 */
export default function VisitScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const c = theme.colors;
  const [v, setV] = useState<MyVisit | null>(null);
  const [card, setCard] = useState<Card | null>(null);
  const [sent, setSent] = useState(false);
  const [filling, setFilling] = useState(false);
  const [why, setWhy] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string>();
  const [error, setError] = useState<string>();

  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (!host || !id) return;
    const api = clientFor(host);
    const [today, tomorrow, cardData, waiting] = await Promise.all([
      myVisits(api, todayIso()),
      myVisits(api, todayIso(1)),
      visitCard(api, id),
      waitingForVisit(id),
    ]);
    const found = [...(today ?? []), ...(tomorrow ?? [])].find((x) => x.id === id) ?? null;
    if (found) {
      const last = waiting.steps[waiting.steps.length - 1];
      setV(last ? { ...found, status: after[last] } : found);
    }
    if (cardData) {
      setCard(cardData.card);
      setSent(cardData.report !== null || waiting.report);
    } else setSent(waiting.report);
  }, [id]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  async function step(s: VisitStep, outcome: string | null = null) {
    if (!v) return;
    const host = await session.workspaceHost();
    if (!host) return;
    setBusy(true);
    setError(undefined);
    const r = await sendStep(clientFor(host), v.id, v.job?.reference ?? 'the visit', s, outcome);
    setBusy(false);
    if (r.error) return setError(r.error);
    setV({ ...v, status: after[s] });
    setNotice(
      r.queued ? 'No signal: saved on this phone, it’s sent when you’re back online.' : undefined,
    );
  }
  async function send(d: CardDraft) {
    if (!v) return;
    const host = await session.workspaceHost();
    if (!host) return;
    setBusy(true);
    setError(undefined);
    const r = await sendReport(clientFor(host), v.id, v.job?.reference ?? 'the visit', d);
    setBusy(false);
    if (r.error) return setError(r.error);
    setSent(true);
    setFilling(false);
    setNotice(
      r.queued
        ? 'No signal: the job card and photos are saved on this phone and sent when you’re back online.'
        : 'Job card sent.',
    );
  }

  if (!v)
    return (
      <View style={[css.page, { flex: 1, backgroundColor: c.background }]}>
        <Stack.Screen options={{ title: 'Visit' }} />
        <Text style={{ color: c.textMuted }}>Loading…</Text>
      </View>
    );
  const open = v.status !== 'done' && v.status !== 'not_done';
  const primary: { label: string; icon: keyof typeof Ionicons.glyphMap; run: () => void } | null =
    v.status === 'planned'
      ? { label: 'On my way', icon: 'car-outline', run: () => void step('on_the_way') }
      : v.status === 'on_the_way'
        ? { label: 'I’m here', icon: 'location-outline', run: () => void step('arrived') }
        : v.status === 'on_site' && !sent && card
          ? {
              label: `Fill in the ${card.name.toLowerCase()}`,
              icon: 'clipboard-outline',
              run: () => setFilling(true),
            }
          : v.status === 'on_site'
            ? {
                label: 'Finish the visit',
                icon: 'checkmark-circle-outline',
                run: () => void step('done'),
              }
            : null;

  return (
    <ScrollView style={{ backgroundColor: c.background }} contentContainerStyle={css.page}>
      <Stack.Screen options={{ title: v.job?.reference ?? 'Visit' }} />
      <Text style={[css.title, { color: c.text }]}>{v.job?.title}</Text>
      <Text style={{ color: c.textMuted }}>
        {v.starts_at ? `${clock(v.starts_at)} · ` : ''}
        {v.minutes >= 60 ? `${v.minutes / 60} h` : `${v.minutes} min`} · {stepWords[v.status]}
      </Text>
      {v.address ? <Text style={{ color: c.text, fontSize: 16 }}>{v.address}</Text> : null}
      {v.contact_name ? <Text style={{ color: c.text }}>Ask for {v.contact_name}</Text> : null}
      {v.notes ? (
        <View style={[css.note, { backgroundColor: c.surface, borderColor: c.border }]}>
          <Ionicons name="information-circle-outline" size={18} color={c.textMuted} />
          <Text style={{ color: c.text, flex: 1 }}>{v.notes}</Text>
        </View>
      ) : null}
      {open ? (
        <View style={css.row}>
          {v.maps_url ? (
            <Pressable
              accessibilityRole="link"
              onPress={() => void Linking.openURL(v.maps_url!)}
              style={[css.small, { borderColor: c.border }]}
            >
              <Ionicons name="navigate-outline" size={18} color={c.text} />
              <Text style={{ color: c.text, fontWeight: '600' }}>Navigate</Text>
            </Pressable>
          ) : null}
          {v.contact_phone ? (
            <Pressable
              accessibilityRole="link"
              onPress={() =>
                void Linking.openURL(`tel:${v.contact_phone!.replace(/[^+0-9]/g, '')}`)
              }
              style={[css.small, { borderColor: c.border }]}
            >
              <Ionicons name="call-outline" size={18} color={c.text} />
              <Text style={{ color: c.text, fontWeight: '600' }}>Call</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      {notice ? <Text style={{ color: c.success, fontWeight: '600' }}>{notice}</Text> : null}
      {error ? (
        <Text accessibilityRole="alert" style={{ color: c.danger }}>
          {error}
        </Text>
      ) : null}
      {sent && open ? (
        <Text style={{ color: c.success }}>
          ✓ Job card {notice?.startsWith('No signal') ? 'saved' : 'sent'}
        </Text>
      ) : null}
      {primary ? (
        <Pressable
          accessibilityRole="button"
          disabled={busy}
          onPress={primary.run}
          style={[css.primary, { backgroundColor: c.brand, opacity: busy ? 0.6 : 1 }]}
        >
          <Ionicons name={primary.icon} size={24} color={c.brandContrast} />
          <Text style={{ color: c.brandContrast, fontWeight: '700', fontSize: 18 }}>
            {primary.label}
          </Text>
        </Pressable>
      ) : null}
      {open && v.status !== 'planned' ? (
        <Pressable
          accessibilityRole="button"
          onPress={() => setWhy('')}
          style={[css.secondary, { borderColor: c.border }]}
        >
          <Text style={{ color: c.text, fontWeight: '600' }}>Couldn’t do it</Text>
        </Pressable>
      ) : null}
      {!open ? (
        <Text
          style={{
            color: v.status === 'done' ? c.success : c.danger,
            fontWeight: '700',
            fontSize: 16,
          }}
        >
          {v.status === 'done' ? 'Visit finished. Well done.' : 'Marked as couldn’t be done.'}
        </Text>
      ) : null}

      <Modal
        visible={filling && card !== null}
        animationType="slide"
        onRequestClose={() => setFilling(false)}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={{ flex: 1, backgroundColor: c.background }}
        >
          <ScrollView contentContainerStyle={css.sheet} keyboardShouldPersistTaps="handled">
            <View style={css.row}>
              <Text style={[css.title, { color: c.text, flex: 1 }]}>{card?.name}</Text>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Close"
                onPress={() => setFilling(false)}
                hitSlop={12}
              >
                <Ionicons name="close" size={26} color={c.text} />
              </Pressable>
            </View>
            {card ? (
              <JobCardForm card={card} theme={theme} busy={busy} onSend={(d) => void send(d)} />
            ) : null}
          </ScrollView>
        </KeyboardAvoidingView>
      </Modal>

      <Modal visible={why !== null} animationType="slide" onRequestClose={() => setWhy(null)}>
        <View style={[css.sheet, { flex: 1, backgroundColor: c.background }]}>
          <Text style={[css.title, { color: c.text }]}>Why couldn’t it be done?</Text>
          <TextInput
            accessibilityLabel="Why"
            value={why ?? ''}
            onChangeText={setWhy}
            multiline
            placeholder="Nobody home; the part wasn’t in stock…"
            placeholderTextColor={c.textMuted}
            style={[
              css.input,
              { borderColor: c.border, color: c.text, backgroundColor: c.surface },
            ]}
          />
          <Pressable
            accessibilityRole="button"
            onPress={() => {
              if ((why ?? '').trim().length < 3) return;
              const reason = (why ?? '').trim();
              setWhy(null);
              void step('not_done', reason);
            }}
            style={[css.primary, { backgroundColor: c.brand }]}
          >
            <Text style={{ color: c.brandContrast, fontWeight: '700', fontSize: 16 }}>Save</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            onPress={() => setWhy(null)}
            style={[css.secondary, { borderColor: c.border }]}
          >
            <Text style={{ color: c.text, fontWeight: '600' }}>Cancel</Text>
          </Pressable>
        </View>
      </Modal>
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  sheet: { padding: 20, paddingTop: 56, gap: 14 },
  title: { fontSize: 22, fontWeight: '700' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  note: { flexDirection: 'row', gap: 8, borderWidth: 1, borderRadius: 10, padding: 12 },
  small: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    minHeight: 44,
    paddingHorizontal: 14,
    borderWidth: 1,
    borderRadius: 10,
  },
  primary: {
    flexDirection: 'row',
    gap: 10,
    minHeight: 60,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 8,
  },
  secondary: {
    minHeight: 48,
    borderRadius: 12,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: {
    minHeight: 120,
    borderWidth: 1,
    borderRadius: 10,
    padding: 12,
    fontSize: 16,
    textAlignVertical: 'top',
  },
});
