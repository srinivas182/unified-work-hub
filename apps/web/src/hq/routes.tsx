import { Navigate, type RouteObject } from 'react-router';
import { CustomerPage, CustomersPage } from './CustomersPages';
import { HqShell, HqSignInPage, HqTwoFactorPage } from './HqApp';
import { PackagesPage } from './PackagesPage';
import { HqAuditPage, RegistryPage } from './RegistryPages';
import { TemplateStudioPage } from './TemplateStudio';
import { FeedbackInboxPage } from './FeedbackInbox';
import { OverviewPage } from './OverviewPage';
import { PlatformPage } from './PlatformPage';

export const hqRoutes: RouteObject[] = [
  { path: '/sign-in', element: <HqSignInPage /> },
  { path: '/two-factor', element: <HqTwoFactorPage /> },
  {
    path: '/',
    element: <HqShell />,
    children: [
      { index: true, element: <Navigate to="/overview" replace /> },
      { path: 'overview', element: <OverviewPage /> },
      { path: 'customers', element: <CustomersPage /> },
      { path: 'customers/:groupId', element: <CustomerPage /> },
      { path: 'packages', element: <PackagesPage /> },
      { path: 'registry', element: <RegistryPage /> },
      { path: 'registry/templates/:key', element: <TemplateStudioPage /> },
      { path: 'feedback', element: <FeedbackInboxPage /> },
      { path: 'audit', element: <HqAuditPage /> },
      { path: 'platform', element: <PlatformPage /> },
    ],
  },
];
