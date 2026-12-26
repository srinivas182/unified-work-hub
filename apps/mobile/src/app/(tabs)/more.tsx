import { router, useFocusEffect, type Href } from 'expo-router';
import { useCallback, useState } from 'react';
import Ionicons from '@expo/vector-icons/Ionicons';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { clientFor, session } from '@/lib/api';
import { signOut } from '@/lib/auth';
import { menuAccess } from '@/lib/modules';
import { forgetPush } from '@/lib/push';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';

type IconName = keyof typeof Ionicons.glyphMap;

const groups: {
  title: string;
  items: {
    label: string;
    hint: string;
    icon: IconName;
    to: Href;
    module?: string;
    /** Hidden without it (Sprint 53G), like the web menu. */
    permission?: string;
  }[];
}[] = [
  {
    title: 'Work',
    items: [
      { label: 'Chat', hint: 'Messages with your team', icon: 'chatbubbles-outline', to: '/chat' },
      {
        label: 'My deals',
        hint: 'Move a deal, log a visit by voice',
        icon: 'trending-up-outline',
        to: '/sales',
        module: 'sales',
        permission: 'sales.deal.view',
      },
      {
        label: 'Purchases',
        hint: 'Ask to buy something with a photo',
        icon: 'cart-outline',
        to: '/purchases',
        module: 'purchasing',
        permission: 'purchasing.request.create',
      },
      {
        label: 'Checks',
        hint: 'Safety and hygiene checks that are due, also with no signal',
        icon: 'shield-checkmark-outline',
        to: '/compliance',
        module: 'compliance',
        permission: 'compliance.check.do',
      },
      {
        label: 'Expenses',
        hint: 'Claim from a photo of the slip, or kilometres in your car',
        icon: 'wallet-outline',
        to: '/expenses',
        module: 'expenses',
        permission: 'expenses.claim.create',
      },
      {
        label: 'Timesheet',
        hint: 'Start a timer on a job, add time you forgot',
        icon: 'time-outline',
        to: '/time',
        module: 'time',
        permission: 'time.entry.log',
      },
      {
        label: 'My run',
        hint: 'Today’s stops in order, proof at each one, also with no signal',
        icon: 'car-outline',
        to: '/run',
        module: 'delivery',
      },
      {
        label: 'Properties',
        hint: 'Ingoing and outgoing inspections, also with no signal',
        icon: 'business-outline',
        to: '/properties',
        module: 'property',
        permission: 'property.inspections.do',
      },
      {
        label: 'My visits',
        hint: 'Today’s site visits, the job card and the client’s signature, also with no signal',
        icon: 'location-outline',
        to: '/visits',
        module: 'field',
      },
      {
        label: 'Equipment',
        hint: 'Your van and tools; log a trip, scan a label',
        icon: 'construct-outline',
        to: '/equipment',
        module: 'assets',
      },
      {
        label: 'Key dates',
        hint: 'Court dates, filings and SARS deadlines on your jobs',
        icon: 'alarm-outline',
        to: '/key-dates',
      },
      {
        label: 'My payslips',
        hint: 'Your pay and tax, and the PDF for a loan or a lease',
        icon: 'receipt-outline',
        to: '/payslips',
        module: 'payroll',
      },
      {
        label: 'Leave',
        hint: 'What you have left, how many days some dates take',
        icon: 'sunny-outline',
        to: '/leave',
        module: 'leave',
      },
    ],
  },
  {
    title: 'You',
    items: [
      {
        label: 'My Buddy',
        hint: 'Ask anything, or ask it to do something. It asks before changing anything',
        icon: 'sparkles-outline',
        to: '/buddy',
      },
      {
        label: 'Ideas and issues',
        hint: 'Suggest an idea, report a problem, light or dark',
        icon: 'bulb-outline',
        to: '/ideas',
      },
      {
        label: 'Two-step sign-in',
        hint: 'Keep your account safe',
        icon: 'lock-closed-outline',
        to: '/two-factor-setup',
      },
    ],
  },
];

/** Everything that isn't in the bottom bar, grouped, with icons (Sprint 20A). */
export default function MoreScreen() {
  const theme = resolveTheme(undefined, useMode().mode);
  const [access, setAccess] = useState<{ off: string[]; perms: string[] | null }>({
    off: [],
    perms: null,
  });
  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const host = await session.workspaceHost();
        if (host) setAccess(await menuAccess(clientFor(host)));
      })();
    }, []),
  );

  async function onSignOut() {
    const host = await session.workspaceHost();
    if (host) {
      await forgetPush(clientFor(host));
      await signOut(clientFor(host), session);
    }
    router.replace('/sign-in');
  }

  return (
    <ScrollView
      style={{ backgroundColor: theme.colors.background }}
      contentContainerStyle={css.screen}
    >
      {groups
        .map((group) => ({
          ...group,
          items: group.items.filter(
            (i) =>
              (!i.module || !access.off.includes(i.module)) &&
              (!i.permission || access.perms === null || access.perms.includes(i.permission)),
          ),
        }))
        .map((g) => (
          <View key={g.title} style={css.group}>
            <Text style={[css.groupTitle, { color: theme.colors.textMuted }]}>
              {g.title.toUpperCase()}
            </Text>
            <View
              style={[
                css.card,
                { backgroundColor: theme.colors.surface, borderColor: theme.colors.border },
              ]}
            >
              {g.items.map((item, i) => (
                <Pressable
                  key={item.label}
                  accessibilityRole="button"
                  accessibilityHint={item.hint}
                  onPress={() => router.push(item.to)}
                  style={[
                    css.row,
                    i > 0 ? { borderTopWidth: 1, borderTopColor: theme.colors.border } : null,
                  ]}
                >
                  <View style={[css.icon, { backgroundColor: theme.colors.background }]}>
                    <Ionicons name={item.icon} size={20} color={theme.colors.brand} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={[css.label, { color: theme.colors.text }]}>{item.label}</Text>
                    <Text style={{ color: theme.colors.textMuted, fontSize: 13 }}>{item.hint}</Text>
                  </View>
                  <Ionicons name="chevron-forward" size={18} color={theme.colors.textMuted} />
                </Pressable>
              ))}
            </View>
          </View>
        ))}
      <Pressable
        accessibilityRole="button"
        onPress={() => void onSignOut()}
        style={[css.signOut, { borderColor: theme.colors.border }]}
      >
        <Ionicons name="log-out-outline" size={20} color={theme.colors.danger} />
        <Text style={{ color: theme.colors.danger, fontWeight: '700', fontSize: 16 }}>
          Sign out
        </Text>
      </Pressable>
    </ScrollView>
  );
}

const css = StyleSheet.create({
  screen: { padding: 16, gap: 20 },
  group: { gap: 8 },
  groupTitle: { fontSize: 12, fontWeight: '700', letterSpacing: 0.8, paddingHorizontal: 4 },
  card: { borderWidth: 1, borderRadius: 14, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, minHeight: 56 },
  icon: { width: 36, height: 36, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  label: { fontSize: 16, fontWeight: '600' },
  signOut: {
    flexDirection: 'row',
    gap: 8,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderRadius: 12,
    minHeight: 48,
  },
});
