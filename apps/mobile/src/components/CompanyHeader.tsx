import { Image, StyleSheet, Text, View } from 'react-native';
import type { CompanyBranding } from '@/lib/branding';
import type { Theme } from '@uwh/design-tokens';

/** Company logo (or initial on the brand colour) and name. Clients see the company, not us. */
export function CompanyHeader({
  company,
  fallbackName,
  theme,
}: {
  company: CompanyBranding | null;
  fallbackName: string;
  theme: Theme;
}) {
  return (
    <View style={css.row} accessibilityRole="header">
      {company?.logo_url ? (
        <Image
          source={{ uri: company.logo_url }}
          style={css.logo}
          resizeMode="contain"
          accessibilityIgnoresInvertColors
        />
      ) : (
        <View style={[css.initial, { backgroundColor: theme.colors.brand }]}>
          <Text style={[css.initialText, { color: theme.colors.brandContrast }]}>
            {(company?.name ?? fallbackName).charAt(0).toUpperCase()}
          </Text>
        </View>
      )}
      <Text style={[css.name, { color: theme.colors.text }]}>{company?.name ?? fallbackName}</Text>
    </View>
  );
}

const css = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  logo: { height: 36, width: 120 },
  initial: {
    width: 36,
    height: 36,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  initialText: { fontSize: 18, fontWeight: '700' },
  name: { fontSize: 18, fontWeight: '700' },
});
