import { createBrowserRouter } from 'react-router';
import { AppShell } from './app/AppShell';
import { DesignSystemPage, MyWorkPage, PlaceholderPage } from './pages';

export const routes = [
  {
    path: '/',
    element: <AppShell />,
    children: [
      { index: true, element: <MyWorkPage /> },
      { path: 'inbox', element: <PlaceholderPage title="Inbox" /> },
      { path: 'approvals', element: <PlaceholderPage title="Approvals" /> },
      { path: 'design', element: <DesignSystemPage /> },
    ],
  },
];

export const router = createBrowserRouter(routes);
