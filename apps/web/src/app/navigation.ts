import {
  Trophy,
  Rocket,
  Flag,
  FileSpreadsheet,
  BadgeCheck,
  Blocks,
  Banknote,
  Boxes,
  Briefcase,
  Building,
  Building2,
  CalendarCheck,
  CalendarClock,
  CalendarDays,
  CarFront,
  ClipboardList,
  Copy,
  Clock3,
  Contact,
  FileSignature,
  FileText,
  GanttChart,
  HandCoins,
  Headset,
  Home,
  IdCard,
  Inbox,
  KeyRound,
  Landmark,
  Lightbulb,
  ListTodo,
  Lock,
  type LucideIcon,
  Mail,
  MapPin,
  MessageCircle,
  Palmtree,
  Plug,
  Code,
  Receipt,
  ReceiptText,
  Repeat,
  Route,
  ScrollText,
  ShieldCheck,
  ShoppingCart,
  Shuffle,
  SlidersHorizontal,
  Sunrise,
  Timer,
  TrendingUp,
  Truck,
  Users,
  Wallet,
  Wand2,
  Workflow,
  Settings,
  Wrench,
  Sparkles,
} from 'lucide-react';
import { t } from '@uwh/i18n';

/** One menu item; `permission` hides it from people who can't use it (ADR-0020). */
export interface NavItem {
  to: string;
  label: string;
  icon: LucideIcon;
  permission?: string;
  /** The optional module it belongs to; hidden when switched off everywhere (ADR-0065). */
  module?: string;
  /** Words people might type in the quick bar to find it. */
  keywords?: string;
  /** Needs the permission group-wide (owner or group roles), not in one company (Sprint 53G). */
  groupWide?: boolean;
  /** Only on a test server (2 Jan 2027). */
  testServer?: boolean;
}

export interface NavGroup {
  key: string;
  label: string;
  items: NavItem[];
  /** Folded away until opened (settings people rarely need). */
  folded?: boolean;
}

