import {
  BadgeCheck,
  Briefcase,
  Building2,
  CalendarDays,
  ClipboardList,
  Contact,
  FileText,
  Receipt,
  ShoppingCart,
  GanttChart,
  Clock3,
  Headset,
  IdCard,
  Palmtree,
  Home,
  Inbox,
  KeyRound,
  Lightbulb,
  ListTodo,
  Lock,
  type LucideIcon,
  Mail,
  MessageCircle,
  Palette,
  Plug,
  Repeat,
  Route,
  ScrollText,
  ShieldCheck,
  Shuffle,
  SlidersHorizontal,
  Sunrise,
  Timer,
  TrendingUp,
  Users,
  Wand2,
  Workflow,
} from 'lucide-react';
import { t } from '@uwh/i18n';

/** One menu item; `permission` hides it from people who can't use it (ADR-0020). */
export interface NavItem {
  to: string;
  label: string;
  icon: LucideIcon;
  permission?: string;
  /** Words people might type in the quick bar to find it. */
  keywords?: string;
}

export interface NavGroup {
  key: string;
  label: string;
  items: NavItem[];
  /** Folded away until opened (settings people rarely need). */
  folded?: boolean;
}

/**
 * The menu, grouped by what people are doing: their work, decisions, people,
 * automation and settings (Sprint 20A). Order inside a group is by how often
 * it's used.
 */
export const navGroups: NavGroup[] = [
  {
    key: 'work',
    label: 'Work',
    items: [
      { to: '/', label: 'Home', icon: Home, keywords: 'dashboard overview' },
      { to: '/my-work', label: t('nav.myWork'), icon: ListTodo, keywords: 'tasks today mine' },
      { to: '/jobs', label: 'Jobs', icon: Briefcase, keywords: 'tickets projects board' },
      {
        to: '/projects',
        label: 'Projects',
        icon: GanttChart,
        permission: 'work.job.view',
        keywords: 'project timeline gantt plan schedule depends critical path baseline milestone',
      },
      {
        to: '/time',
        label: 'Timesheet',
        icon: Clock3,
        permission: 'time.entry.log',
        keywords: 'time timesheet hours timer clock billable week log',
      },
      {
        to: '/desk',
        label: 'Service desk',
        icon: Headset,
        permission: 'work.job.view',
        keywords: 'tickets support help desk service client problems time target reply fix',
      },
      {
        to: '/inbox',
        label: t('nav.inbox'),
        icon: Inbox,
        permission: 'inbox.conversation.view',
        keywords: 'email whatsapp messages',
      },
      { to: '/chat', label: 'Chat', icon: MessageCircle, permission: 'chat.message.send' },
      {
        to: '/calendar',
        label: 'Calendar',
        icon: CalendarDays,
        permission: 'calendar.event.view',
        keywords: 'schedule visits meetings',
      },
    ],
  },
  {
    key: 'decide',
    label: 'Decide',
    items: [
      { to: '/approvals', label: t('nav.approvals'), icon: BadgeCheck, keywords: 'approve quote' },
      {
        to: '/triage',
        label: 'Requests to sort',
        icon: Shuffle,
        permission: 'routing.request.sort',
        keywords: 'triage unsorted',
      },
    ],
  },
  {
    key: 'people',
    label: 'People and clients',
    items: [
      {
        to: '/clients',
        label: 'Clients',
        icon: Contact,
        permission: 'clients.client.view',
        keywords: 'customers contacts',
      },
      {
        to: '/sales',
        label: 'Sales',
        icon: TrendingUp,
        permission: 'sales.deal.view',
        keywords: 'deals pipeline leads forecast won lost',
      },
      {
        to: '/quotes',
        label: 'Quotes',
        icon: FileText,
        permission: 'billing.quote.view',
        keywords: 'quote estimate proposal vat price',
      },
      {
        to: '/invoices',
        label: 'Invoices',
        icon: Receipt,
        permission: 'billing.quote.view',
        keywords: 'invoice tax invoice credit note vat summary sars',
      },
      {
        to: '/purchases',
        label: 'Purchases',
        icon: ShoppingCart,
        permission: 'purchasing.request.create',
        keywords: 'buy purchase request purchase order po supplier goods received delivery',
      },
      {
        to: '/leave',
        label: 'Leave',
        icon: Palmtree,
        keywords: 'leave holiday annual sick family parental maternity balance days off time off',
      },
      {
        to: '/staff',
        label: 'Staff',
        icon: IdCard,
        keywords: 'staff records onboarding new starter new hire leaving offboarding hr employee',
      },
      {
        to: '/settings/people',
        label: 'People',
        icon: Users,
        permission: 'identity.person.view',
        keywords: 'staff team invite',
      },
      { to: '/settings/companies', label: 'Companies', icon: Building2, keywords: 'branding logo' },
    ],
  },
  {
    key: 'automate',
    label: 'Automate',
    items: [
      {
        to: '/workflows',
        label: 'Workflows',
        icon: Workflow,
        permission: 'workflows.workflow.view',
        keywords: 'automation builder rules',
      },
      {
        to: '/settings/approvals',
        label: 'Who approves what',
        icon: ShieldCheck,
        permission: 'approvals.rule.manage',
        keywords: 'approval rules limits',
      },
      {
        to: '/settings/time-targets',
        label: 'Time targets',
        icon: Timer,
        permission: 'targets.rule.manage',
        keywords: 'deadlines response',
      },
      {
        to: '/settings/routing',
        label: 'Sending requests',
        icon: Route,
        permission: 'routing.rule.manage',
        keywords: 'routing rules',
      },
      {
        to: '/settings/recurring',
        label: 'Repeating jobs',
        icon: Repeat,
        permission: 'work.job.create',
        keywords: 'recurring monthly weekly checklist template',
      },
      {
        to: '/settings/leave',
        label: 'Leave set-up',
        icon: Palmtree,
        permission: 'leave.settings.manage',
        keywords: 'leave types working week public holidays company days off bcea',
      },
      {
        to: '/settings/job-forms',
        label: 'Job forms',
        icon: ClipboardList,
        permission: 'work.type.manage',
        keywords: 'fields statuses types',
      },
      {
        to: '/settings/templates',
        label: 'Document templates',
        icon: FileText,
        permission: 'documents.template.manage',
        keywords: 'quote invoice letter',
      },
      { to: '/settings/morning-summary', label: 'Morning summary', icon: Sunrise },
      {
        to: '/setup',
        label: 'Set up a company',
        icon: Wand2,
        permission: 'setup.company.run',
        keywords: 'industry pack describe',
      },
    ],
  },
  {
    key: 'settings',
    label: 'Settings',
    folded: true,
    items: [
      {
        to: '/settings/roles',
        label: 'Roles',
        icon: KeyRound,
        permission: 'identity.person.view',
        keywords: 'permissions access',
      },
      {
        to: '/settings/integrations',
        label: 'Integrations',
        icon: Plug,
        permission: 'integrations.connection.view',
        keywords:
          'connect payments paystack payfast ozow yoco email smtp gmail outlook whatsapp keys',
      },
      {
        to: '/settings/billing',
        label: 'Quote and invoice details',
        icon: FileText,
        permission: 'billing.settings.manage',
        keywords: 'vat number registration address terms numbering prefix',
      },
      {
        to: '/settings/purchasing',
        label: 'Purchasing settings',
        icon: ShoppingCart,
        permission: 'purchasing.settings.manage',
        keywords: 'purchase order terms deliver approval limit',
      },
      {
        to: '/settings/inbox',
        label: 'Inbox settings',
        icon: Mail,
        permission: 'inbox.mailbox.manage',
        keywords: 'mailbox whatsapp connect',
      },
      {
        to: '/settings/audit',
        label: 'Audit log',
        icon: ScrollText,
        permission: 'audit.event.view',
        keywords: 'history changes',
      },
      { to: '/settings/security', label: 'Security', icon: Lock, keywords: 'two-step password' },
      {
        to: '/settings/preferences',
        label: 'Your preferences',
        icon: SlidersHorizontal,
        keywords: 'dark light theme language',
      },
      { to: '/design', label: 'Design system', icon: Palette },
    ],
  },
];

