import { Text, View } from 'react-native';

const colours = [
  '#0F766E',
  '#7C3AED',
  '#B45309',
  '#2563EB',
  '#BE185D',
  '#15803D',
  '#9333EA',
  '#C2410C',
];

/** Up to two initials: "Lerato Nkosi" → "LN". */
export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  return (
    (parts[0]![0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1]![0] ?? '') : '')
  ).toUpperCase();
}

/** The same person always gets the same colour (matches the web app). */
export function avatarColour(name: string): string {
  let h = 0;
  for (const c of name) h = (h * 31 + c.charCodeAt(0)) >>> 0;
  return colours[h % colours.length]!;
}

export function Avatar({ name, size = 32 }: { name: string | null; size?: number }) {
  return (
    <View
      accessibilityRole="image"
      accessibilityLabel={name ?? 'Nobody yet'}
      style={{
        width: size,
        height: size,
        borderRadius: size / 2,
        backgroundColor: name ? avatarColour(name) : '#94A3B8',
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Text style={{ color: '#FFFFFF', fontWeight: '700', fontSize: size * 0.38 }}>
        {name ? initials(name) : '–'}
      </Text>
    </View>
  );
}

/** Priority colours: the left edge of a job card. */
export const priorityColour: Record<string, string> = {
  urgent: '#DC2626',
  high: '#F59E0B',
  normal: '#CBD5E1',
  low: '#7DD3FC',
};