/**
 * The menu, grouped by what people are doing (Sprint 20A; shortened in 57B). Only Work is
 * open at first; a group opens itself when you're on one of its pages. Set-up pages live on
 * the one Settings page instead of the menu.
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
    key: 'operations',
    label: 'Day to day',
    folded: true,
    items: [
      {
        to: '/projects',
        label: 'Projects',
        icon: GanttChart,
        permission: 'work.job.view',
        keywords: 'project timeline gantt plan schedule depends critical path baseline milestone',
      },
      {
        to: '/time',
        module: 'time',
        label: 'Timesheet',
        icon: Clock3,
        permission: 'time.entry.log',
        keywords: 'time timesheet hours timer clock billable week log',
      },
      {
        to: '/desk',
        module: 'desk',
        label: 'Service desk',
        icon: Headset,
        permission: 'work.job.view',
        keywords: 'tickets support help desk service client problems time target reply fix',
      },
      {
        to: '/bookings',
        label: 'Bookings',
        icon: CalendarCheck,
        permission: 'bookings.booking.view',
        module: 'bookings',
        keywords: 'online booking appointments slots reservations calendar link clients book',
      },
      {
        to: '/visits',
        label: 'Visits',
        icon: MapPin,
        permission: 'field.visit.dispatch',
        module: 'field',
        keywords: 'field service dispatch technicians site visits schedule route call-out',
      },
      {
        to: '/dispatch',
        label: 'Dispatch',
        icon: Truck,
        permission: 'delivery.stops.dispatch',
        module: 'delivery',
        keywords: 'drivers deliveries collections loads routes proof of delivery',
      },
      {
        to: '/fleet',
        label: 'Fleet',
        icon: CarFront,
        permission: 'delivery.stops.dispatch',
        module: 'delivery',
        keywords: 'vehicles licence disc service roadworthy prdp drivers licence',
      },
      {
        to: '/properties',
        label: 'Properties',
        icon: Building,
        permission: 'property.inspections.do',
        module: 'property',
        keywords: 'units tenants leases owners inspections rentals',
      },
      {
        to: '/compliance',
        label: 'Compliance',
        icon: ShieldCheck,
        permission: 'compliance.check.do',
        module: 'compliance',
        keywords:
          'compliance checks inspections checklist safety fire first aid food hygiene temperature certificate licence coc audit ohs',
      },
      {
        to: '/key-dates',
        label: 'Key dates',
        icon: CalendarClock,
        keywords: 'deadlines court sars prescription filing tax due dates reminders',
      },
    ],
  },
  {
    key: 'clients',
    label: 'Clients and sales',
    folded: true,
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
        module: 'sales',
        label: 'Sales',
        icon: TrendingUp,
        permission: 'sales.deal.view',
        keywords: 'deals pipeline leads forecast won lost',
      },
      {
        to: '/quotes',
        module: 'billing',
        label: 'Quotes',
        icon: FileText,
        permission: 'billing.quote.view',
        keywords: 'quote estimate proposal vat price',
      },
      {
        to: '/invoices',
        module: 'billing',
        label: 'Invoices',
        icon: Receipt,
        permission: 'billing.quote.view',
        keywords: 'invoice tax invoice credit note vat summary sars',
      },
      {
        to: '/contracts',
        module: 'contracts',
        label: 'Contracts',
        icon: FileSignature,
        permission: 'contracts.contract.view',
        keywords: 'contract renewal lease subscription agreement notice expiry retainer insurance',
      },
    ],
  },
  {
    key: 'money',
    label: 'Money and stock',
    folded: true,
    items: [
      {
        to: '/purchases',
        module: 'purchasing',
        label: 'Purchases',
        icon: ShoppingCart,
        permission: 'purchasing.request.create',
        keywords: 'buy purchase request purchase order po supplier goods received delivery',
      },
      {
        to: '/to-pay',
        module: 'purchasing',
        label: 'To pay',
        icon: Banknote,
        permission: 'purchasing.payment.view',
        keywords:
          'pay suppliers bills owe owed what we owe bank batch bulk payment file eft remittance overdue',
      },
      {
        to: '/stock',
        module: 'stock',
        label: 'Stock',
        icon: Boxes,
        permission: 'stock.item.view',
        keywords: 'stock inventory parts items store van warehouse count reorder barcode',
      },
      {
        to: '/assets',
        module: 'assets',
        label: 'Equipment',
        icon: Wrench,
        permission: 'assets.asset.view',
        keywords:
          'assets equipment vehicles fleet bakkie generator maintenance service odometer licence disc roadworthy tools',
      },
      {
        to: '/expenses',
        module: 'expenses',
        label: 'Expenses',
        icon: HandCoins,
        permission: 'expenses.claim.create',
        keywords:
          'expense claim receipt slip reimbursement petrol fuel kilometres mileage travel pay back',
      },
      {
        to: '/accounting',
        module: 'accounting',
        label: 'Accounting',
        icon: Landmark,
        permission: 'accounting.books.view',
        keywords:
          'accounting books ledger chart of accounts journal trial balance month end close accountant',
      },
      {
        to: '/payroll',
        module: 'payroll',
        label: 'Payroll',
        icon: Wallet,
        permission: 'payroll.pay.manage',
        keywords: 'payroll salary wages pay paye uif sdl payslip tax employees irp5 emp201',
      },
    ],
  },
  {
    key: 'team',
    label: 'Team',
    folded: true,
    items: [
      {
        to: '/staff',
        module: 'staff',
        label: 'Staff',
        icon: IdCard,
        keywords: 'staff records onboarding new starter new hire leaving offboarding hr employee',
      },
      {
        to: '/leave',
        module: 'leave',
        label: 'Leave',
        icon: Palmtree,
        keywords: 'leave holiday annual sick family parental maternity balance days off time off',
      },
      {
        to: '/my-payslips',
        module: 'payroll',
        label: 'My payslips',
        icon: ReceiptText,
        keywords: 'my payslip salary slip pay slip tax pdf loan proof of income irp5',
      },
    ],
  },
];

/** The Settings page's sections (Sprint 57B): everything set up once, as cards. */
export const settingsGroups: NavGroup[] = [
  {
    key: 'business',
    label: 'Your business',
    items: [
      {
        to: '/settings/people',
        label: 'People',
        icon: Users,
        permission: 'identity.person.view',
        keywords: 'staff team invite',
      },
      {
        to: '/settings/roles',
        label: 'Roles',
        icon: KeyRound,
        permission: 'identity.person.view',
        keywords: 'permissions access',
      },
      { to: '/settings/companies', label: 'Companies', icon: Building2, keywords: 'branding logo' },
      {
        to: '/settings/modules',
        label: 'Modules',
        icon: Blocks,
        permission: 'organisation.company.view',
        keywords: 'modules features switch on off apps add-ons plug-ins leave staff desk sales',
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
        module: 'billing',
        label: 'Quote and invoice details',
        icon: FileText,
        permission: 'billing.settings.manage',
        keywords: 'vat number registration address terms numbering prefix',
      },
      {
        to: '/settings/purchasing',
        module: 'purchasing',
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
        to: '/settings/ai-credits',
        label: 'AI credits',
        icon: Sparkles,
        keywords: 'ai credits buddy assistant usage buy',
      },
      {
        to: '/settings/test-emails',
        label: 'Test emails',
        icon: Mail,
        permission: 'organisation.group.manage',
        groupWide: true,
        testServer: true,
        keywords: 'test invitation reset code sample',
      },
    ],
  },
  {
    key: 'flows',
    label: 'How work flows',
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
        to: '/settings/job-forms',
        label: 'Job forms',
        icon: ClipboardList,
        permission: 'work.type.manage',
        keywords: 'fields statuses types',
      },
      {
        to: '/settings/leave',
        module: 'leave',
        label: 'Leave set-up',
        icon: Palmtree,
        permission: 'leave.settings.manage',
        keywords: 'leave types working week public holidays company days off bcea',
      },
      {
        to: '/settings/templates',
        module: 'documents',
        label: 'Document templates',
        icon: FileText,
        permission: 'documents.template.manage',
        keywords: 'quote invoice letter',
      },
      { to: '/settings/morning-summary', label: 'Morning summary', icon: Sunrise },
    ],
  },
  {
    key: 'start',
    label: 'Getting started',
    items: [
      {
        to: '/setup',
        label: 'Set up a company',
        icon: Wand2,
        permission: 'setup.company.run',
        keywords: 'industry pack describe',
      },
      {
        to: '/settings/import',
        label: 'Bring your data in',
        icon: FileSpreadsheet,
        permission: 'identity.invitation.create',
        keywords: 'import spreadsheet csv excel staff clients jobs move over migrate upload invite',
      },
      {
        to: '/settings/copy-setup',
        label: 'Copy set-up',
        icon: Copy,
        permission: 'setup.company.run',
        groupWide: true,
        keywords: 'copy set-up setup staging production practice live export import move workspace',
      },
      {
        to: '/settings/go-live',
        label: 'Go live',
        icon: Rocket,
        permission: 'setup.company.run',
        groupWide: true,
        keywords: 'go live launch pilot ready checklist real work start',
      },
      {
        to: '/settings/starting-point',
        label: 'Starting point',
        icon: Flag,
        permission: 'setup.company.run',
        keywords: 'baseline pilot before after measure results starting point numbers',
      },
      {
        to: '/settings/pilot-results',
        label: 'Pilot results',
        icon: Trophy,
        permission: 'setup.company.run',
        keywords: 'pilot results report before after compare improvement pdf',
      },
    ],
  },
  {
    key: 'account',
    label: 'Your account',
    items: [
      {
        to: '/settings/plan',
        label: 'Your package',
        icon: Receipt,
        permission: 'organisation.group.manage',
        keywords:
          'package plan subscription billing pay card debit order invoice upgrade price trial',
      },
      {
        to: '/settings/credits',
        label: 'WhatsApp credit',
        icon: Wallet,
        permission: 'credits.wallet.view',
        keywords: 'whatsapp credit wallet top up balance broadcast cost messages meta statement',
      },
      { to: '/settings/security', label: 'Security', icon: Lock, keywords: 'two-step password' },
      {
        to: '/settings/preferences',
        label: 'Your preferences',
        icon: SlidersHorizontal,
        keywords: 'dark light theme language',
      },
      {
        to: '/settings/audit',
        label: 'Audit log',
        icon: ScrollText,
        permission: 'audit.event.view',
        keywords: 'history changes',
      },
      {
        to: '/settings/developers',
        module: 'developers',
        label: 'Developers',
        icon: Code,
        permission: 'developers.api.manage',
        keywords: 'api keys webhooks partner integration openapi token connect systems',
      },
    ],
  },
];

