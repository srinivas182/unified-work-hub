import { createBrowserRouter, matchRoutes, Navigate, type RouteObject } from 'react-router';
import { AppShell } from './app/AppShell';
import { RequireAuth } from './app/RequireAuth';
import { RouteRoot, ShellArea } from './components/PageErrorBoundary';
import { lazyPage } from './app/lazyPage';
import { isSharedHost } from './lib/api';
import { isHqHost } from './hq/client';
import { hqRoutes } from './hq/routes';
import { isPartnersHost } from './partners/client';
import { partnerRoutes } from './partners/routes';
const DesignSystemPage = lazyPage(() => import('./pages/DesignSystemPage'), 'DesignSystemPage');
const MyWorkPage = lazyPage(() => import('./pages'), 'MyWorkPage');
import {
  AcceptInvitationPage,
  FindWorkspacePage,
  ForgotPasswordPage,
  JoinWithLinkPage,
  ResetPasswordPage,
} from './pages/auth/AccountPages';
import { ConfirmSignUpPage, WelcomePage } from './pages/auth/ConfirmSignUpPage';
import { SignInContinuePage, SignInPage } from './pages/auth/SignInPage';
import { SignUpPage } from './pages/auth/SignUpPage';
import { KeepPage } from './components/GettingStarted';
import { NotFoundPage } from './pages/NotFoundPage';
const JobPage = lazyPage(() => import('./pages/jobs/JobPage'), 'JobPage');
const JobsPage = lazyPage(() => import('./pages/jobs/JobsPage'), 'JobsPage');
const CompaniesPage = lazyPage(() => import('./pages/settings/CompaniesPage'), 'CompaniesPage');
const CompanyPage = lazyPage(() => import('./pages/settings/CompanyPage'), 'CompanyPage');
const JobFormsPage = lazyPage(() => import('./pages/settings/JobFormsPage'), 'JobFormsPage');
const RoutingPage = lazyPage(() => import('./pages/routing/RoutingPage'), 'RoutingPage');
const TriagePage = lazyPage(() => import('./pages/routing/TriagePage'), 'TriagePage');
const ClientsPage = lazyPage(() => import('./pages/clients/ClientsPage'), 'ClientsPage');
const ClientPage = lazyPage(() => import('./pages/clients/ClientPage'), 'ClientPage');
const SalesPage = lazyPage(() => import('./pages/sales/SalesPage'), 'SalesPage');
const QuotesPage = lazyPage(() => import('./pages/quotes/QuotesPage'), 'QuotesPage');
const QuoteEditor = lazyPage(() => import('./pages/quotes/QuoteEditor'), 'QuoteEditor');
const PublicQuotePage = lazyPage(() => import('./pages/quotes/PublicQuotePage'), 'PublicQuotePage');
const InvoicesPage = lazyPage(() => import('./pages/invoices/InvoicesPage'), 'InvoicesPage');
const InvoiceEditor = lazyPage(() => import('./pages/invoices/InvoiceEditor'), 'InvoiceEditor');
const PublicInvoicePage = lazyPage(
  () => import('./pages/invoices/PublicInvoicePage'),
  'PublicInvoicePage',
);
const PurchasesPage = lazyPage(() => import('./pages/purchases/PurchasesPage'), 'PurchasesPage');
const StockPage = lazyPage(() => import('./pages/stock/StockPage'), 'StockPage');
const AssetsPage = lazyPage(() => import('./pages/assets/AssetsPage'), 'AssetsPage');
const AssetPage = lazyPage(() => import('./pages/assets/AssetPage'), 'AssetPage');
const FieldBoardPage = lazyPage(() => import('./pages/field/FieldBoardPage'), 'FieldBoardPage');
const CardsPage = lazyPage(() => import('./pages/field/CardsPage'), 'CardsPage');
const BookingsPage = lazyPage(() => import('./pages/bookings/BookingsPage'), 'BookingsPage');
const CompliancePage = lazyPage(
  () => import('./pages/compliance/CompliancePage'),
  'CompliancePage',
);
const ExpensesPage = lazyPage(() => import('./pages/expenses/ExpensesPage'), 'ExpensesPage');
const ClaimPage = lazyPage(() => import('./pages/expenses/ClaimPage'), 'ClaimPage');
const ContractsPage = lazyPage(() => import('./pages/contracts/ContractsPage'), 'ContractsPage');
const ContractPage = lazyPage(() => import('./pages/contracts/ContractPage'), 'ContractPage');
const PublicBookingPage = lazyPage(
  () => import('./pages/bookings/PublicBookingPage'),
  'PublicBookingPage',
);
const ManageBookingPage = lazyPage(
  () => import('./pages/bookings/ManageBookingPage'),
  'ManageBookingPage',
);
const StockItemPage = lazyPage(() => import('./pages/stock/StockItemPage'), 'StockItemPage');
const TimelinePage = lazyPage(() => import('./pages/projects/TimelinePage'), 'TimelinePage');
const ProjectsPage = lazyPage(() => import('./pages/projects/ProjectsPage'), 'ProjectsPage');
const TimePage = lazyPage(() => import('./pages/time/TimePage'), 'TimePage');
const RatesPage = lazyPage(() => import('./pages/time/RatesPage'), 'RatesPage');
const DeskPage = lazyPage(() => import('./pages/desk/DeskPage'), 'DeskPage');
const StaffPage = lazyPage(() => import('./pages/staff/StaffPage'), 'StaffPage');
const LeavePage = lazyPage(() => import('./pages/leave/LeavePage'), 'LeavePage');
const AccountingPage = lazyPage(
  () => import('./pages/accounting/AccountingPage'),
  'AccountingPage',
);
const PayrollPage = lazyPage(() => import('./pages/payroll/PayrollPage'), 'PayrollPage');
const MyPayslips = lazyPage(() => import('./pages/payroll/MyPayslips'), 'MyPayslips');
const SyncReturn = lazyPage(() => import('./pages/accounting/SyncReturn'), 'SyncReturn');
const BankFeedReturn = lazyPage(
  () => import('./pages/accounting/BankFeedReturn'),
  'BankFeedReturn',
);
const LeaveSettingsPage = lazyPage(
  () => import('./pages/settings/LeaveSettingsPage'),
  'LeaveSettingsPage',
);
const ClientDocsPage = lazyPage(() => import('./pages/clients/ClientDocsPage'), 'ClientDocsPage');
const PublicVariationPage = lazyPage(
  () => import('./pages/site/PublicSitePages'),
  'PublicVariationPage',
);
const PublicSnagsPage = lazyPage(() => import('./pages/site/PublicSitePages'), 'PublicSnagsPage');
const PropertiesPage = lazyPage(() => import('./pages/property/PropertiesPage'), 'PropertiesPage');
const UnitPage = lazyPage(() => import('./pages/property/UnitPage'), 'UnitPage');
const InspectionPage = lazyPage(() => import('./pages/property/InspectionPage'), 'InspectionPage');
const PublicRepairPage = lazyPage(
  () => import('./pages/property/PublicPropertyPages'),
  'PublicRepairPage',
);
const PublicOwnerPage = lazyPage(
  () => import('./pages/property/PublicPropertyPages'),
  'PublicOwnerPage',
);
const PublicInspectionPage = lazyPage(
  () => import('./pages/property/PublicPropertyPages'),
  'PublicInspectionPage',
);
const FleetPage = lazyPage(() => import('./pages/delivery/FleetPage'), 'FleetPage');
const PublicTrackingPage = lazyPage(
  () => import('./pages/delivery/PublicTrackingPage'),
  'PublicTrackingPage',
);
const DispatchPage = lazyPage(() => import('./pages/delivery/DispatchPage'), 'DispatchPage');
const KeyDatesPage = lazyPage(() => import('./pages/keydates/KeyDatesPage'), 'KeyDatesPage');
const SettingsHome = lazyPage(() => import('./pages/settings/SettingsHome'), 'SettingsHome');
const ModulesPage = lazyPage(() => import('./pages/settings/ModulesPage'), 'ModulesPage');
const CopySetupPage = lazyPage(() => import('./pages/settings/CopySetupPage'), 'CopySetupPage');
const ImportCentrePage = lazyPage(
  () => import('./pages/settings/ImportCentrePage'),
  'ImportCentrePage',
);
const StartingPointPage = lazyPage(
  () => import('./pages/settings/StartingPointPage'),
  'StartingPointPage',
);
const GoLivePage = lazyPage(() => import('./pages/settings/GoLivePage'), 'GoLivePage');
const PilotResultsPage = lazyPage(
  () => import('./pages/settings/PilotResultsPage'),
  'PilotResultsPage',
);
const StaffRecordPage = lazyPage(() => import('./pages/staff/StaffRecordPage'), 'StaffRecordPage');
const ArticleEditor = lazyPage(() => import('./pages/desk/ArticlesPage'), 'ArticleEditor');
const ArticlesPage = lazyPage(() => import('./pages/desk/ArticlesPage'), 'ArticlesPage');
const ClientTicketPage = lazyPage(() => import('./pages/desk/HelpPages'), 'ClientTicketPage');
const ClientTicketsPage = lazyPage(() => import('./pages/desk/HelpPages'), 'ClientTicketsPage');
const HelpArticlePage = lazyPage(() => import('./pages/desk/HelpPages'), 'HelpArticlePage');
const HelpPage = lazyPage(() => import('./pages/desk/HelpPages'), 'HelpPage');
const AskToBuy = lazyPage(() => import('./pages/purchases/AskToBuy'), 'AskToBuy');
const RequestPage = lazyPage(() => import('./pages/purchases/RequestPage'), 'RequestPage');
const OrderPage = lazyPage(() => import('./pages/purchases/OrderPage'), 'OrderPage');
const SupplierPage = lazyPage(() => import('./pages/purchases/SupplierPage'), 'SupplierPage');
const ToPayPage = lazyPage(() => import('./pages/purchases/ToPayPage'), 'ToPayPage');
const PaymentBatchPage = lazyPage(
  () => import('./pages/purchases/PaymentBatchPage'),
  'PaymentBatchPage',
);
const InvoiceCheckPage = lazyPage(
  () => import('./pages/purchases/InvoiceCheckPage'),
  'InvoiceCheckPage',
);
const SupplierPortalOrderPage = lazyPage(
  () => import('./pages/purchases/SupplierPortalPage'),
  'SupplierPortalOrderPage',
);
const SupplierPortalPage = lazyPage(
  () => import('./pages/purchases/SupplierPortalPage'),
  'SupplierPortalPage',
);
const PurchasingSettingsPage = lazyPage(
  () => import('./pages/settings/PurchasingSettingsPage'),
  'PurchasingSettingsPage',
);
const WebsiteHome = lazyPage(() => import('./pages/website/WebsitePages'), 'WebsiteHome');
const BuildPage = lazyPage(() => import('./pages/website/WebsitePages'), 'BuildPage');
const StatusPage = lazyPage(() => import('./pages/website/StatusPage'), 'StatusPage');
const WebsiteSecurityPage = lazyPage(() => import('./pages/website/SecurityPage'), 'SecurityPage');
const ReportAbusePage = lazyPage(
  () => import('./pages/website/ReportAbusePage'),
  'ReportAbusePage',
);
const PrivacyPage = lazyPage(() => import('./pages/website/PrivacyPage'), 'PrivacyPage');
const HelpCentrePage = lazyPage(() => import('./pages/website/HelpCentre'), 'HelpCentrePage');
const HelpCentreArticlePage = lazyPage(
  () => import('./pages/website/HelpCentre'),
  'HelpCentreArticlePage',
);
const PlanPage = lazyPage(() => import('./pages/settings/PlanPage'), 'PlanPage');
const CreditsPage = lazyPage(() => import('./pages/settings/CreditsPage'), 'CreditsPage');
const BillingSettingsPage = lazyPage(
  () => import('./pages/settings/BillingSettingsPage'),
  'BillingSettingsPage',
);
const PreferencesPage = lazyPage(
  () => import('./pages/settings/PreferencesPage'),
  'PreferencesPage',
);
const SetupPage = lazyPage(() => import('./pages/setup/SetupPage'), 'SetupPage');
const IdeasPage = lazyPage(() => import('./pages/feedback/IdeasPage'), 'IdeasPage');
const AuditLogPage = lazyPage(() => import('./pages/settings/AuditLogPage'), 'AuditLogPage');
const PeoplePage = lazyPage(() => import('./pages/settings/PeoplePage'), 'PeoplePage');
const RolesPage = lazyPage(() => import('./pages/settings/RolesPage'), 'RolesPage');
const SecurityPage = lazyPage(() => import('./pages/settings/SecurityPage'), 'SecurityPage');
const TwoFactorSetupPage = lazyPage(
  () => import('./pages/settings/TwoFactorSetupPage'),
  'TwoFactorSetupPage',
);
const ApprovalDetailPage = lazyPage(
  () => import('./pages/approvals/ApprovalsPage'),
  'ApprovalDetailPage',
);
const ApprovalsPage = lazyPage(() => import('./pages/approvals/ApprovalsPage'), 'ApprovalsPage');
const ApprovalRulesPage = lazyPage(
  () => import('./pages/approvals/ApprovalRulesPage'),
  'ApprovalRulesPage',
);
const QuickApprovePage = lazyPage(
  () => import('./pages/approvals/QuickApprovePage'),
  'QuickApprovePage',
);
const CalendarPage = lazyPage(() => import('./pages/calendar/CalendarPage'), 'CalendarPage');
const DashboardPage = lazyPage(() => import('./pages/home/DashboardPage'), 'DashboardPage');
const MorningSummaryPage = lazyPage(
  () => import('./pages/home/MorningSummaryPage'),
  'MorningSummaryPage',
);
const SearchPage = lazyPage(() => import('./pages/home/SearchPage'), 'SearchPage');
const TimeTargetsPage = lazyPage(
  () => import('./pages/targets/TimeTargetsPage'),
  'TimeTargetsPage',
);
const BuilderPage = lazyPage(() => import('./pages/workflows/builder/BuilderPage'), 'BuilderPage');
const WorkflowPage = lazyPage(() => import('./pages/workflows/WorkflowPage'), 'WorkflowPage');
const WorkflowChat = lazyPage(() => import('./pages/workflows/WorkflowChat'), 'WorkflowChat');
const WorkflowsPage = lazyPage(() => import('./pages/workflows/WorkflowsPage'), 'WorkflowsPage');
const CalendarSettingsPage = lazyPage(
  () => import('./pages/calendar/CalendarSettingsPage'),
  'CalendarSettingsPage',
);
const ChatPage = lazyPage(() => import('./pages/chat/ChatPage'), 'ChatPage');
const RecurringPage = lazyPage(() => import('./pages/settings/RecurringPage'), 'RecurringPage');
const DevelopersPage = lazyPage(
  () => import('./pages/settings/developers/DevelopersPage'),
  'DevelopersPage',
);
const IntegrationsPage = lazyPage(
  () => import('./pages/settings/IntegrationsPage'),
  'IntegrationsPage',
);
const SignPage = lazyPage(() => import('./pages/documents/SignPage'), 'SignPage');
const TemplatesPage = lazyPage(() => import('./pages/documents/TemplatesPage'), 'TemplatesPage');
const InboxPage = lazyPage(() => import('./pages/inbox/InboxPage'), 'InboxPage');
const TestEmailsPage = lazyPage(() => import('./pages/settings/TestEmailsPage'), 'TestEmailsPage');
const AiCreditsPage = lazyPage(() => import('./pages/settings/AiCreditsPage'), 'AiCreditsPage');
const InboxSettingsPage = lazyPage(
  () => import('./pages/inbox/InboxSettingsPage'),
  'InboxSettingsPage',
);

