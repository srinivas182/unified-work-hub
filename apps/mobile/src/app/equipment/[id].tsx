import { useCallback, useState } from 'react';
import { Summary } from '@/components/Summary';
import { Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import {
  KeyboardAvoidingView,
  Modal,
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
  assetDetail,
  km,
  readingOf,
  report,
  standingWords,
  startReading,
  type AssetDetail,
} from '@/lib/assets';
import { sendTrip, waitingTrips, type TripDraft } from '@/lib/offline';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const stateColor = { overdue: '#b91c1c', due: '#92400e', ok: '#047857' } as const;
type SheetKind = null | 'trip' | 'reading' | 'fault';

/** One asset on the phone (Sprint 41C): papers, what's due, and log a trip, a reading or a fault. */
export default function AssetScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const theme = resolveTheme(undefined, useMode().mode);
  const c = theme.colors;
  const [a, setA] = useState<AssetDetail | null>(null);
  const [waiting, setWaiting] = useState<TripDraft[]>([]);
  const [sheet, setSheet] = useState<SheetKind>(null);
  const [notice, setNotice] = useState<string>();
  const load = useCallback(async () => {
    const host = await session.workspaceHost();
    if (!host || !id) return;
    const found = await assetDetail(clientFor(host), id);
    if (found) setA(found);
    setWaiting(await waitingTrips(id));
  }, [id]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );
  if (!a)
    return (
      <View style={[css.page, { backgroundColor: c.background, flex: 1 }]}>
        <Stack.Screen options={{ title: 'Equipment' }} />
        <Text style={{ color: c.textMuted }}>Loading…</Text>
      </View>
    );
  const vehicle = a.kind === 'vehicle' && a.meter_unit === 'km';
  const odometer = startReading(a.meter_reading, waiting);
  const due = [
    ...a.papers.map((p) => ({
      key: p.key,
      state: p.state,
      words: standingWords(
        {
          name: p.label,
          state: p.state,
          due_on: p.expires_on,
          due_meter: null,
          left_days: p.left_days,
          left_meter: null,
          paper: true,
        },
        null,
      ),
    })),
    ...a.plans.map((p) => ({ key: p.id, state: p.state, words: standingWords(p, a.meter_unit) })),
  ];

  function closed(message?: string) {
    setSheet(null);
    setNotice(message);
    void load();
  }

  return (
    <ScrollView style={{ backgroundColor: c.background }} contentContainerStyle={css.page}>
      <Summary subject="asset" id={id} theme={theme} />
      <Stack.Screen options={{ title: a.tag }} />
      <Text style={[css.title, { color: c.text }]}>{a.name}</Text>
      <Text style={{ color: c.textMuted }}>
        {a.tag}
        {a.registration && !a.name.includes(a.registration) ? ` · ${a.registration}` : ''}
        {a.holder ? ` · with ${a.holder}` : ''}
      </Text>
      {odometer !== null ? (
        <View style={[css.meter, { backgroundColor: c.surface, borderColor: c.border }]}>
          <Text style={{ color: c.textMuted }}>
            {a.meter_unit === 'km' ? 'Odometer' : 'Hour meter'}
          </Text>
          <Text style={{ color: c.text, fontSize: 26, fontWeight: '700' }}>
            {km(odometer, a.meter_unit)}
          </Text>
          {waiting.length > 0 ? (
            <Text style={{ color: c.warning, fontSize: 13 }}>
              {waiting.length === 1 ? '1 trip waits' : `${waiting.length} trips wait`} for signal on
              this phone
            </Text>
          ) : null}
        </View>
      ) : null}
      {notice ? (
        <Text accessibilityRole="alert" style={{ color: c.success, fontWeight: '600' }}>
          {notice}
        </Text>
      ) : null}

      {a.can_report ? (
        <View style={css.actions}>
          {vehicle ? (
            <Action
              icon="navigate-outline"
              label="Log a trip"
              primary
              onPress={() => setSheet('trip')}
              c={c}
            />
          ) : null}
          {a.meter_unit ? (
            <Action
              icon="speedometer-outline"
              label="Reading"
              onPress={() => setSheet('reading')}
              c={c}
            />
          ) : null}
          <Action
            icon="warning-outline"
            label="Report a fault"
            onPress={() => setSheet('fault')}
            c={c}
          />
        </View>
      ) : null}

      {due.length > 0 ? <Text style={[css.heading, { color: c.text }]}>Coming up</Text> : null}
      {due.map((d) => (
        <View key={d.key} style={[css.row, { backgroundColor: c.surface, borderColor: c.border }]}>
          <View style={[css.dot, { backgroundColor: stateColor[d.state] }]} />
          <Text style={{ color: c.text, flex: 1 }}>{d.words}</Text>
        </View>
      ))}

      {sheet === 'trip' ? (
        <TripSheet asset={a} start={odometer} c={c} onClose={closed} />
      ) : sheet ? (
        <ReportSheet asset={a} kind={sheet} c={c} onClose={closed} />
      ) : null}
    </ScrollView>
  );
}

