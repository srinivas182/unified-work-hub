import { useEffect, useState } from 'react';
import { Stack, router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { Message, PrimaryButton } from '@/components/Form';
import { expenseCompany } from '@/lib/expenses';
import { checksOffline, saveCheck, type CheckDraft, type DueCheck } from '@/lib/offline';
import { checkPasses } from '@/lib/compliance';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

/** Doing a check on the phone (Sprint 44A): big Yes / No buttons, a photo, works with no signal. */
export default function DoCheckScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const [check, setCheck] = useState<DueCheck | null>(null);
  const [answers, setAnswers] = useState<CheckDraft['answers']>({});
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string>();

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return;
      const api = clientFor(host);
      const company = await expenseCompany(api, 'compliance');
      if (company)
        setCheck((await checksOffline(api, company.id)).checks.find((c) => c.id === id) ?? null);
    })();
  }, [id]);

  const set = (key: string, patch: Partial<CheckDraft['answers'][string]>) =>
    setAnswers((a) => ({
      ...a,
      [key]: { answer: null, note: null, photo: null, ...a[key], ...patch },
    }));

  async function photo(key: string) {
    if (!(await ImagePicker.requestCameraPermissionsAsync()).granted) {
      setMessage('Allow the camera in your phone’s settings.');
      return;
    }
    const picked = await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.5 });
    const a = picked.canceled ? undefined : picked.assets[0];
    if (a)
      set(key, {
        photo: { uri: a.uri, name: a.fileName ?? 'photo.jpg', type: a.mimeType ?? 'image/jpeg' },
      });
  }

  async function send() {
    const host = await session.workspaceHost();
    if (!check || !host) return;
    setBusy(true);
    const r = await saveCheck(clientFor(host), check, { answers });
    setBusy(false);
    if (r.error) return setMessage(r.error);
    router.replace('/compliance');
  }

  if (!check) return <Stack.Screen options={{ title: 'Check' }} />;
  const failing = check.items.filter(
    (i) => checkPasses(i, answers[i.key]?.answer ?? null) === false,
  ).length;
  const pill = (on: boolean, colour: string) => [
    css.pill,
    {
      borderColor: on ? colour : theme.colors.border,
      backgroundColor: on ? colour : theme.colors.surface,
    },
  ];

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: check.name }} />
      {check.place ? <Text style={{ color: theme.colors.textMuted }}>{check.place}</Text> : null}
      {check.items.map((item, n) => {
        const a = answers[item.key];
        const ok = checkPasses(item, a?.answer ?? null);
        return (
          <View
            key={item.key}
            style={[
              css.item,
              {
                backgroundColor: theme.colors.surface,
                borderColor: ok === false ? theme.colors.warning : theme.colors.border,
              },
            ]}
          >
            <Text style={{ color: theme.colors.text, fontWeight: '600' }}>
              {n + 1}. {item.label}
            </Text>
            {item.type === 'yes_no' ? (
              <View style={css.row}>
                {(['yes', 'no', 'na'] as const).map((v) => (
                  <Pressable
                    key={v}
                    accessibilityRole="radio"
                    accessibilityState={{ selected: a?.answer === v }}
                    onPress={() => set(item.key, { answer: v })}
                    style={pill(
                      a?.answer === v,
                      v === 'yes'
                        ? theme.colors.success
                        : v === 'no'
                          ? theme.colors.warning
                          : theme.colors.textMuted,
                    )}
                  >
                    <Text
                      style={{
                        color: a?.answer === v ? '#fff' : theme.colors.text,
                        fontWeight: '700',
                      }}
                    >
                      {v === 'yes' ? 'Yes' : v === 'no' ? 'No' : 'N/A'}
                    </Text>
                  </Pressable>
                ))}
              </View>
            ) : (
              <TextInput
                accessibilityLabel={item.label}
                keyboardType={item.type === 'number' ? 'decimal-pad' : 'default'}
                value={a?.answer == null ? '' : String(a.answer)}
                onChangeText={(t) =>
                  set(item.key, { answer: item.type === 'number' ? t.replace(',', '.') : t })
                }
                placeholder={
                  item.type === 'number' && (item.min != null || item.max != null)
                    ? `${item.min ?? ''} to ${item.max ?? ''} ${item.unit ?? ''}`
                    : undefined
                }
                style={[css.input, { borderColor: theme.colors.border, color: theme.colors.text }]}
              />
            )}
            {ok === false ? (
              <TextInput
                accessibilityLabel={`What's wrong: ${item.label}`}
                placeholder="What’s wrong?"
                value={a?.note ?? ''}
                onChangeText={(t) => set(item.key, { note: t })}
                style={[css.input, { borderColor: theme.colors.warning, color: theme.colors.text }]}
              />
            ) : null}
            <Pressable
              accessibilityRole="button"
              onPress={() => void photo(item.key)}
              style={css.row}
            >
              <Ionicons
                name={a?.photo ? 'checkmark-circle' : 'camera-outline'}
                size={18}
                color={a?.photo ? theme.colors.success : theme.colors.brand}
              />
              <Text style={{ color: theme.colors.brand }}>
                {a?.photo ? 'Photo added' : item.photo ? 'Photo needed' : 'Add a photo'}
              </Text>
            </Pressable>
          </View>
        );
      })}
      {failing > 0 ? (
        <Text style={{ color: theme.colors.text }}>
          {failing === 1 ? '1 thing needs fixing.' : `${failing} things need fixing.`} A job goes to{' '}
          {check.owner ?? 'the owner'} for each.
        </Text>
      ) : null}
      <Message text={message} />
      <PrimaryButton title="Done" busy={busy} onPress={() => void send()} />
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 12 },
  item: { borderWidth: 1, borderRadius: 12, padding: 12, gap: 10 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  pill: {
    borderWidth: 1,
    borderRadius: 10,
    minHeight: 48,
    minWidth: 72,
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: { borderWidth: 1, borderRadius: 10, minHeight: 48, paddingHorizontal: 12, fontSize: 16 },
});