/** The shared address (`app.<platform domain>`): sign-up and finding a workspace. */
export const sharedRoutes: RouteObject[] = [
  { path: '/', element: <WebsiteHome /> },
  { path: '/build', element: <BuildPage /> },
  { path: '/status', element: <StatusPage /> },
  { path: '/privacy', element: <PrivacyPage /> },
  { path: '/security', element: <WebsiteSecurityPage /> },
  { path: '/report-abuse', element: <ReportAbusePage /> },
  { path: '/help-centre', element: <HelpCentrePage /> },
  { path: '/help-centre/:slug', element: <HelpCentreArticlePage /> },
  { path: '/sign-up', element: <SignUpPage /> },
  { path: '/sign-up/confirm', element: <ConfirmSignUpPage /> },
  { path: '/find-workspace', element: <FindWorkspacePage /> },
  { path: '*', element: <Navigate to="/" replace /> },
];

/** A workspace's own address. */
export const workspaceRoutes: RouteObject[] = [
  { path: '/sign-in', element: <SignInPage /> },
  { path: '/sign-in/continue', element: <SignInContinuePage /> },
  { path: '/welcome', element: <WelcomePage /> },
  { path: '/forgot-password', element: <ForgotPasswordPage /> },
  { path: '/reset-password', element: <ResetPasswordPage /> },
  { path: '/invitations/accept', element: <AcceptInvitationPage /> },
  { path: '/join', element: <JoinWithLinkPage /> },
  { path: '/sign/:token', element: <SignPage /> },
  { path: '/q/:token', element: <PublicQuotePage /> },
  { path: '/i/:token', element: <PublicInvoicePage /> },
  { path: '/d/:token', element: <ClientDocsPage /> },
  { path: '/v/:token', element: <PublicVariationPage /> },
  { path: '/snags/:token', element: <PublicSnagsPage /> },
  { path: '/r/:token', element: <PublicRepairPage /> },
  { path: '/t/:token', element: <PublicTrackingPage /> },
  { path: '/o/:token', element: <PublicOwnerPage /> },
  { path: '/insp/:token', element: <PublicInspectionPage /> },
  { path: '/s/:token', element: <SupplierPortalPage /> },
  { path: '/book/:companyId', element: <PublicBookingPage /> },
  { path: '/booking/:token', element: <ManageBookingPage /> },
  { path: '/help-centre', element: <HelpCentrePage /> },
  { path: '/help-centre/:slug', element: <HelpCentreArticlePage /> },
  { path: '/help/:companyId', element: <HelpPage /> },
  { path: '/help/:companyId/a/:articleId', element: <HelpArticlePage /> },
  { path: '/help/t/:token', element: <ClientTicketsPage /> },
  { path: '/help/t/:token/:jobId', element: <ClientTicketPage /> },
  { path: '/s/:token/orders/:orderId', element: <SupplierPortalOrderPage /> },
  { path: '/approve/:token', element: <QuickApprovePage /> },
  {
    element: (
      <ShellArea>
        <RequireAuth />
      </ShellArea>
    ),
    children: [
      { path: '/two-factor/setup', element: <TwoFactorSetupPage /> },
      {
        path: '/',
        element: <AppShell />,
        children: [
          { index: true, element: <DashboardPage /> },
          { path: 'my-work', element: <MyWorkPage /> },
          { path: 'search', element: <SearchPage /> },
          { path: 'workflows', element: <WorkflowsPage /> },
          { path: 'workflows/new', element: <WorkflowChat /> },
          { path: 'workflows/:id', element: <WorkflowPage /> },
          { path: 'workflows/:id/chat', element: <WorkflowChat /> },
          { path: 'workflows/:id/builder', element: <BuilderPage /> },
          { path: 'settings', element: <SettingsHome /> },
          { path: 'settings/morning-summary', element: <MorningSummaryPage /> },
          { path: 'jobs', element: <JobsPage /> },
          { path: 'jobs/:jobId', element: <JobPage /> },
          { path: 'jobs/:jobId/timeline', element: <TimelinePage /> },
          { path: 'projects', element: <ProjectsPage /> },
          { path: 'time', element: <TimePage /> },
          { path: 'time/rates', element: <RatesPage /> },
          { path: 'desk', element: <DeskPage /> },
          { path: 'staff', element: <StaffPage /> },
          { path: 'leave', element: <LeavePage /> },
          { path: 'accounting', element: <AccountingPage /> },
          { path: 'payroll', element: <PayrollPage /> },
          { path: 'my-payslips', element: <MyPayslips /> },
          { path: 'accounting/bank-feed', element: <BankFeedReturn /> },
          { path: 'accounting/sync-return', element: <SyncReturn /> },
          { path: 'staff/:recordId', element: <StaffRecordPage /> },
          { path: 'desk/articles', element: <ArticlesPage /> },
          { path: 'desk/articles/:articleId', element: <ArticleEditor /> },
          { path: 'calendar', element: <CalendarPage /> },
          { path: 'settings/calendar', element: <CalendarSettingsPage /> },
          { path: 'settings/templates', element: <TemplatesPage /> },
          { path: 'settings/job-forms', element: <JobFormsPage /> },
          { path: 'settings/recurring', element: <RecurringPage /> },
          { path: 'settings/leave', element: <LeaveSettingsPage /> },
          { path: 'settings/modules', element: <ModulesPage /> },
          { path: 'settings/copy-setup', element: <CopySetupPage /> },
          { path: 'settings/import', element: <ImportCentrePage /> },
          { path: 'settings/starting-point', element: <StartingPointPage /> },
          { path: 'settings/go-live', element: <GoLivePage /> },
          { path: 'settings/pilot-results', element: <PilotResultsPage /> },
          { path: 'key-dates', element: <KeyDatesPage /> },
          { path: 'dispatch', element: <DispatchPage /> },
          { path: 'fleet', element: <FleetPage /> },
          { path: 'properties', element: <PropertiesPage /> },
          { path: 'properties/:id', element: <UnitPage /> },
          { path: 'inspections/:id', element: <InspectionPage /> },
          { path: 'settings/routing', element: <RoutingPage /> },
          { path: 'triage', element: <TriagePage /> },
          { path: 'clients', element: <ClientsPage /> },
          { path: 'clients/:clientId', element: <ClientPage /> },
          { path: 'sales', element: <SalesPage /> },
          { path: 'quotes', element: <QuotesPage /> },
          { path: 'quotes/:quoteId', element: <QuoteEditor /> },
          { path: 'invoices', element: <InvoicesPage /> },
          { path: 'invoices/:invoiceId', element: <InvoiceEditor /> },
          { path: 'purchases', element: <PurchasesPage /> },
          { path: 'stock', element: <StockPage /> },
          { path: 'visits', element: <FieldBoardPage /> },
          { path: 'visits/cards', element: <CardsPage /> },
          { path: 'bookings', element: <BookingsPage /> },
          { path: 'compliance', element: <CompliancePage /> },
          { path: 'expenses', element: <ExpensesPage /> },
          { path: 'expenses/:id', element: <ClaimPage /> },
          { path: 'contracts', element: <ContractsPage /> },
          { path: 'contracts/:id', element: <ContractPage /> },
          { path: 'assets', element: <AssetsPage /> },
          { path: 'assets/:id', element: <AssetPage /> },
          { path: 'stock/items/:id', element: <StockItemPage /> },
          { path: 'purchases/new', element: <AskToBuy /> },
          { path: 'purchases/requests/:requestId', element: <RequestPage /> },
          { path: 'purchases/orders/:orderId', element: <OrderPage /> },
          { path: 'purchases/suppliers/:supplierId', element: <SupplierPage /> },
          { path: 'purchases/invoices/:invoiceId', element: <InvoiceCheckPage /> },
          { path: 'to-pay', element: <ToPayPage /> },
          { path: 'to-pay/batches/:batchId', element: <PaymentBatchPage /> },
          { path: 'settings/preferences', element: <PreferencesPage /> },
          { path: 'setup', element: <SetupPage /> },
          { path: 'ideas', element: <IdeasPage /> },
          { path: 'chat', element: <ChatPage /> },
          { path: 'chat/:roomId', element: <ChatPage /> },
          { path: 'inbox', element: <InboxPage /> },
          { path: 'inbox/:conversationId', element: <InboxPage /> },
          { path: 'settings/inbox', element: <InboxSettingsPage /> },
          { path: 'settings/test-emails', element: <TestEmailsPage /> },
          { path: 'settings/ai-credits', element: <AiCreditsPage /> },
          { path: 'settings/integrations', element: <IntegrationsPage /> },
          { path: 'settings/developers', element: <DevelopersPage /> },
          { path: 'settings/billing', element: <BillingSettingsPage /> },
          { path: 'settings/plan', element: <PlanPage /> },
          { path: 'keep', element: <KeepPage /> },
          { path: 'settings/credits', element: <CreditsPage /> },
          { path: 'settings/purchasing', element: <PurchasingSettingsPage /> },
          { path: 'approvals', element: <ApprovalsPage /> },
          { path: 'approvals/:id', element: <ApprovalDetailPage /> },
          { path: 'settings/approvals', element: <ApprovalRulesPage /> },
          { path: 'settings/time-targets', element: <TimeTargetsPage /> },
          { path: 'settings/companies', element: <CompaniesPage /> },
          { path: 'settings/companies/:companyId', element: <CompanyPage /> },
          { path: 'settings/people', element: <PeoplePage /> },
          { path: 'settings/security', element: <SecurityPage /> },
          { path: 'settings/roles', element: <RolesPage /> },
          { path: 'settings/audit', element: <AuditLogPage /> },
          { path: 'settings/devices', element: <Navigate to="/settings/security" replace /> },
          { path: 'design', element: <DesignSystemPage /> },
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
];

// hq.<platform domain> is the HQ console on the control plane (ADR-0021).
// partners.<platform domain> is the partner portal, also on the control plane (Sprint 46A).
export const routes = isHqHost()
  ? hqRoutes
  : isPartnersHost()
    ? partnerRoutes
    : isSharedHost()
      ? sharedRoutes
      : workspaceRoutes;

export const router = createBrowserRouter([{ element: <RouteRoot />, children: routes }]);

/**
 * Starts loading the code of the page in the address bar at once, alongside
 * the sign-in check, instead of after it (Sprint 26D): one fewer wait.
 */
export function preloadCurrentPage(): void {
  for (const m of matchRoutes(routes, window.location) ?? []) {
    const type = (m.route.element as { type?: { preload?: () => void } } | undefined)?.type;
    type?.preload?.();
  }
}