type Colors = ReturnType<typeof resolveTheme>['colors'];

function Action({
  icon,
  label,
  primary,
  onPress,
  c,
}: {
  icon: keyof typeof Ionicons.glyphMap;
  label: string;
  primary?: boolean;
  onPress: () => void;
  c: Colors;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      style={[
        css.action,
        primary
          ? { backgroundColor: c.brand, borderColor: c.brand }
          : { backgroundColor: c.surface, borderColor: c.border },
      ]}
    >
      <Ionicons name={icon} size={22} color={primary ? c.brandContrast : c.text} />
      <Text style={{ color: primary ? c.brandContrast : c.text, fontWeight: '700' }}>{label}</Text>
    </Pressable>
  );
}

function Sheet({
  title,
  c,
  onClose,
  children,
}: {
  title: string;
  c: Colors;
  onClose: () => void;
  children: React.ReactNode;
}) {
  return (
    <Modal animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={{ flex: 1, backgroundColor: c.background }}
      >
        <ScrollView contentContainerStyle={css.sheet} keyboardShouldPersistTaps="handled">
          <View style={{ flexDirection: 'row', alignItems: 'center' }}>
            <Text style={[css.title, { color: c.text, flex: 1 }]}>{title}</Text>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Close"
              onPress={onClose}
              hitSlop={12}
            >
              <Ionicons name="close" size={26} color={c.text} />
            </Pressable>
          </View>
          {children}
        </ScrollView>
      </KeyboardAvoidingView>
    </Modal>
  );
}

function Input({
  label,
  c,
  ...props
}: React.ComponentProps<typeof TextInput> & { label: string; c: Colors }) {
  return (
    <View style={{ gap: 4 }}>
      <Text style={{ color: c.text, fontWeight: '600' }}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={c.textMuted}
        style={[css.input, { borderColor: c.border, color: c.text, backgroundColor: c.surface }]}
        {...props}
      />
    </View>
  );
}

function TripSheet({
  asset,
  start,
  c,
  onClose,
}: {
  asset: AssetDetail;
  start: number | null;
  c: Colors;
  onClose: (message?: string) => void;
}) {
  const [purpose, setPurpose] = useState<'business' | 'private'>('business');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [reason, setReason] = useState('');
  const [startText, setStartText] = useState(start !== null ? String(start) : '');
  const [endText, setEndText] = useState('');
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);
  const s = readingOf(startText);
  const e = readingOf(endText);
  const distance = s !== null && e !== null && e > s ? e - s : null;

  async function save() {
    if (from.trim().length < 2 || to.trim().length < 2)
      return setError('Say where from and where to.');
    if (e === null) return setError('Type the odometer at the end.');
    if (s !== null && e <= s)
      return setError('The odometer at the end must be more than at the start.');
    const host = await session.workspaceHost();
    if (!host) return;
    setBusy(true);
    const r = await sendTrip(clientFor(host), asset.id, asset.name, {
      trip_on: new Date().toISOString().slice(0, 10),
      from_place: from.trim(),
      to_place: to.trim(),
      purpose,
      reason: purpose === 'business' && reason.trim() ? reason.trim() : null,
      odometer_start: s,
      odometer_end: e,
    });
    setBusy(false);
    if (r.error) return setError(r.error);
    onClose(
      r.queued
        ? 'No signal: the trip is saved on this phone and will be sent when you’re back online.'
        : `Trip logged: ${km(distance ?? 0, 'km')}.`,
    );
  }

  return (
    <Sheet title="Log a trip" c={c} onClose={() => onClose()}>
      <View style={css.toggle}>
        {(['business', 'private'] as const).map((p) => (
          <Pressable
            key={p}
            accessibilityRole="radio"
            accessibilityState={{ selected: purpose === p }}
            onPress={() => setPurpose(p)}
            style={[
              css.toggleOption,
              {
                borderColor: purpose === p ? c.brand : c.border,
                backgroundColor: purpose === p ? `${c.brand}1A` : c.surface,
              },
            ]}
          >
            <Text style={{ color: c.text, fontWeight: purpose === p ? '700' : '400' }}>
              {p === 'business' ? 'Work' : 'Private'}
            </Text>
          </Pressable>
        ))}
      </View>
      <Input label="From" c={c} value={from} onChangeText={setFrom} placeholder="Soweto office" />
      <Input label="To" c={c} value={to} onChangeText={setTo} placeholder="Client site, Midrand" />
      {purpose === 'business' ? (
        <Input
          label="Why (for SARS)"
          c={c}
          value={reason}
          onChangeText={setReason}
          placeholder="Network install for Mokoena Attorneys"
        />
      ) : null}
      <View style={{ flexDirection: 'row', gap: 10 }}>
        <View style={{ flex: 1 }}>
          <Input
            label="Odometer at the start"
            c={c}
            keyboardType="number-pad"
            value={startText}
            onChangeText={setStartText}
          />
        </View>
        <View style={{ flex: 1 }}>
          <Input
            label="Odometer at the end"
            c={c}
            keyboardType="number-pad"
            value={endText}
            onChangeText={setEndText}
            autoFocus={false}
          />
        </View>
      </View>
      <Text style={{ color: c.textMuted, minHeight: 20 }}>
        {distance !== null ? `${km(distance, 'km')} trip` : ' '}
      </Text>
      {error ? (
        <Text accessibilityRole="alert" style={{ color: c.danger }}>
          {error}
        </Text>
      ) : null}
      <Pressable
        accessibilityRole="button"
        disabled={busy}
        onPress={() => void save()}
        style={[css.save, { backgroundColor: c.brand, opacity: busy ? 0.6 : 1 }]}
      >
        <Text style={{ color: c.brandContrast, fontWeight: '700', fontSize: 16 }}>Log trip</Text>
      </Pressable>
    </Sheet>
  );
}

