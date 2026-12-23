import { createBrowserRouter, Navigate, type RouteObject } from 'react-router';
import { AppShell } from './app/AppShell';
import { RequireAuth } from './app/RequireAuth';
import { isSharedHost } from './lib/api';
import { isHqHost } from './hq/client';
import { hqRoutes } from './hq/routes';
import { DesignSystemPage, MyWorkPage } from './pages';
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
import { JobPage } from './pages/jobs/JobPage';
import { JobsPage } from './pages/jobs/JobsPage';
import { CompaniesPage } from './pages/settings/CompaniesPage';
import { CompanyPage } from './pages/settings/CompanyPage';
import { JobFormsPage } from './pages/settings/JobFormsPage';
import { RoutingPage } from './pages/routing/RoutingPage';
import { TriagePage } from './pages/routing/TriagePage';
import { ClientsPage } from './pages/clients/ClientsPage';
import { ClientPage } from './pages/clients/ClientPage';
import { SalesPage } from './pages/sales/SalesPage';
import { QuotesPage } from './pages/quotes/QuotesPage';
import { QuoteEditor } from './pages/quotes/QuoteEditor';
import { PublicQuotePage } from './pages/quotes/PublicQuotePage';
import { InvoicesPage } from './pages/invoices/InvoicesPage';
import { InvoiceEditor } from './pages/invoices/InvoiceEditor';
import { PublicInvoicePage } from './pages/invoices/PublicInvoicePage';
import { PurchasesPage } from './pages/purchases/PurchasesPage';
import { TimelinePage } from './pages/projects/TimelinePage';
import { ProjectsPage } from './pages/projects/ProjectsPage';
import { TimePage } from './pages/time/TimePage';
import { RatesPage } from './pages/time/RatesPage';
import { DeskPage } from './pages/desk/DeskPage';
import { StaffPage } from './pages/staff/StaffPage';
import { LeavePage } from './pages/leave/LeavePage';
import { LeaveSettingsPage } from './pages/settings/LeaveSettingsPage';
import { ModulesPage } from './pages/settings/ModulesPage';
import { StaffRecordPage } from './pages/staff/StaffRecordPage';
import { ArticleEditor, ArticlesPage } from './pages/desk/ArticlesPage';
import {
  ClientTicketPage,
  ClientTicketsPage,
  HelpArticlePage,
  HelpPage,
} from './pages/desk/HelpPages';
import { AskToBuy } from './pages/purchases/AskToBuy';
import { RequestPage } from './pages/purchases/RequestPage';
import { OrderPage } from './pages/purchases/OrderPage';
import { SupplierPage } from './pages/purchases/SupplierPage';
import { InvoiceCheckPage } from './pages/purchases/InvoiceCheckPage';
import { SupplierPortalOrderPage, SupplierPortalPage } from './pages/purchases/SupplierPortalPage';
import { PurchasingSettingsPage } from './pages/settings/PurchasingSettingsPage';
import { BillingSettingsPage } from './pages/settings/BillingSettingsPage';
import { PreferencesPage } from './pages/settings/PreferencesPage';
import { SetupPage } from './pages/setup/SetupPage';
import { IdeasPage } from './pages/feedback/IdeasPage';
import { AuditLogPage } from './pages/settings/AuditLogPage';
import { PeoplePage } from './pages/settings/PeoplePage';
import { RolesPage } from './pages/settings/RolesPage';
import { SecurityPage } from './pages/settings/SecurityPage';
import { TwoFactorSetupPage } from './pages/settings/TwoFactorSetupPage';
import { ApprovalDetailPage, ApprovalsPage } from './pages/approvals/ApprovalsPage';
import { ApprovalRulesPage } from './pages/approvals/ApprovalRulesPage';
import { QuickApprovePage } from './pages/approvals/QuickApprovePage';
import { CalendarPage } from './pages/calendar/CalendarPage';
import { DashboardPage } from './pages/home/DashboardPage';
import { MorningSummaryPage } from './pages/home/MorningSummaryPage';
import { SearchPage } from './pages/home/SearchPage';
import { TimeTargetsPage } from './pages/targets/TimeTargetsPage';
import { BuilderPage } from './pages/workflows/builder/BuilderPage';
import { WorkflowPage } from './pages/workflows/WorkflowPage';
import { WorkflowChat } from './pages/workflows/WorkflowChat';
import { WorkflowsPage } from './pages/workflows/WorkflowsPage';
import { CalendarSettingsPage } from './pages/calendar/CalendarSettingsPage';
import { ChatPage } from './pages/chat/ChatPage';
import { RecurringPage } from './pages/settings/RecurringPage';
import { IntegrationsPage } from './pages/settings/IntegrationsPage';
import { SignPage } from './pages/documents/SignPage';
import { TemplatesPage } from './pages/documents/TemplatesPage';
import { InboxPage } from './pages/inbox/InboxPage';
import { InboxSettingsPage } from './pages/inbox/InboxSettingsPage';

/** The shared address (`app.<platform domain>`): sign-up and finding a workspace. */
export const sharedRoutes: RouteObject[] = [
  { path: '/', element: <Navigate to="/sign-up" replace /> },
  { path: '/sign-up', element: <SignUpPage /> },
  { path: '/sign-up/confirm', element: <ConfirmSignUpPage /> },
  { path: '/find-workspace', element: <FindWorkspacePage /> },
  { path: '*', element: <Navigate to="/sign-up" replace /> },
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
  { path: '/s/:token', element: <SupplierPortalPage /> },
  { path: '/help/:companyId', element: <HelpPage /> },
  { path: '/help/:companyId/a/:articleId', element: <HelpArticlePage /> },
  { path: '/help/t/:token', element: <ClientTicketsPage /> },
  { path: '/help/t/:token/:jobId', element: <ClientTicketPage /> },
  { path: '/s/:token/orders/:orderId', element: <SupplierPortalOrderPage /> },
  { path: '/approve/:token', element: <QuickApprovePage /> },
  {
    element: <RequireAuth />,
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
          { path: 'purchases/new', element: <AskToBuy /> },
          { path: 'purchases/requests/:requestId', element: <RequestPage /> },
          { path: 'purchases/orders/:orderId', element: <OrderPage /> },
          { path: 'purchases/suppliers/:supplierId', element: <SupplierPage /> },
          { path: 'purchases/invoices/:invoiceId', element: <InvoiceCheckPage /> },
          { path: 'settings/preferences', element: <PreferencesPage /> },
          { path: 'setup', element: <SetupPage /> },
          { path: 'ideas', element: <IdeasPage /> },
          { path: 'chat', element: <ChatPage /> },
          { path: 'chat/:roomId', element: <ChatPage /> },
          { path: 'inbox', element: <InboxPage /> },
          { path: 'inbox/:conversationId', element: <InboxPage /> },
          { path: 'settings/inbox', element: <InboxSettingsPage /> },
          { path: 'settings/integrations', element: <IntegrationsPage /> },
          { path: 'settings/billing', element: <BillingSettingsPage /> },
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
        ],
      },
    ],
  },
];

// hq.<platform domain> is the HQ console on the control plane (ADR-0021).
export const routes = isHqHost() ? hqRoutes : isSharedHost() ? sharedRoutes : workspaceRoutes;

export const router = createBrowserRouter(routes);
