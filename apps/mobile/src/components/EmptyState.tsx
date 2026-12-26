import { StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import type { Theme } from '@uwh/design-tokens';

/**
 * A friendly empty screen (Sprint 53F): an icon in the brand colour, one line on what
 * this place is for and, where it helps, what to do next. Replaces a lone grey sentence.
 */
export function EmptyState({
  icon,
  title,
  text,
  theme,
  good = false,
}: {
  icon: keyof typeof Ionicons.glyphMap;
  title: string;
  text?: string;
  theme: Theme;
  /** An empty list that is good news ("nothing waiting"), shown in the success colour. */
  good?: boolean;
}) {
  const tint = good ? theme.colors.success : theme.colors.brand;
  return (
    <View
      style={[
        styles.box,
        { borderColor: theme.colors.border, backgroundColor: theme.colors.surface },
      ]}
      accessible
      accessibilityLabel={text ? `${title}. ${text}` : title}
    >
      <View style={[styles.icon, { backgroundColor: `${tint}1a` }]}>
        <Ionicons name={icon} size={30} color={tint} />
      </View>
      <Text style={[styles.title, { color: theme.colors.text }]}>{title}</Text>
      {text ? <Text style={[styles.text, { color: theme.colors.textMuted }]}>{text}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  box: {
    borderWidth: 1,
    borderStyle: 'dashed',
    borderRadius: 14,
    padding: 24,
    alignItems: 'center',
    gap: 8,
  },
  icon: { width: 60, height: 60, borderRadius: 30, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 16, fontWeight: '700', textAlign: 'center' },
  text: { fontSize: 14, textAlign: 'center', lineHeight: 20 },
});