function ReportSheet({
  asset,
  kind,
  c,
  onClose,
}: {
  asset: AssetDetail;
  kind: 'reading' | 'fault';
  c: Colors;
  onClose: (message?: string) => void;
}) {
  const [text, setText] = useState('');
  const [error, setError] = useState<string>();
  async function save() {
    const host = await session.workspaceHost();
    if (!host) return;
    const reading = readingOf(text);
    if (kind === 'reading' && reading === null) return setError('Type the reading in numbers.');
    if (kind === 'fault' && text.trim().length < 3) return setError('Say what’s wrong.');
    const problem = await report(
      clientFor(host),
      asset.id,
      kind === 'reading' ? { reading: reading ?? 0 } : { fault: text.trim() },
    );
    if (problem) return setError(problem);
    onClose(kind === 'reading' ? 'Reading saved.' : 'Fault reported. A repair job was made.');
  }
  return (
    <Sheet
      title={
        kind === 'reading'
          ? asset.meter_unit === 'km'
            ? 'Odometer reading'
            : 'Hour meter reading'
          : 'Report a fault'
      }
      c={c}
      onClose={() => onClose()}
    >
      {kind === 'reading' ? (
        <Input
          label="Reading now"
          c={c}
          keyboardType="number-pad"
          value={text}
          onChangeText={setText}
          placeholder={asset.meter_reading !== null ? km(asset.meter_reading) : undefined}
        />
      ) : (
        <Input
          label="What’s wrong?"
          c={c}
          value={text}
          onChangeText={setText}
          multiline
          placeholder="Aircon blowing warm air"
          style={[
            css.input,
            css.multi,
            { borderColor: c.border, color: c.text, backgroundColor: c.surface },
          ]}
        />
      )}
      {error ? (
        <Text accessibilityRole="alert" style={{ color: c.danger }}>
          {error}
        </Text>
      ) : null}
      <Pressable
        accessibilityRole="button"
        onPress={() => void save()}
        style={[css.save, { backgroundColor: c.brand }]}
      >
        <Text style={{ color: c.brandContrast, fontWeight: '700', fontSize: 16 }}>
          {kind === 'reading' ? 'Save reading' : 'Report'}
        </Text>
      </Pressable>
    </Sheet>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 10 },
  title: { fontSize: 22, fontWeight: '700' },
  heading: { fontSize: 18, fontWeight: '700', marginTop: 8 },
  meter: { borderWidth: 1, borderRadius: 12, padding: 14, gap: 2 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  action: {
    flexGrow: 1,
    flexBasis: '30%',
    minHeight: 64,
    borderWidth: 1,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
    padding: 8,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    borderWidth: 1,
    borderRadius: 10,
    padding: 12,
  },
  dot: { width: 10, height: 10, borderRadius: 5 },
  sheet: { padding: 20, paddingTop: 56, gap: 12 },
  toggle: { flexDirection: 'row', gap: 8 },
  toggleOption: {
    flex: 1,
    minHeight: 48,
    borderWidth: 1,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  input: { minHeight: 48, borderWidth: 1, borderRadius: 10, paddingHorizontal: 12, fontSize: 16 },
  multi: { minHeight: 96, paddingTop: 12, textAlignVertical: 'top' },
  save: {
    minHeight: 52,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 4,
  },
});
