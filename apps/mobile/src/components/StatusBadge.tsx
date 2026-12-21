import { StyleSheet, Text, View } from 'react-native';
import { palette, radius } from '@uwh/design-tokens';

export type Status = 'on_track' | 'at_risk' | 'escalated' | 'done';

const styles: Record<Status, { label: string; icon: string; bg: string; fg: string }> = {
  on_track: { label: 'On track', icon: '●', bg: palette.green[100], fg: palette.green[700] },
  at_risk: { label: 'At risk', icon: '▲', bg: palette.amber[100], fg: palette.amber[700] },
  escalated: { label: 'Escalated', icon: '!', bg: palette.red[100], fg: palette.red[700] },
  done: { label: 'Done', icon: '✓', bg: palette.slate[100], fg: palette.slate[500] },
};

/** Status combines colour, icon and label, matching the web design system. */
export function StatusBadge({ status }: { status: Status }) {
  const s = styles[status];
  return (
    <View accessibilityRole="text" style={[css.badge, { backgroundColor: s.bg }]}>
      <Text style={[css.text, { color: s.fg }]}>
        {s.icon} {s.label}
      </Text>
    </View>
  );
}

const css = StyleSheet.create({
  badge: {
    alignSelf: 'flex-start',
    borderRadius: radius.full,
    paddingHorizontal: 10,
    paddingVertical: 4,
  },
  text: { fontSize: 12, fontWeight: '600' },
});