/** One plain line under each card on the Settings page. */
export const settingsAbout: Record<string, string> = {
  '/settings/people': 'Invite people and see who works where',
  '/settings/roles': 'Choose what each role can see and do',
  '/settings/companies': 'Your companies, logos, colours and addresses',
  '/settings/modules': 'Switch parts of the hub on or off for each company',
  '/settings/integrations': 'Card payments, email and other services you connect',
  '/settings/billing': 'VAT number, address and terms on quotes and invoices',
  '/settings/purchasing': 'Order terms, delivery address and approval limits',
  '/settings/inbox': 'Connect mailboxes and WhatsApp numbers',
  '/workflows': 'What happens by itself when a job changes',
  '/settings/approvals': 'Amounts and who signs off',
  '/settings/time-targets': 'Working hours and how fast to answer',
  '/settings/routing': 'Which company gets each new request',
  '/settings/recurring': 'Jobs and checklists that come back every week or month',
  '/settings/job-forms': 'The fields your team fills in on each kind of job',
  '/settings/leave': 'Kinds of leave and the working week',
  '/settings/templates': 'How quotes, invoices and letters look',
  '/settings/morning-summary': 'The short summary each morning',
  '/setup': 'Describe a company and get a working set-up',
  '/settings/import': 'Staff, clients and open jobs from a spreadsheet',
  '/settings/copy-setup': 'Copy a set-up from one workspace to another',
  '/settings/go-live': 'What’s left before real work runs here',
  '/settings/starting-point': 'How each company works today, to compare later',
  '/settings/pilot-results': 'What changed since you started',
  '/settings/plan': 'What you pay, your invoices and how you pay',
  '/settings/credits': 'Your WhatsApp balance and top-ups',
  '/settings/security': 'Your password, two-step sign-in and devices',
  '/settings/preferences': 'Light or dark, and your language',
  '/settings/audit': 'Who changed what, and when',
  '/settings/developers': 'API keys and webhooks for other systems',
};

