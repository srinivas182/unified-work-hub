import { useEffect, useState } from 'react';
import { Stack, router } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { Image, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { clientFor, session } from '@/lib/api';
import { Field, Message, PrimaryButton } from '@/components/Form';
import {
  claim,
  expenseCompany,
  kmAmount,
  sendReceipt,
  settings as loadSettings,
  vatIn,
  type Receipt,
  type Settings,
} from '@/lib/expenses';
import { parseRand } from '@/lib/purchasing';
import { rands } from '@/lib/sales';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' });

/**
 * Claim an expense (Sprint 43C): photograph the slip, check what was read,
 * and send it to your manager. Or claim kilometres in your own car.
 */
export default function ClaimScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [company, setCompany] = useState<{ id: string; name: string } | null>(null);
  const [cfg, setCfg] = useState<Settings | null>(null);
  const [kind, setKind] = useState<'spend' | 'km'>('spend');
  const [receipt, setReceipt] = useState<(Receipt & { local: string }) | null>(null);
  const [date, setDate] = useState(today());
  const [merchant, setMerchant] = useState('');
  const [category, setCategory] = useState('');
  const [amount, setAmount] = useState('');
  const [vat, setVat] = useState<string | null>(null);
  const [km, setKm] = useState('');
  const [note, setNote] = useState('');
  const [noSlip, setNoSlip] = useState('');
  const [busy, setBusy] = useState<'photo' | 'send' | null>(null);
  const [message, setMessage] = useState<string>();
  const [duplicate, setDuplicate] = useState(false);

  useEffect(() => {
    void (async () => {
      const host = await session.workspaceHost();
      if (!host) return;
      const api = clientFor(host);
      const c = await expenseCompany(api);
      setCompany(c);
      if (c) setCfg(await loadSettings(api, c.id));
    })();
  }, []);

  const vatOk = cfg?.categories.find((c) => c.key === category)?.vat ?? true;
  const amountMinor = parseRand(amount);
  const shownVat = vat ?? (amountMinor ? (vatIn(amountMinor) / 100).toFixed(2) : '');
  const rate = cfg?.km_rate_minor ?? 495;

  async function snap(fromCamera: boolean) {
    if (!company) return;
    if (fromCamera && !(await ImagePicker.requestCameraPermissionsAsync()).granted) {
      setMessage('Allow the camera in your phone’s settings, or pick a photo instead.');
      return;
    }
    const picked = fromCamera
      ? await ImagePicker.launchCameraAsync({ mediaTypes: ['images'], quality: 0.6 })
      : await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.6 });
    const asset = picked.canceled ? undefined : picked.assets[0];
    if (!asset) return;
    setBusy('photo');
    const host = await session.workspaceHost();
    const r = host ? await sendReceipt(clientFor(host), company.id, asset) : null;
    setBusy(null);
    if (!r) {
      setMessage('The photo didn’t upload. Check your signal and try again.');
      return;
    }
    setReceipt({ ...r, local: asset.uri });
    const s = r.suggestion;
    if (s?.merchant) setMerchant(s.merchant);
    if (s?.spent_on && s.spent_on <= today()) setDate(s.spent_on);
    if (s?.category) setCategory(s.category);
    if (s?.amount_minor != null) setAmount((s.amount_minor / 100).toFixed(2));
    if (s?.vat_minor != null) setVat((s.vat_minor / 100).toFixed(2));
    setMessage(s ? 'Filled in from the slip. Check it before you send.' : undefined);
  }

  async function send(again = false) {
    const host = await session.workspaceHost();
    if (!company || !host) return;
    setBusy('send');
    const body =
      kind === 'km'
        ? {
            company_id: company.id,
            kind,
            spent_on: date,
            km: Number(km.replace(',', '.') || 0),
            description: note.trim() || null,
          }
        : {
            company_id: company.id,
            kind,
            spent_on: date,
            merchant: merchant.trim() || null,
            category,
            amount_minor: amountMinor ?? 0,
            vat_minor: vatOk ? (parseRand(shownVat) ?? 0) : 0,
            description: note.trim() || null,
            receipt: receipt?.receipt ?? null,
            receipt_name: receipt?.name ?? null,
            no_receipt_reason: receipt ? null : noSlip.trim() || null,
          };
    const result = await claim(clientFor(host), { ...body, confirm_duplicate: again });
    setBusy(null);
    if (result.ok) {
      router.replace('/expenses');
      return;
    }
    setDuplicate(result.duplicate);
    setMessage(result.message);
  }

  const chip = (on: boolean) => [
    css.chip,
    {
      borderColor: on ? theme.colors.brand : theme.colors.border,
      backgroundColor: on ? theme.colors.brand : theme.colors.surface,
    },
  ];
  const chipText = (on: boolean) => ({
    color: on ? theme.colors.brandContrast : theme.colors.text,
    fontWeight: on ? ('700' as const) : ('400' as const),
  });

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.page}
      keyboardShouldPersistTaps="handled"
    >
      <Stack.Screen options={{ title: 'Claim an expense' }} />
      <View style={css.wrap}>
        <Pressable
          accessibilityRole="tab"
          accessibilityState={{ selected: kind === 'spend' }}
          onPress={() => setKind('spend')}
          style={chip(kind === 'spend')}
        >
          <Text style={chipText(kind === 'spend')}>I paid for something</Text>
        </Pressable>
        <Pressable
          accessibilityRole="tab"
          accessibilityState={{ selected: kind === 'km' }}
          onPress={() => setKind('km')}
          style={chip(kind === 'km')}
        >
          <Text style={chipText(kind === 'km')}>I drove my car</Text>
        </Pressable>
      </View>

      {kind === 'spend' ? (
        receipt ? (
          <Image
            source={{ uri: receipt.local }}
            style={css.slip}
            accessibilityLabel="Photo of the slip"
          />
        ) : (
          <>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Take a photo of the slip"
              onPress={() => void snap(true)}
              disabled={!company || busy !== null}
              style={[
                css.camera,
                { borderColor: theme.colors.brand, backgroundColor: theme.colors.surface },
              ]}
            >
              <Ionicons name="camera-outline" size={40} color={theme.colors.brand} />
              <Text style={[css.cameraText, { color: theme.colors.brand }]}>
                {busy === 'photo' ? 'Reading the slip…' : 'Take a photo of the slip'}
              </Text>
              <Text style={{ color: theme.colors.textMuted, textAlign: 'center' }}>
                We read it and fill in the rest
              </Text>
            </Pressable>
            <Pressable
              accessibilityRole="button"
              onPress={() => void snap(false)}
              disabled={!company}
            >
              <Text style={{ color: theme.colors.brand, fontWeight: '600' }}>
                Pick a photo instead
              </Text>
            </Pressable>
          </>
        )
      ) : null}

      <Field label="When (YYYY-MM-DD)" value={date} onChangeText={setDate} maxLength={10} />
      {kind === 'spend' ? (
        <>
          <Field
            label="Where"
            value={merchant}
            onChangeText={setMerchant}
            placeholder="Engen Soweto"
            maxLength={120}
          />
          <Text style={{ color: theme.colors.text, fontWeight: '600' }}>What for</Text>
          <View style={css.wrap}>
            {(cfg?.categories ?? []).map((c) => (
              <Pressable
                key={c.key}
                accessibilityRole="radio"
                accessibilityState={{ selected: category === c.key }}
                onPress={() => setCategory(c.key)}
                style={chip(category === c.key)}
              >
                <Text style={chipText(category === c.key)}>{c.label}</Text>
              </Pressable>
            ))}
          </View>
          <Field
            label="Amount paid (R)"
            value={amount}
            onChangeText={setAmount}
            keyboardType="decimal-pad"
            placeholder="650.00"
          />
          {vatOk ? (
            <Field
              label="VAT on the slip (R)"
              value={shownVat}
              onChangeText={setVat}
              keyboardType="decimal-pad"
            />
          ) : (
            <Text style={{ color: theme.colors.textMuted }}>
              {category === 'fuel'
                ? 'Fuel has no VAT to claim back (it’s zero-rated).'
                : 'VAT on meals and entertainment can’t be claimed back.'}
            </Text>
          )}
          {!receipt ? (
            <Field
              label="No slip? Say why"
              value={noSlip}
              onChangeText={setNoSlip}
              maxLength={200}
            />
          ) : null}
        </>
      ) : (
        <>
          <Field
            label="Kilometres"
            value={km}
            onChangeText={setKm}
            keyboardType="decimal-pad"
            placeholder="42.5"
          />
          <Text style={{ color: theme.colors.text }}>
            At {rands(rate)} a kilometre: {rands(kmAmount(Number(km.replace(',', '.') || 0), rate))}
          </Text>
        </>
      )}
      <Field
        label={kind === 'km' ? 'Where you drove' : 'What it was for (optional)'}
        value={note}
        onChangeText={setNote}
        maxLength={300}
        placeholder={kind === 'km' ? 'Office to Randburg and back' : undefined}
      />
      <Message text={message} />
      {duplicate ? (
        <PrimaryButton
          title="Yes, claim it again"
          busy={busy === 'send'}
          onPress={() => void send(true)}
        />
      ) : (
        <PrimaryButton
          title="Send for approval"
          busy={busy === 'send'}
          onPress={() => void send()}
        />
      )}
    </ScrollView>
  );
}

const css = StyleSheet.create({
  page: { padding: 16, gap: 14 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    borderWidth: 1,
    borderRadius: 999,
    paddingHorizontal: 14,
    minHeight: 40,
    justifyContent: 'center',
  },
  camera: {
    borderWidth: 2,
    borderStyle: 'dashed',
    borderRadius: 16,
    padding: 24,
    alignItems: 'center',
    gap: 6,
  },
  cameraText: { fontSize: 18, fontWeight: '700' },
  slip: { width: '100%', height: 220, borderRadius: 12, resizeMode: 'contain' },
});
