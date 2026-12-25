import { Tabs } from 'expo-router';
import Ionicons from '@expo/vector-icons/Ionicons';
import { t } from '@uwh/i18n';
import { resolveTheme } from '@/lib/theme';
import { useMode } from '@/lib/useMode';
import { useOutboxSync } from '@/lib/sync';
import { useWaiting } from '@/lib/waiting';

type IconName = keyof typeof Ionicons.glyphMap;

const tabs: { name: string; title: string; icon: IconName; iconOn: IconName }[] = [
  { name: 'index', title: t('nav.myWork'), icon: 'checkbox-outline', iconOn: 'checkbox' },
  { name: 'inbox', title: 'Inbox', icon: 'mail-outline', iconOn: 'mail' },
  {
    name: 'approvals',
    title: 'Approvals',
    icon: 'shield-checkmark-outline',
    iconOn: 'shield-checkmark',
  },
  { name: 'schedule', title: 'Schedule', icon: 'calendar-outline', iconOn: 'calendar' },
  { name: 'more', title: 'More', icon: 'menu-outline', iconOn: 'menu' },
];

/**
 * The phone's bottom bar (Sprint 20A): the places field staff go most, each
 * with an icon, and a count on Approvals when something waits for them.
 */
export default function TabsLayout() {
  const theme = resolveTheme(undefined, useMode().mode);
  const waiting = useWaiting();
  useOutboxSync(); // sends what was done with no signal, wherever the person is in the app
  return (
    <Tabs
      screenOptions={{
        headerStyle: { backgroundColor: '#0A1424' },
        headerTintColor: theme.colors.brandContrast,
        tabBarActiveTintColor: theme.colors.brand,
        tabBarInactiveTintColor: theme.colors.textMuted,
        tabBarStyle: { backgroundColor: theme.colors.surface, borderTopColor: theme.colors.border },
        tabBarLabelStyle: { fontSize: 11, fontWeight: '600' },
        sceneStyle: { backgroundColor: theme.colors.background },
      }}
    >
      {tabs.map((tab) => (
        <Tabs.Screen
          key={tab.name}
          name={tab.name}
          options={{
            title: tab.title,
            tabBarAccessibilityLabel:
              tab.name === 'approvals' && waiting > 0
                ? `${tab.title}, ${waiting} waiting`
                : tab.title,
            tabBarBadge: tab.name === 'approvals' && waiting > 0 ? waiting : undefined,
            tabBarIcon: ({ focused, size }) => (
              <Ionicons
                name={focused ? tab.iconOn : tab.icon}
                size={size}
                color={focused ? theme.colors.brand : theme.colors.textMuted}
              />
            ),
          }}
        />
      ))}
    </Tabs>
  );
}