export const ideasItem: NavItem = {
  to: '/ideas',
  label: 'Ideas and issues',
  icon: Lightbulb,
  keywords: 'feedback suggest report',
};

/** Every item, for the quick bar and pins. */
export const allNavItems: NavItem[] = [...navGroups.flatMap((g) => g.items), ideasItem];

/** The phone's bottom bar: the four places people go most, then "More". */
export const tabPaths = ['/', '/my-work', '/jobs', '/inbox'] as const;

const PINS = 'uwh.nav.pins';
const FOLDS = 'uwh.nav.folds';
const RAIL = 'uwh.nav.rail';

function read<T>(key: string, fallback: T): T {
  try {
    const raw = window.localStorage.getItem(key);
    return raw === null ? fallback : (JSON.parse(raw) as T);
  } catch {
    return fallback;
  }
}

function write(key: string, value: unknown): void {
  try {
    window.localStorage.setItem(key, JSON.stringify(value));
  } catch {
    // Private browsing: kept until the page reloads.
  }
}

/** Pinned items show at the top of the menu (kept in this browser). */
export const pins = {
  read: (): string[] => read<string[]>(PINS, []),
  toggle(to: string): string[] {
    const now = pins.read();
    const next = now.includes(to) ? now.filter((p) => p !== to) : [...now, to].slice(-6);
    write(PINS, next);
    return next;
  },
};

/** Which groups are open, by key; groups marked `folded` start closed. */
export const folds = {
  read: (): Record<string, boolean> =>
    read<Record<string, boolean>>(
      FOLDS,
      Object.fromEntries(navGroups.map((g) => [g.key, !g.folded])),
    ),
  write: (value: Record<string, boolean>) => write(FOLDS, value),
};

/** Icons-only menu, for people who want more room. */
export const rail = {
  read: (): boolean => read<boolean>(RAIL, false),
  write: (value: boolean) => write(RAIL, value),
};
