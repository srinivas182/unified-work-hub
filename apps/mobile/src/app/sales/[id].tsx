import { useCallback, useEffect, useState } from 'react';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import { Alert, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import {
  logNote,
  moveDeal,
  myDeals,
  rands,
  tidyNote,
  type MyDeal,
  type StageOption,
  type Tidied,
} from '@/lib/sales';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const kindLabel: Record<Tidied['kind'], string> = {
  call: 'Call',
  visit: 'Visit',
  meeting: 'Meeting',
  note: 'Note',
};

/**
 * One deal on the phone (Sprint 21E): move it with one tap, and log a visit
 * by talking into the keyboard's microphone. AI tidies the note and suggests
 * the next step and stage; the person checks and saves.
 */
export default function DealScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const [deal, setDeal] = useState<MyDeal>();
  const [stages, setStages] = useState<StageOption[]>([]);
  const [text, setText] = useState('');
  const [draft, setDraft] = useState<Tidied>();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  const client = useCallback(async () => {
    const host = await session.workspaceHost();
    return host ? clientFor(host) : null;
  }, []);

  const load = useCallback(async () => {
    const api = await client();
    if (!api) return;
    const mine = await myDeals(api);
    const d = mine.deals.find((x) => x.id === id);
    setDeal(d);
    setStages(d ? (mine.stages[d.company_id] ?? []) : []);
  }, [client, id]);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);

  async function move(stage: StageOption) {
    const api = await client();
    if (!api || !deal) return;
    const go = async (reason?: string) => {
      setBusy(true);
      const error = await moveDeal(api, deal, stage, reason);
      setBusy(false);
      if (error) return setMessage(error);
      if (stage.kind !== 'open') {
        router.back();
        return;
      }
      setMessage(`Moved to ${stage.name}.`);
      await load();
    };
    if (stage.kind === 'lost' && typeof Alert.prompt === 'function') {
      // iPhone asks for the reason; Android closes it without one (add it on the web).
      Alert.prompt('Why was it lost?', 'Optional', (reason) => void go(reason));
    } else {
      await go();
    }
  }

  async function tidy() {
    const api = await client();
    if (!api || text.trim().length < 2) return;
    setBusy(true);
    setDraft(await tidyNote(api, text, stages));
    setBusy(false);
  }

  async function save() {
    const api = await client();
    if (!api || !deal?.client || !draft) return;
    setBusy(true);
    const error = await logNote(api, deal.client.id, draft);
    const stage = stages.find((s) => s.id === draft.stage_id && s.id !== deal.stage_id);
    if (!error && stage) await moveDeal(api, deal, stage);
    setBusy(false);
    if (error) return setMessage(error);
    setText('');
    setDraft(undefined);
    setMessage(stage ? `Saved, and moved to ${stage.name}.` : 'Saved on the client’s timeline.');
    await load();
  }

  if (!deal) {
    return (
      <View style={[css.page, { backgroundColor: theme.colors.background }]}>
        <Stack.Screen options={{ title: 'Deal' }} />
        <Text style={{ color: theme.colors.textMuted }}>
          This deal is closed or isn’t yours any more.
        </Text>
      </View>
    );
  }
  const chip = (on: boolean) => [
    css.chip,
    {
      borderColor: on ? theme.colors.brand : theme.colors.border,
      backgroundColor: on ? theme.colors.brand : theme.colors.surface,
    },
  ];

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: deal.title }} />
      <View
        style={[
          css.card,
          { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
        ]}
      >
        <Text style={[css.value, { color: theme.colors.text }]}>{rands(deal.value_minor)}</Text>
        {deal.client ? (
          <Text style={{ color: theme.colors.textMuted }}>{deal.client.name}</Text>
        ) : null}
        {deal.stuck ? (
          <Text style={{ color: theme.colors.warning, fontWeight: '700' }}>
            ▲ Nothing has happened for {deal.days_quiet} days
          </Text>
        ) : null}
      </View>

      <Text style={[css.heading, { color: theme.colors.text }]}>Move to</Text>
      <View style={css.chips}>
        {stages.map((s) => (
          <Pressable
            key={s.id}
            accessibilityRole="button"
            accessibilityState={{ selected: s.id === deal.stage_id }}
            disabled={busy || s.id === deal.stage_id}
            onPress={() => void move(s)}
            style={chip(s.id === deal.stage_id)}
          >
            <Text
              style={{
                color:
                  s.id === deal.stage_id
                    ? theme.colors.brandContrast
                    : s.kind === 'won'
                      ? theme.colors.success
                      : s.kind === 'lost'
                        ? theme.colors.danger
                        : theme.colors.text,
                fontWeight: '600',
              }}
            >
              {s.kind === 'won' ? '✓ ' : s.kind === 'lost' ? '✕ ' : ''}
              {s.name}
            </Text>
          </Pressable>
        ))}
      </View>

      <Text style={[css.heading, { color: theme.colors.text }]}>Log a visit or call</Text>
      {deal.client ? (
        <>
          <View style={css.hint}>
            <Ionicons name="mic-outline" size={18} color={theme.colors.brand} />
            <Text style={{ color: theme.colors.textMuted, flex: 1 }}>
              Tap the microphone on your keyboard and say what happened.
            </Text>
          </View>
          <TextInput
            accessibilityLabel="What happened"
            multiline
            value={text}
            onChangeText={setText}
            placeholder="Went to the clinic, they want the quote by Friday…"
            placeholderTextColor={theme.colors.textMuted}
            style={[
              css.input,
              {
                borderColor: theme.colors.border,
                color: theme.colors.text,
                backgroundColor: theme.colors.surface,
              },
            ]}
          />
          {!draft ? (
            <Pressable
              accessibilityRole="button"
              disabled={busy || text.trim().length < 2}
              onPress={() => void tidy()}
              style={[
                css.button,
                {
                  backgroundColor: theme.colors.brand,
                  opacity: busy || text.trim().length < 2 ? 0.5 : 1,
                },
              ]}
            >
              <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>
                Tidy it up
              </Text>
            </Pressable>
          ) : (
            <View
              style={[
                css.card,
                { backgroundColor: theme.colors.surface, borderColor: theme.colors.brand },
              ]}
            >
              <Text style={{ color: theme.colors.textMuted, fontSize: 12 }}>
                {draft.from_ai ? 'Tidied by AI. Check it, then save.' : 'Check it, then save.'}
              </Text>
              <View style={css.chips}>
                {(Object.keys(kindLabel) as Tidied['kind'][]).map((k) => (
                  <Pressable
                    key={k}
                    accessibilityRole="button"
                    accessibilityState={{ selected: draft.kind === k }}
                    onPress={() => setDraft({ ...draft, kind: k })}
                    style={chip(draft.kind === k)}
                  >
                    <Text
                      style={{
                        color: draft.kind === k ? theme.colors.brandContrast : theme.colors.text,
                      }}
                    >
                      {kindLabel[k]}
                    </Text>
                  </Pressable>
                ))}
              </View>
              <TextInput
                accessibilityLabel="Note"
                multiline
                value={draft.body}
                onChangeText={(body) => setDraft({ ...draft, body })}
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
              {draft.next_step ? (
                <Text style={{ color: theme.colors.text }}>Next: {draft.next_step}</Text>
              ) : null}
              {draft.stage_id && draft.stage_id !== deal.stage_id ? (
                <Text style={{ color: theme.colors.brand, fontWeight: '600' }}>
                  Also moves it to {stages.find((s) => s.id === draft.stage_id)?.name}
                </Text>
              ) : null}
              <Pressable
                accessibilityRole="button"
                disabled={busy}
                onPress={() => void save()}
                style={[css.button, { backgroundColor: theme.colors.brand }]}
              >
                <Text style={{ color: theme.colors.brandContrast, fontWeight: '700' }}>Save</Text>
              </Pressable>
            </View>
          )}
        </>
      ) : (
        <Text style={{ color: theme.colors.textMuted }}>
          Link this deal to a client on the web to log visits here.
        </Text>
      )}
      {message ? (
        <Text accessibilityLiveRegion="polite" style={{ color: theme.colors.text }}>
          {message}
        </Text>
      ) : null}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  card: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 6 },
  value: { fontSize: 24, fontWeight: '700' },
  heading: { fontSize: 16, fontWeight: '700', marginTop: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 10 },
  hint: { flexDirection: 'row', gap: 8, alignItems: 'center' },
  input: {
    borderWidth: 1,
    borderRadius: 10,
    minHeight: 96,
    padding: 10,
    textAlignVertical: 'top',
    fontSize: 15,
  },
  button: { borderRadius: 10, minHeight: 48, alignItems: 'center', justifyContent: 'center' },
});