/** The one menu item for every set-up page. */
export const settingsItem: NavItem = {
  to: '/settings',
  label: 'Settings',
  icon: Settings,
  keywords: 'settings set up configure admin',
};

/** What a staff member sees (Sprint 57B): their day, and nothing they don't use. */
export const simplePaths: readonly string[] = [
  '/',
  '/my-work',
  '/calendar',
  '/chat',
  '/time',
  '/expenses',
  '/leave',
  '/my-payslips',
];

/** Roles that get the short menu and the simple home. */
export const simpleRoles: readonly string[] = ['staff', 'guest'];

export const ideasItem: NavItem = {
  to: '/ideas',
  label: 'Ideas and issues',
  icon: Lightbulb,
  keywords: 'feedback suggest report',
};

/** Every item, for the quick bar and pins. */
export const allNavItems: NavItem[] = [
  ...navGroups.flatMap((g) => g.items),
  ...settingsGroups.flatMap((g) => g.items),
  settingsItem,
  ideasItem,
];

/** The phone's bottom bar: the four places people go most, then "More". */
export const tabPaths = ['/', '/my-work', '/jobs', '/inbox'] as const;

const PINS = 'uwh.nav.pins';
const FOLDS = 'uwh.nav.folds.v2';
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

/** The module a page belongs to, from the menu (e.g. /dispatch → delivery). */
export function moduleForPath(path: string): { key: string; label: string } | null {
  for (const group of [...navGroups, ...settingsGroups]) {
    for (const item of group.items) {
      if (item.module && (path === item.to || path.startsWith(`${item.to}/`)))
        return { key: item.module, label: item.label };
    }
  }
  return null;
}
