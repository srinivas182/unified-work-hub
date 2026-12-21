import type { ComponentProps } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { resolveTheme } from '@/lib/theme';

const theme = resolveTheme();

export function Field({
  label,
  error,
  ...props
}: ComponentProps<typeof TextInput> & { label: string; error?: string | undefined }) {
  return (
    <View style={css.field}>
      <Text style={css.label}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={theme.colors.textMuted}
        style={[css.input, error ? { borderColor: theme.colors.danger } : null]}
        {...props}
      />
      {error ? (
        <Text accessibilityRole="alert" style={css.error}>
          {error}
        </Text>
      ) : null}
    </View>
  );
}

export function PrimaryButton({
  title,
  busy,
  onPress,
}: {
  title: string;
  busy?: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ busy: busy ?? false, disabled: busy ?? false }}
      disabled={busy}
      onPress={onPress}
      style={({ pressed }) => [css.button, { opacity: pressed || busy ? 0.7 : 1 }]}
    >
      {busy ? (
        <ActivityIndicator color={theme.colors.brandContrast} />
      ) : (
        <Text style={css.buttonText}>{title}</Text>
      )}
    </Pressable>
  );
}

export function Message({ text }: { text?: string | undefined }) {
  if (!text) return null;
  return (
    <Text accessibilityRole="alert" style={css.message}>
      {text}
    </Text>
  );
}

export const screen = StyleSheet.create({
  root: { flex: 1, padding: 20, gap: 16, backgroundColor: theme.colors.background },
  title: { fontSize: 22, fontWeight: '700', color: theme.colors.text },
  intro: { fontSize: 15, lineHeight: 22, color: theme.colors.textMuted },
});

const css = StyleSheet.create({
  field: { gap: 6 },
  label: { fontSize: 14, fontWeight: '600', color: theme.colors.text },
  input: {
    minHeight: 48,
    borderWidth: 1,
    borderRadius: 10,
    borderColor: theme.colors.border,
    backgroundColor: theme.colors.surface,
    paddingHorizontal: 12,
    fontSize: 16,
    color: theme.colors.text,
  },
  error: { fontSize: 13, fontWeight: '600', color: theme.colors.danger },
  button: {
    minHeight: 48,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: theme.colors.brand,
  },
  buttonText: { fontSize: 16, fontWeight: '700', color: theme.colors.brandContrast },
  message: {
    fontSize: 14,
    color: theme.colors.danger,
    backgroundColor: '#FEF2F2',
    padding: 10,
    borderRadius: 8,
  },
});
