import { Navigate, type RouteObject } from 'react-router';
import { lazyPage } from '../app/lazyPage';
import { HqShell, HqSignInPage, HqTwoFactorPage } from './HqApp';
import { ShellArea } from '../components/PageErrorBoundary';
const CustomerPage = lazyPage(() => import('./CustomersPages'), 'CustomerPage');
const CustomersPage = lazyPage(() => import('./CustomersPages'), 'CustomersPage');
const PackagesPage = lazyPage(() => import('./PackagesPage'), 'PackagesPage');
const HqAuditPage = lazyPage(() => import('./RegistryPages'), 'HqAuditPage');
const RegistryPage = lazyPage(() => import('./RegistryPages'), 'RegistryPage');
const TemplateStudioPage = lazyPage(() => import('./TemplateStudio'), 'TemplateStudioPage');
const FeedbackInboxPage = lazyPage(() => import('./FeedbackInbox'), 'FeedbackInboxPage');
const ChangelogPage = lazyPage(() => import('./ChangelogPage'), 'ChangelogPage');
const WebsiteBotPage = lazyPage(() => import('./WebsiteBotPage'), 'WebsiteBotPage');
const HqStatusPage = lazyPage(() => import('./HqStatusPage'), 'HqStatusPage');
const QuarantinesPage = lazyPage(() => import('./QuarantinesPage'), 'QuarantinesPage');
const SecurityAlertsPage = lazyPage(() => import('./SecurityAlertsPage'), 'SecurityAlertsPage');
const WebsitePagesPage = lazyPage(() => import('./WebsitePages'), 'WebsitePagesPage');
const WebsiteEditorPage = lazyPage(() => import('./WebsitePages'), 'WebsiteEditorPage');
const SecurityCompromisesPage = lazyPage(
  () => import('./SecurityCompromisesPage'),
  'SecurityCompromisesPage',
);
const SecurityReportsPage = lazyPage(() => import('./SecurityReportsPage'), 'SecurityReportsPage');
const CellsPage = lazyPage(() => import('./CellsPage'), 'CellsPage');
const PilotPage = lazyPage(() => import('./PilotPage'), 'PilotPage');
const LaunchScopePage = lazyPage(() => import('./LaunchScopePage'), 'LaunchScopePage');
const LaunchReadinessPage = lazyPage(() => import('./LaunchReadinessPage'), 'LaunchReadinessPage');
const LaunchPage = lazyPage(() => import('./LaunchPage'), 'LaunchPage');
const OverviewPage = lazyPage(() => import('./OverviewPage'), 'OverviewPage');
const PlatformPage = lazyPage(() => import('./PlatformPage'), 'PlatformPage');
const SignUpsPage = lazyPage(() => import('./SignUpsPage'), 'SignUpsPage');
const CancelledDataPage = lazyPage(() => import('./CancelledDataPage'), 'CancelledDataPage');
const PartnersPage = lazyPage(() => import('./PartnersPage'), 'PartnersPage');
const HqSignInSafetyPage = lazyPage(() => import('./HqSignInSafetyPage'), 'HqSignInSafetyPage');

export const hqRoutes: RouteObject[] = [
  { path: '/sign-in', element: <HqSignInPage /> },
  { path: '/two-factor', element: <HqTwoFactorPage /> },
  {
    path: '/',
    element: (
      <ShellArea>
        <HqShell />
      </ShellArea>
    ),
    children: [
      { index: true, element: <Navigate to="/dashboard" replace /> },
      { path: 'dashboard', element: <OverviewPage /> },
      { path: 'overview', element: <Navigate to="/dashboard" replace /> },
      { path: 'customers', element: <CustomersPage /> },
      { path: 'customers/:groupId', element: <CustomerPage /> },
      { path: 'cells', element: <CellsPage /> },
      { path: 'pilot', element: <PilotPage /> },
      { path: 'launch-scope', element: <LaunchScopePage /> },
      { path: 'launch-readiness', element: <LaunchReadinessPage /> },
      { path: 'launch', element: <LaunchPage /> },
      { path: 'packages', element: <PackagesPage /> },
      { path: 'registry', element: <RegistryPage /> },
      { path: 'registry/templates/:key', element: <TemplateStudioPage /> },
      { path: 'feedback', element: <FeedbackInboxPage /> },
      { path: 'whats-new', element: <ChangelogPage /> },
      { path: 'website-bot', element: <WebsiteBotPage /> },
      { path: 'status', element: <HqStatusPage /> },
      { path: 'quarantines', element: <QuarantinesPage /> },
      { path: 'security-alerts', element: <SecurityAlertsPage /> },
      { path: 'website', element: <WebsitePagesPage /> },
      { path: 'website/:id', element: <WebsiteEditorPage /> },
      { path: 'security-compromises', element: <SecurityCompromisesPage /> },
      { path: 'security-reports', element: <SecurityReportsPage /> },
      { path: 'audit', element: <HqAuditPage /> },
      { path: 'integrations', element: <PlatformPage /> },
      { path: 'platform', element: <Navigate to="/integrations" replace /> },
      { path: 'sign-ups', element: <SignUpsPage /> },
      { path: 'cancelled-workspaces', element: <CancelledDataPage /> },
      { path: 'my-sign-in', element: <HqSignInSafetyPage /> },
      { path: 'partners', element: <PartnersPage /> },
    ],
  },
];
